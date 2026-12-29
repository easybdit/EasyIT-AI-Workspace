<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PullOllamaModel;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Services\OllamaService;
use App\Services\ProviderFactory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/** First-run wizard: get from a fresh install to a working chat in a few minutes. */
class SetupController extends Controller
{
    public const STARTER_MODELS = [
        ['name' => 'llama3.2:3b', 'size' => 'about 2 GB', 'note' => 'Fast, runs on 8 GB RAM'],
        ['name' => 'qwen3:8b', 'size' => 'about 5 GB', 'note' => 'Better answers, wants 16 GB RAM or a GPU'],
        ['name' => 'gemma3:4b', 'size' => 'about 3 GB', 'note' => 'Good with many languages'],
        ['name' => 'nomic-embed-text', 'size' => 'about 0.3 GB', 'note' => 'Needed for file search'],
    ];

    public function show(OllamaService $ollama)
    {
        return Inertia::render('Admin/Setup', [
            'ollama' => $ollama->detect(),
            'starterModels' => self::STARTER_MODELS,
            'hasProviders' => Provider::exists(),
        ]);
    }

    public function ollama(Request $request)
    {
        $data = $request->validate([
            'url' => ['required', 'url'],
            'model' => ['required', 'string', 'max:200'],
            'installed' => ['array'],
            'pull' => ['array'],
            'pull.*' => ['string', Rule::in(array_column(self::STARTER_MODELS, 'name'))],
        ]);
        $provider = Provider::create([
            'name' => 'Ollama (this computer)',
            'driver' => 'ollama',
            'url' => $data['url'],
            'default_model' => $data['model'],
            'models' => array_values(array_diff($data['installed'] ?? [], [$data['model']])),
            'embedding_model' => 'nomic-embed-text',
            'enabled' => true,
        ]);
        foreach ($data['pull'] ?? [] as $model) {
            PullOllamaModel::dispatch($provider->id, $model);
        }
        AuditLog::record('setup.ollama', $provider->url);

        return redirect()->route('chat.index')->with('success', ($data['pull'] ?? []) ? 'Ollama added. Models are downloading in the background.' : 'Ollama added. You can start chatting.');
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
            return back()->with('error', 'The key did not work: ' . mb_substr($e->getMessage(), 0, 250));
        }
        $provider->save();
        AuditLog::record('setup.cloud', $provider->driver);

        return redirect()->route('chat.index')->with('success', "{$provider->name} works. You can start chatting.");
    }
}
