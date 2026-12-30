<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Services\OllamaService;
use App\Support\OllamaErrors;
use App\Support\OllamaPulls;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PullOllamaModel implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;

    public int $tries = 1;

    public function __construct(public int $providerId, public string $model, public bool $makeEmbedding = false) {}

    public function handle(OllamaService $ollama): void
    {
        $provider = Provider::withoutGlobalScopes()->findOrFail($this->providerId);
        OllamaPulls::clearCancel($provider->id, $this->model);
        $started = microtime(true);
        $lastWrite = 0.0;
        $samples = [];

        $state = ['state' => 'downloading', 'status' => 'starting', 'completed' => 0, 'total' => 0, 'percent' => 0, 'speed' => 0, 'eta' => null, 'started_at' => (int) $started];
        OllamaPulls::put($provider->id, $this->model, $state);

        $onProgress = function (string $status, int $completed, int $total) use (&$state, &$lastWrite, &$samples, $provider) {
            $now = microtime(true);
            $samples[] = [$now, $completed];
            $samples = array_values(array_filter($samples, fn ($s) => $now - $s[0] <= 8));
            $speed = count($samples) > 1 && $now > $samples[0][0] ? max(0, ($completed - $samples[0][1]) / ($now - $samples[0][0])) : 0;
            $state = array_merge($state, [
                'state' => str_starts_with($status, 'verifying') || str_starts_with($status, 'writing') ? 'verifying' : 'downloading',
                'status' => $status,
                'completed' => $completed,
                'total' => $total,
                'percent' => $total > 0 ? min(100, round($completed / $total * 100, 1)) : 0,
                'speed' => (int) $speed,
                'eta' => $speed > 0 && $total > $completed ? (int) (($total - $completed) / $speed) : null,
            ]);
            if ($now - $lastWrite > 0.7) {
                $lastWrite = $now;
                OllamaPulls::put($provider->id, $this->model, $state);

                return ! OllamaPulls::cancelled($provider->id, $this->model);
            }

            return true;
        };

        try {
            try {
                $ollama->pullWithProgress($provider->url ?: OllamaService::candidateUrls()[0], $this->model, $onProgress);
            } catch (Throwable $e) {
                // Ollama did not answer at the saved address: try the usual places once.
                $other = OllamaService::isUnreachable($e) ? $ollama->findAnother($provider->url) : null;
                if (! $other) {
                    throw $e;
                }
                $provider->url = $other;
                $provider->save();
                $ollama->pullWithProgress($other, $this->model, $onProgress);
            }

            $models = $provider->models ?? [];
            if ($this->model !== $provider->default_model && ! in_array($this->model, $models, true)) {
                $models[] = $this->model;
            }
            $provider->forceFill(['models' => array_values($models)]);
            if ($this->makeEmbedding) {
                $provider->embedding_model = $this->model;
            }
            $provider->save();
            OllamaPulls::put($provider->id, $this->model, array_merge($state, ['state' => 'done', 'status' => 'success', 'percent' => 100, 'eta' => null]));
        } catch (Throwable $e) {
            $cancelled = OllamaPulls::cancelled($provider->id, $this->model);
            OllamaPulls::put($provider->id, $this->model, array_merge($state, [
                'state' => $cancelled ? 'cancelled' : 'failed',
                'error' => $cancelled ? null : OllamaErrors::explain($e, "download of {$this->model}")['message'],
            ]));
            OllamaPulls::clearCancel($provider->id, $this->model);
        }
    }
}
