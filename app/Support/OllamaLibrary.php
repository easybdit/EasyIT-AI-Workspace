<?php

namespace App\Support;

/** The model library and the "does it fit this computer" rules. */
class OllamaLibrary
{
    public static function all(): array
    {
        return config('ollama-library', []);
    }

    public static function names(): array
    {
        return array_column(self::all(), 'name');
    }

    public static function find(string $name): ?array
    {
        return collect(self::all())->firstWhere('name', $name);
    }

    /**
     * gpu: runs on the graphics card (fast); cpu: runs in main memory (slower but fine);
     * tight: may run but will be slow or crowd out other programs; too_big; null: unknown.
     */
    public static function fit(array $model, array $hw): ?string
    {
        $ram = $hw['ram_gb'] ?? null;
        $vram = $hw['gpu']['vram_gb'] ?? null;
        if ($vram && $vram >= $model['size'] * 1.2) {
            return 'gpu';
        }
        if (($hw['gpu']['kind'] ?? null) === 'apple' && $ram && $model['min_ram'] <= $ram) {
            return 'gpu';
        }
        if (! $ram) {
            return null;
        }
        if ($model['min_ram'] <= $ram) {
            return 'cpu';
        }

        return $ram >= $model['size'] * 1.5 ? 'tight' : 'too_big';
    }

    /** The chat model and the file-search model to install on a computer like this one. */
    public static function recommend(array $hw): array
    {
        $ram = $hw['ram_gb'] ?? 8;
        $vram = $hw['gpu']['vram_gb'] ?? 0;
        $chat = match (true) {
            $vram >= 12 || $ram >= 32 => 'qwen3:14b',
            $vram >= 7 || $ram >= 16 => 'qwen3:8b',
            $ram >= 7 => 'gemma3:4b',
            default => 'gemma3:1b',
        };

        return ['chat' => $chat, 'embedding' => $ram >= 7 ? 'bge-m3' : 'nomic-embed-text'];
    }

    public static function forPage(array $hw, array $installed): array
    {
        return array_map(fn ($m) => $m + [
            'fit' => self::fit($m, $hw),
            'installed' => self::isInstalled($m['name'], $installed),
        ], self::all());
    }

    public static function isInstalled(string $name, array $installed): bool
    {
        $base = str_contains($name, ':') ? $name : "{$name}:latest";

        return in_array($name, $installed, true) || in_array($base, $installed, true);
    }
}
