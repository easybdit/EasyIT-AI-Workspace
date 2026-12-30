<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Provider;
use App\Services\HardwareService;
use App\Services\OllamaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Throwable;

class HealthController extends Controller
{
    public function index(HardwareService $hw, OllamaService $ollama)
    {
        $checks = [];

        try {
            DB::select('select 1');
            $checks[] = ['name' => 'Database', 'ok' => true, 'detail' => DB::connection()->getDriverName()];
        } catch (Throwable $e) {
            $checks[] = ['name' => 'Database', 'ok' => false, 'detail' => $e->getMessage()];
        }

        $pending = rescue(fn () => DB::table('jobs')->count(), null, false);
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), null, false);
        $checks[] = ['name' => 'Background queue', 'ok' => $failed === 0 && $pending < 100,
            'detail' => "{$pending} waiting, {$failed} failed".($pending > 0 ? '. If this number never drops, start the queue worker.' : '')];

        $free = @disk_free_space(storage_path());
        $checks[] = ['name' => 'Disk space', 'ok' => $free === false || $free > 2 * 1073741824,
            'detail' => $free === false ? 'unknown' : round($free / 1073741824, 1).' GB free'];

        $checks[] = ['name' => 'Storage folder writable', 'ok' => is_writable(storage_path('app')), 'detail' => storage_path('app')];
        $checks[] = ['name' => 'PHP', 'ok' => version_compare(PHP_VERSION, '8.3', '>='), 'detail' => PHP_VERSION.' on '.PHP_OS_FAMILY];
        $checks[] = ['name' => 'Debug mode off', 'ok' => ! config('app.debug') || app()->environment('local'), 'detail' => config('app.debug') ? 'APP_DEBUG is on' : 'off'];

        $hardware = $hw->detect(true);
        $checks[] = ['name' => 'This computer', 'ok' => ($hardware['ram_gb'] ?? 8) >= 4,
            'detail' => ($hardware['ram_gb'] ? $hardware['ram_gb'].' GB RAM' : 'RAM unknown').' · '.($hardware['gpu']['name'] ?? 'no GPU found, AI runs on the CPU')
                .(isset($hardware['gpu']['vram_gb']) ? " ({$hardware['gpu']['vram_gb']} GB)" : '')];

        foreach (Provider::where('enabled', true)->get() as $p) {
            $checks[] = $this->providerCheck($p);
            if ($p->driver === 'ollama') {
                $checks[] = $this->gpuCheck($p, $ollama);
            }
        }

        $u = request()->user();
        $canBackup = $u->is_super_admin || ($u->roleIn() === 'owner' && config('workspace.mode') === 'selfhosted');

        return Inertia::render('Admin/Health', ['checks' => $checks, 'backups' => $canBackup ? BackupController::list() : null]);
    }

    /** Is Ollama running the loaded models on the graphics card or only on the CPU? */
    protected function gpuCheck(Provider $p, OllamaService $ollama): array
    {
        $running = rescue(fn () => $ollama->running($p->url ?: 'http://127.0.0.1:11434'), [], false);
        $name = "GPU use: {$p->name}";
        if (! $running) {
            return ['name' => $name, 'ok' => true, 'detail' => 'No model is loaded right now. Send one chat message, then check again.'];
        }
        $parts = array_map(fn ($m) => "{$m['name']}: ".match (true) {
            $m['gpu_percent'] >= 95 => 'GPU',
            $m['gpu_percent'] <= 0 => 'CPU only',
            default => "{$m['gpu_percent']}% GPU, rest CPU",
        }, $running);
        $min = min(array_column($running, 'gpu_percent'));

        return ['name' => $name, 'ok' => $min >= 95, 'detail' => implode(' · ', $parts)
            .($min < 95 ? '. Answers are slower on the CPU: a smaller model or a GPU helps.' : '')];
    }

    protected function providerCheck(Provider $p): array
    {
        $url = rtrim($p->url ?: match ($p->driver) {
            'ollama' => 'http://127.0.0.1:11434',
            'openai' => 'https://api.openai.com/v1',
            'anthropic' => 'https://api.anthropic.com/v1',
            'gemini' => 'https://generativelanguage.googleapis.com',
            'deepseek' => 'https://api.deepseek.com',
            'groq' => 'https://api.groq.com/openai/v1',
            'together' => 'https://api.together.xyz/v1',
            default => '',
        }, '/');
        $target = $p->driver === 'ollama' ? "{$url}/api/tags" : $url;
        try {
            $status = Http::timeout(5)->get($target)->status();
            $ok = $status < 500;

            return ['name' => "Provider: {$p->name}", 'ok' => $ok, 'detail' => "reachable (HTTP {$status})"];
        } catch (Throwable $e) {
            return ['name' => "Provider: {$p->name}", 'ok' => false, 'detail' => 'not reachable'];
        }
    }
}
