<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Finds the RAM and GPU of the computer running this app, so the Ollama pages can
 * suggest models that fit. When Ollama runs on another computer, admins enter its RAM.
 */
class HardwareService
{
    public function detect(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('easyit-hardware');
        }

        return Cache::remember('easyit-hardware', 600, fn () => [
            'os' => PHP_OS_FAMILY,
            'ram_gb' => $this->ramGb(),
            'gpu' => $this->gpu(),
        ]);
    }

    protected function ramGb(): ?float
    {
        try {
            if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/meminfo')) {
                if (preg_match('/MemTotal:\s+(\d+)\s+kB/', (string) file_get_contents('/proc/meminfo'), $m)) {
                    return round($m[1] / 1048576, 1);
                }
            }
            if (PHP_OS_FAMILY === 'Darwin') {
                $bytes = (int) trim($this->run(['sysctl', '-n', 'hw.memsize']));

                return $bytes > 0 ? round($bytes / 1073741824, 1) : null;
            }
            if (PHP_OS_FAMILY === 'Windows') {
                $bytes = (int) trim($this->run(['powershell', '-NoProfile', '-Command', '(Get-CimInstance Win32_ComputerSystem).TotalPhysicalMemory']));

                return $bytes > 0 ? round($bytes / 1073741824, 1) : null;
            }
        } catch (Throwable) {
            // unknown
        }

        return null;
    }

    /** @return array{name: string, vram_gb: ?float, kind: string}|null */
    protected function gpu(): ?array
    {
        try {
            $out = trim($this->run(['nvidia-smi', '--query-gpu=name,memory.total', '--format=csv,noheader,nounits']));
            if ($out !== '') {
                [$name, $mb] = array_map('trim', explode(',', strtok($out, "\n")) + [1 => 0]);

                return ['name' => $name, 'vram_gb' => round(((int) $mb) / 1024, 1), 'kind' => 'nvidia'];
            }
        } catch (Throwable) {
            // no NVIDIA tools
        }
        if (PHP_OS_FAMILY === 'Darwin' && php_uname('m') === 'arm64') {
            return ['name' => 'Apple Silicon (shares main memory)', 'vram_gb' => null, 'kind' => 'apple'];
        }
        if (PHP_OS_FAMILY === 'Linux' && file_exists('/dev/kfd')) {
            return ['name' => 'AMD GPU (ROCm)', 'vram_gb' => null, 'kind' => 'amd'];
        }

        return null;
    }

    protected function run(array $command): string
    {
        $result = Process::timeout(4)->run($command);

        return $result->successful() ? $result->output() : '';
    }
}
