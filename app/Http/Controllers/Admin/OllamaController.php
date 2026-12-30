<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PullOllamaModel;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Services\HardwareService;
use App\Services\OllamaService;
use App\Support\OllamaErrors;
use App\Support\OllamaLibrary;
use App\Support\OllamaPulls;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class OllamaController extends Controller
{
    public const KEEP_ALIVE = ['0', '5m', '30m', '1h', '4h', '-1'];

    public const CONTEXT = [2048, 4096, 8192, 16384, 32768];

    protected function url(Provider $provider): string
    {
        return $provider->url ?: OllamaService::candidateUrls()[0];
    }

    protected function hardware(Provider $provider, HardwareService $hw): array
    {
        $found = $hw->detect();
        $manual = $provider->options['ram_gb'] ?? null;

        return $manual ? array_merge($found, ['ram_gb' => (float) $manual, 'manual' => true]) : $found + ['manual' => false];
    }

    /** Help the page shows when Ollama does not answer: what was tried and the ways to fix it. */
    protected function problem(Provider $provider): array
    {
        return [
            'code' => 'not_running',
            'url' => $this->url($provider),
            'tried' => OllamaService::isUsualUrl($provider->url) ? OllamaService::candidateUrls() : [$this->url($provider)],
            'in_docker' => OllamaService::inDocker(),
            'custom_url' => ! OllamaService::isUsualUrl($provider->url),
        ];
    }

    public function show(Provider $provider, OllamaService $ollama, HardwareService $hw)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $error = null;
        $problem = null;
        try {
            $models = $ollama->models($this->url($provider));
        } catch (Throwable $e) {
            $models = [];
            // The saved address does not answer: look in the usual places (inside Docker,
            // 127.0.0.1 is the container itself) and keep the one that works.
            $other = OllamaService::isUnreachable($e) ? $ollama->findAnother($provider->url) : null;
            if ($other) {
                $provider->update(['url' => $other]);
                AuditLog::record('ollama.url', $other);
                $models = rescue(fn () => $ollama->models($other), [], false);
            } else {
                $explained = OllamaErrors::explain($e, 'page');
                $error = $explained['message'];
                $problem = $this->problem($provider);
            }
        }
        $hardware = $this->hardware($provider, $hw);
        $installed = array_column($models, 'name');

        return Inertia::render('Admin/Ollama', [
            'provider' => $provider->only(['id', 'name', 'url', 'default_model', 'embedding_model']) + ['options' => $provider->options ?? []],
            'models' => $models,
            'error' => $error,
            'problem' => $problem,
            'version' => $error ? null : $ollama->version($this->url($provider)),
            'running' => $error ? [] : $ollama->running($this->url($provider)),
            'hardware' => $hardware,
            'library' => OllamaLibrary::forPage($hardware, $installed),
            'recommended' => OllamaLibrary::recommend($hardware),
            'downloads' => OllamaPulls::all($provider->id),
            'keepAliveChoices' => self::KEEP_ALIVE,
            'contextChoices' => self::CONTEXT,
        ]);
    }

    /** Small JSON answer the page polls while downloads run. */
    public function progress(Provider $provider, OllamaService $ollama)
    {
        abort_unless($provider->driver === 'ollama', 404);

        return response()->json([
            'downloads' => OllamaPulls::all($provider->id),
            'running' => rescue(fn () => $ollama->running($this->url($provider)), [], false),
        ]);
    }

    public function pull(Request $request, Provider $provider)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $data = $request->validate(['model' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._:\/-]+$/']]);
        $this->queue($provider, $data['model']);

        return back()->with('success', "Installing {$data['model']}. You can watch the progress here.");
    }

    /** One click: install the chat and file-search models that suit this computer. */
    public function recommended(Provider $provider, HardwareService $hw)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $pick = OllamaLibrary::recommend($this->hardware($provider, $hw));
        $this->queue($provider, $pick['chat']);
        $this->queue($provider, $pick['embedding'], true);
        if (! $provider->default_model) {
            $provider->update(['default_model' => $pick['chat']]);
        }

        return back()->with('success', "Installing {$pick['chat']} for chat and {$pick['embedding']} for file search.");
    }

    protected function queue(Provider $provider, string $model, bool $embedding = false): void
    {
        $now = OllamaPulls::get($provider->id, $model);
        if ($now && in_array($now['state'], ['queued', 'downloading', 'verifying'], true)) {
            return;
        }
        OllamaPulls::put($provider->id, $model, ['state' => 'queued', 'status' => 'waiting', 'completed' => 0, 'total' => 0, 'percent' => 0, 'speed' => 0, 'eta' => null]);
        PullOllamaModel::dispatch($provider->id, $model, $embedding);
        AuditLog::record('ollama.pull', $model);
    }

    public function cancel(Request $request, Provider $provider)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $model = $request->validate(['model' => ['required', 'string', 'max:200']])['model'];
        OllamaPulls::cancel($provider->id, $model);
        $now = OllamaPulls::get($provider->id, $model);
        if ($now && $now['state'] === 'queued') {
            OllamaPulls::put($provider->id, $model, array_merge($now, ['state' => 'cancelled']));
        }

        return back()->with('success', "Stopping the download of {$model}.");
    }

    public function destroy(Request $request, Provider $provider, OllamaService $ollama)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $model = $request->validate(['model' => ['required', 'string', 'max:200']])['model'];
        try {
            $ollama->delete($this->url($provider), $model);
        } catch (Throwable $e) {
            return back()->with('error', OllamaService::isUnreachable($e) ? OllamaErrors::NOT_RUNNING : "Ollama could not remove {$model}.");
        }
        $changes = ['models' => array_values(array_diff($provider->models ?? [], [$model]))];
        if ($provider->default_model === $model) {
            $changes['default_model'] = $changes['models'][0] ?? null;
        }
        $provider->update($changes);
        AuditLog::record('ollama.delete', $model);

        return back()->with('success', "{$model} uninstalled.");
    }

    public function unload(Request $request, Provider $provider, OllamaService $ollama)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $model = $request->validate(['model' => ['required', 'string', 'max:200']])['model'];
        rescue(fn () => $ollama->unload($this->url($provider), $model), null, false);

        return back()->with('success', "{$model} was unloaded from memory.");
    }

    public function settings(Request $request, Provider $provider, HardwareService $hw)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $data = $request->validate([
            'keep_alive' => ['required', Rule::in(self::KEEP_ALIVE)],
            'num_ctx' => ['nullable', 'integer', Rule::in(self::CONTEXT)],
            'ram_gb' => ['nullable', 'numeric', 'min:1', 'max:4096'],
            'default_model' => ['nullable', 'string', 'max:200'],
            'embedding_model' => ['nullable', 'string', 'max:200'],
        ]);
        $provider->update([
            'options' => array_filter([
                'keep_alive' => $data['keep_alive'],
                'num_ctx' => $data['num_ctx'] ?? null,
                'ram_gb' => $data['ram_gb'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'default_model' => $data['default_model'] ?? $provider->default_model,
            'embedding_model' => $data['embedding_model'] ?? $provider->embedding_model,
        ]);
        $hw->detect(true);
        AuditLog::record('ollama.settings', $provider->name);

        return back()->with('success', 'Ollama settings saved.');
    }
}
