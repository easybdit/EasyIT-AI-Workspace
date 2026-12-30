<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Talks to Ollama's own API to list, download and remove local models. */
class OllamaService
{
    public const CANDIDATE_URLS = [
        'http://127.0.0.1:11434',
        'http://localhost:11434',
        'http://host.docker.internal:11434',
        'http://ollama:11434',
    ];

    public function detect(): ?array
    {
        foreach (array_unique(array_filter([config('workspace.ollama_url'), ...self::CANDIDATE_URLS])) as $url) {
            try {
                $res = Http::timeout(2)->get("{$url}/api/tags");
                if ($res->successful()) {
                    return ['url' => $url, 'models' => array_column($res->json('models') ?? [], 'name')];
                }
            } catch (\Throwable) {
                // try the next address
            }
        }

        return null;
    }

    public function models(string $url): array
    {
        $res = Http::timeout(10)->get(rtrim($url, '/').'/api/tags');
        if (! $res->successful()) {
            throw new RuntimeException("Ollama answered {$res->status()}.");
        }

        return array_map(fn ($m) => [
            'name' => $m['name'],
            'size_gb' => round(($m['size'] ?? 0) / 1073741824, 2),
            'family' => $m['details']['family'] ?? null,
            'parameters' => $m['details']['parameter_size'] ?? null,
            'quantization' => $m['details']['quantization_level'] ?? null,
            'modified_at' => $m['modified_at'] ?? null,
        ], $res->json('models') ?? []);
    }

    public function pull(string $url, string $model): void
    {
        $res = Http::timeout(3600)->post(rtrim($url, '/').'/api/pull', ['model' => $model, 'stream' => false]);
        if (! $res->successful() || ($res->json('error') ?? null)) {
            throw new RuntimeException('Download failed: '.($res->json('error') ?? $res->status()));
        }
    }

    /**
     * Download a model and report progress. $onProgress gets
     * (status text, bytes done, bytes total) and returns false to stop the download.
     */
    public function pullWithProgress(string $url, string $model, callable $onProgress): void
    {
        $res = Http::withOptions(['stream' => true])->timeout(0)->connectTimeout(10)
            ->post(rtrim($url, '/').'/api/pull', ['model' => $model, 'stream' => true]);
        if (! $res->successful()) {
            throw new RuntimeException('Download failed: Ollama answered '.$res->status().'.');
        }
        $body = $res->toPsrResponse()->getBody();
        if ($body->isSeekable() && $body->tell() > 0) {
            $body->rewind();
        }
        $layers = [];
        $buffer = '';
        $done = false;
        $handle = function (string $line) use (&$layers, &$done, $onProgress, $body) {
            $line = trim($line);
            if ($line === '') {
                return;
            }
            $event = json_decode($line, true) ?: [];
            if (! empty($event['error'])) {
                throw new RuntimeException('Download failed: '.$event['error']);
            }
            if (isset($event['digest'], $event['total'])) {
                $layers[$event['digest']] = [(int) $event['total'], (int) ($event['completed'] ?? 0)];
            }
            $total = array_sum(array_column($layers, 0));
            $completed = array_sum(array_column($layers, 1));
            if ($onProgress($event['status'] ?? '', $completed, $total) === false) {
                $body->close();
                throw new RuntimeException('Download cancelled.');
            }
            if (($event['status'] ?? '') === 'success') {
                $done = true;
            }
        };
        while (! $body->eof()) {
            $buffer .= $body->read(8192);
            while (($pos = strpos($buffer, "\n")) !== false) {
                $handle(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
            }
        }
        $handle($buffer);
        if (! $done) {
            throw new RuntimeException('Download stopped before it finished. Try again: Ollama continues where it stopped.');
        }
    }

    /** Models loaded in memory now, with how much of each sits on the GPU. */
    public function running(string $url): array
    {
        try {
            $res = Http::timeout(5)->get(rtrim($url, '/').'/api/ps');
        } catch (\Throwable) {
            return [];
        }
        if (! $res->successful()) {
            return [];
        }

        return array_map(function ($m) {
            $size = (int) ($m['size'] ?? 0);
            $vram = (int) ($m['size_vram'] ?? 0);

            return [
                'name' => $m['name'] ?? $m['model'] ?? '',
                'size_gb' => round($size / 1073741824, 2),
                'gpu_percent' => $size > 0 ? (int) round($vram / $size * 100) : 0,
                'expires_at' => $m['expires_at'] ?? null,
                'context' => $m['context_length'] ?? null,
            ];
        }, $res->json('models') ?? []);
    }

    public function version(string $url): ?string
    {
        try {
            return Http::timeout(3)->get(rtrim($url, '/').'/api/version')->json('version');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Free a model's memory now (keep_alive 0). */
    public function unload(string $url, string $model): void
    {
        $base = rtrim($url, '/');
        $res = Http::timeout(30)->post("{$base}/api/generate", ['model' => $model, 'keep_alive' => 0]);
        if (! $res->successful()) {
            // Embedding models do not answer /api/generate.
            Http::timeout(30)->post("{$base}/api/embed", ['model' => $model, 'input' => '', 'keep_alive' => 0]);
        }
    }

    public function delete(string $url, string $model): void
    {
        $res = Http::timeout(30)->delete(rtrim($url, '/').'/api/delete', ['model' => $model]);
        if (! $res->successful()) {
            throw new RuntimeException("Ollama could not remove {$model}.");
        }
    }
}
