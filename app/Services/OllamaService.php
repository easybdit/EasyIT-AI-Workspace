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
        foreach (self::CANDIDATE_URLS as $url) {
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
        $res = Http::timeout(10)->get(rtrim($url, '/') . '/api/tags');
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
        $res = Http::timeout(3600)->post(rtrim($url, '/') . '/api/pull', ['model' => $model, 'stream' => false]);
        if (! $res->successful() || ($res->json('error') ?? null)) {
            throw new RuntimeException('Download failed: ' . ($res->json('error') ?? $res->status()));
        }
    }

    public function delete(string $url, string $model): void
    {
        $res = Http::timeout(30)->delete(rtrim($url, '/') . '/api/delete', ['model' => $model]);
        if (! $res->successful()) {
            throw new RuntimeException("Ollama could not remove {$model}.");
        }
    }
}
