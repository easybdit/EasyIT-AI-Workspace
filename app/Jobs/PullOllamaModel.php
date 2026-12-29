<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Services\OllamaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PullOllamaModel implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3700;

    public int $tries = 1;

    public function __construct(public int $providerId, public string $model)
    {
    }

    public function handle(OllamaService $ollama): void
    {
        $key = "ollama-pull:{$this->providerId}:{$this->model}";
        $provider = Provider::withoutGlobalScopes()->findOrFail($this->providerId);
        Cache::put($key, 'downloading', 3600);
        try {
            $ollama->pull($provider->url ?: 'http://127.0.0.1:11434', $this->model);
            $models = $provider->models ?? [];
            if ($this->model !== $provider->default_model && ! in_array($this->model, $models, true)) {
                $models[] = $this->model;
                $provider->update(['models' => $models]);
            }
            Cache::put($key, 'done', 600);
        } catch (Throwable $e) {
            Cache::put($key, 'failed: ' . mb_substr($e->getMessage(), 0, 200), 600);
        }
    }
}
