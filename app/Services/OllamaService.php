<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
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

    /** True when this app runs inside a Docker container, where 127.0.0.1 is the container itself. */
    public static function inDocker(): bool
    {
        return filter_var(config('workspace.in_docker'), FILTER_VALIDATE_BOOLEAN) || is_file('/.dockerenv');
    }

    /**
     * The usual places Ollama answers, best first: inside Docker the Ollama container
     * and then the computer running Docker; otherwise this computer.
     */
    public static function candidateUrls(): array
    {
        $usual = self::inDocker()
            ? ['http://ollama:11434', 'http://host.docker.internal:11434', 'http://127.0.0.1:11434']
            : ['http://127.0.0.1:11434', 'http://localhost:11434', 'http://host.docker.internal:11434', 'http://ollama:11434'];

        return array_values(array_unique(array_filter([self::clean(config('workspace.ollama_url')), ...$usual])));
    }

    /** True for an empty address or one of the usual ones, which the app may replace by one that works. */
    public static function isUsualUrl(?string $url): bool
    {
        $url = self::clean($url);

        return $url === null || in_array($url, [...self::CANDIDATE_URLS, ...self::candidateUrls()], true);
    }

    public static function clean(?string $url): ?string
    {
        $url = trim((string) $url);

        return $url === '' ? null : rtrim($url, '/');
    }

    public function reachable(string $url, int $timeout = 2): bool
    {
        try {
            return Http::timeout($timeout)->connectTimeout($timeout)->get(rtrim($url, '/').'/api/tags')->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function detect(): ?array
    {
        $cached = Cache::get('ollama.url');
        foreach (array_unique(array_filter([$cached, ...self::candidateUrls()])) as $url) {
            try {
                $res = Http::timeout(2)->connectTimeout(2)->get("{$url}/api/tags");
                if ($res->successful()) {
                    Cache::put('ollama.url', $url, now()->addMinutes(10));

                    return ['url' => $url, 'models' => array_column($res->json('models') ?? [], 'name')];
                }
            } catch (\Throwable) {
                // try the next address
            }
        }
        Cache::forget('ollama.url');

        return null;
    }

    /**
     * An address where Ollama answers, other than the saved one, or null.
     * A custom address the admin typed is never swapped for another.
     */
    public function findAnother(?string $saved): ?string
    {
        if (! self::isUsualUrl($saved)) {
            return null;
        }
        $found = $this->detect();

        return $found && $found['url'] !== self::clean($saved) ? $found['url'] : null;
    }

    /** Is this error Ollama not answering at that address (not running, or not reachable)? */
    public static function isUnreachable(\Throwable|string $e): bool
    {
        $msg = strtolower(is_string($e) ? $e : $e->getMessage());

        foreach (['connection refused', 'could not resolve', 'curl error 6', 'curl error 7', 'failed to connect', 'connection timed out', 'no route to host', 'name or service not known', 'actively refused', 'failed to open stream', 'connectexception'] as $needle) {
            if (str_contains($msg, $needle)) {
                return true;
            }
        }

        return $e instanceof ConnectionException;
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
