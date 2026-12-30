<?php

namespace App\Console\Commands;

use App\Support\BackupRestorer;
use Illuminate\Console\Command;
use Throwable;

/** php artisan easyit:restore storage/app/backups/backup-2027-01-05-020000.zip */
class Restore extends Command
{
    protected $signature = 'easyit:restore {file : The backup zip} {--force : Do not ask}';

    protected $description = 'Replace all data and uploaded files with a backup';

    public function handle(BackupRestorer $restorer): int
    {
        if (! $this->option('force') && ! $this->confirm('This replaces ALL current data with the backup. Continue?')) {
            return self::FAILURE;
        }
        try {
            $r = $restorer->restore($this->argument('file'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Restored {$r['rows']} rows in {$r['tables']} tables and {$r['files']} files.");
        $this->line('Use the same APP_KEY as when the backup was made, or saved API keys cannot be read.');

        return self::SUCCESS;
    }
}
