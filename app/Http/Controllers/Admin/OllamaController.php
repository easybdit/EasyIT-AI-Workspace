<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PullOllamaModel;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Services\OllamaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Throwable;

class OllamaController extends Controller
{
    public function show(Provider $provider, OllamaService $ollama)
    {
        abort_unless($provider->driver === 'ollama', 404);
        try {
            $models = $ollama->models($provider->url ?: 'http://127.0.0.1:11434');
            $error = null;
        } catch (Throwable $e) {
            $models = [];
            $error = 'Ollama could not be reached at ' . ($provider->url ?: 'http://127.0.0.1:11434') . '. Check that it is running.';
        }
        $downloads = collect(array_column(SetupController::STARTER_MODELS, 'name'))
            ->mapWithKeys(fn ($m) => [$m => Cache::get("ollama-pull:{$provider->id}:{$m}")])->filter();

        return Inertia::render('Admin/Ollama', [
            'provider' => $provider->only(['id', 'name', 'url', 'default_model']),
            'models' => $models,
            'error' => $error,
            'starterModels' => SetupController::STARTER_MODELS,
            'downloads' => $downloads,
        ]);
    }

    public function pull(Request $request, Provider $provider)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $data = $request->validate(['model' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._:\/-]+$/']]);
        Cache::put("ollama-pull:{$provider->id}:{$data['model']}", 'queued', 3600);
        PullOllamaModel::dispatch($provider->id, $data['model']);
        AuditLog::record('ollama.pull', $data['model']);

        return back()->with('success', "Downloading {$data['model']}. Large models can take a while.");
    }

    public function destroy(Request $request, Provider $provider, OllamaService $ollama)
    {
        abort_unless($provider->driver === 'ollama', 404);
        $model = $request->validate(['model' => ['required', 'string', 'max:200']])['model'];
        try {
            $ollama->delete($provider->url ?: 'http://127.0.0.1:11434', $model);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $provider->update(['models' => array_values(array_diff($provider->models ?? [], [$model]))]);
        AuditLog::record('ollama.delete', $model);

        return back()->with('success', "{$model} removed.");
    }
}
