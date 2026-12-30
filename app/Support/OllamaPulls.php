<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Download progress for Ollama models, shared between the queue job and the admin page. */
class OllamaPulls
{
    public static function key(int $providerId, string $model): string
    {
        return "ollama-pull:{$providerId}:{$model}";
    }

    public static function put(int $providerId, string $model, array $state): void
    {
        $state['model'] = $model;
        $state['updated_at'] = now()->timestamp;
        Cache::put(self::key($providerId, $model), $state, 86400);
        $index = Cache::get("ollama-pulls:{$providerId}", []);
        if (! in_array($model, $index, true)) {
            $index[] = $model;
            Cache::put("ollama-pulls:{$providerId}", $index, 86400);
        }
    }

    public static function get(int $providerId, string $model): ?array
    {
        return Cache::get(self::key($providerId, $model));
    }

    /** Active downloads, plus finished or failed ones from the last 10 minutes. */
    public static function all(int $providerId): array
    {
        $out = [];
        foreach (Cache::get("ollama-pulls:{$providerId}", []) as $model) {
            $s = self::get($providerId, $model);
            if (! $s) {
                continue;
            }
            $active = in_array($s['state'], ['queued', 'downloading', 'verifying'], true);
            if ($active || now()->timestamp - ($s['updated_at'] ?? 0) < 600) {
                $out[] = $s;
            }
        }

        return $out;
    }

    public static function cancel(int $providerId, string $model): void
    {
        Cache::put(self::key($providerId, $model).':cancel', true, 3600);
    }

    public static function cancelled(int $providerId, string $model): bool
    {
        return (bool) Cache::get(self::key($providerId, $model).':cancel');
    }

    public static function clearCancel(int $providerId, string $model): void
    {
        Cache::forget(self::key($providerId, $model).':cancel');
    }
}
