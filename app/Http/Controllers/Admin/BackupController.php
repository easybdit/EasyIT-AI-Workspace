<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\BackupRestorer;
use App\Support\Install;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Backups hold every team's data, so only owners (and the first user of a
 * self-hosted install) can make, download or restore them.
 */
class BackupController extends Controller
{
    protected function dir(): string
    {
        return storage_path('app/backups');
    }

    protected function ensureOwner(Request $request): void
    {
        $u = $request->user();
        abort_unless(Install::canManageBackups($u), 403, 'Only the owner of this install can manage backups.');
    }

    public static function list(): array
    {
        $files = glob(storage_path('app/backups').DIRECTORY_SEPARATOR.'backup-*.zip') ?: [];
        rsort($files);

        return array_map(fn ($f) => ['name' => basename($f), 'size_mb' => round(filesize($f) / 1048576, 1), 'date' => date('Y-m-d H:i', filemtime($f))], $files);
    }

    public function index(Request $request)
    {
        $this->ensureOwner($request);

        return response()->json(['backups' => self::list()]);
    }

    public function store(Request $request)
    {
        $this->ensureOwner($request);
        Artisan::call('easyit:backup');
        AuditLog::record('backup.created');

        return back()->with('success', 'Backup made. You can download it below.');
    }

    public function download(Request $request, string $name)
    {
        $this->ensureOwner($request);
        $path = $this->dir().DIRECTORY_SEPARATOR.basename($name);
        abort_unless(is_file($path), 404);
        AuditLog::record('backup.downloaded', $name);

        return response()->download($path);
    }

    public function restore(Request $request, BackupRestorer $restorer)
    {
        $this->ensureOwner($request);
        $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:2097152'],
            'confirm' => ['required', 'in:RESTORE'],
        ], ['confirm.in' => 'Type RESTORE to confirm.']);

        // Keep a safety copy of the current data first.
        Artisan::call('easyit:backup', ['--keep' => 30]);
        try {
            $r = $restorer->restore($request->file('file')->getRealPath());
        } catch (Throwable $e) {
            return back()->with('error', 'Restore failed, nothing was changed: '.$e->getMessage());
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();

        $skipped = ($r['skipped'] ?? 0) > 0 ? " {$r['skipped']} files were left out because they are not allowed in a backup (for example scripts)." : '';

        return redirect()->route('login')->with('success', "Restored {$r['rows']} rows and {$r['files']} files.{$skipped} Please sign in again.");
    }
}
