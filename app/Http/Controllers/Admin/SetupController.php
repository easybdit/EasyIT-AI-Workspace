<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PullOllamaModel;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Services\HardwareService;
use App\Services\OllamaService;
use App\Services\ProviderFactory;
use App\Support\OllamaLibrary;
use App\Support\OllamaPulls;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/** First-run wizard: get from a fresh install to a working chat in a few minutes. */
class SetupController extends Controller
{
    public function show(OllamaService $ollama, HardwareService $hw)
    {
        $hardware = $hw->detect();

        return Inertia::render('Admin/Setup', [
            'ollama' => $ollama->detect(),
            'hardware' => $hardware,
            'starterModels' => self::starterModels($hardware),
            'hasProviders' => Provider::exists(),
        ]);
    }

    /** The recommended chat and file-search models first, then other models that fit. */
    public static function starterModels(array $hardware): array
    {
        $pick = OllamaLibrary::recommend($hardware);
        $wanted = array_unique([$pick['chat'], $pick['embedding'], 'llama3.2:3b', 'gemma3:4b', 'qwen3:8b', 'nomic-embed-text']);

        return collect($wanted)->map(fn ($name) => OllamaLibrary::find($name))->filter()
            ->map(fn ($m) => [
                'name' => $m['name'],
                'size' => 'about '.$m['size'].' GB',
                'note' => $m['note'],
                'fit' => OllamaLibrary::fit($m, $hardware),
                'recommended' => in_array($m['name'], $pick, true),
                'embedding' => in_array('embedding', $m['tags'], true),
            ])->values()->all();
    }

    public function ollama(Request $request)
    {
        $data = $request->validate([
            'url' => ['required', 'url'],
            'model' => ['required', 'string', 'max:200'],
            'installed' => ['array'],
            'pull' => ['array'],
            'pull.*' => ['string', Rule::in(OllamaLibrary::names())],
        ]);
        $provider = Provider::create([
            'name' => 'Ollama (this computer)',
            'driver' => 'ollama',
            'url' => $data['url'],
            'default_model' => $data['model'],
            'models' => array_values(array_diff($data['installed'] ?? [], [$data['model']])),
            'embedding_model' => collect($data['pull'] ?? [])->first(fn ($m) => in_array('embedding', OllamaLibrary::find($m)['tags'] ?? [], true))
                ?? collect($data['installed'] ?? [])->first(fn ($m) => in_array(explode(':', $m)[0], ['nomic-embed-text', 'bge-m3', 'mxbai-embed-large'], true))
                ?? 'nomic-embed-text',
            'enabled' => true,
        ]);
        foreach ($data['pull'] ?? [] as $model) {
            OllamaPulls::put($provider->id, $model, ['state' => 'queued', 'status' => 'waiting', 'completed' => 0, 'total' => 0, 'percent' => 0, 'speed' => 0, 'eta' => null]);
            PullOllamaModel::dispatch($provider->id, $model);
        }
        AuditLog::record('setup.ollama', $provider->url);

        if ($data['pull'] ?? []) {
            return redirect()->route('admin.ollama.show', $provider)->with('success', 'Ollama added. The models are installing now; you can start chatting when they finish.');
        }

        return redirect()->route('chat.index')->with('success', 'Ollama added. You can start chatting.');
    }

    public function cloud(Request $request, ProviderFactory $factory)
    {
        // Default models come from the LaravelAI package config, which tracks provider retirements.
        $defaults = collect(['openai', 'anthropic', 'gemini', 'deepseek', 'groq', 'together'])
            ->mapWithKeys(fn ($d) => [$d => config("ai.providers.{$d}.model")])->all();
        $data = $request->validate([
            'driver' => ['required', Rule::in(array_keys($defaults))],
            'api_key' => ['required', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:200'],
        ]);
        $provider = new Provider([
            'name' => ucfirst($data['driver']),
            'driver' => $data['driver'],
            'api_key' => $data['api_key'],
            'default_model' => ($data['model'] ?? null) ?: $defaults[$data['driver']],
            'enabled' => true,
        ]);
        try {
            $factory->make($provider)->maxTokens(10)->chat([['role' => 'user', 'content' => 'Reply OK']]);
        } catch (Throwable $e) {
            return back()->with('error', 'The key did not work: '.mb_substr($e->getMessage(), 0, 250));
        }
        $provider->save();
        AuditLog::record('setup.cloud', $provider->driver);

        return redirect()->route('chat.index')->with('success', "{$provider->name} works. You can start chatting.");
    }
}
