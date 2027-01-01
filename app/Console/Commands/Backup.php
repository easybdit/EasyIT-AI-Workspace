<?php

namespace App\Console\Commands;

use App\Support\DesktopKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

/**
 * php artisan easyit:backup
 * Writes one zip with every table as JSON plus uploaded files. Works the same
 * on SQLite and MySQL, on Windows, Linux and Mac, with no mysqldump needed.
 */
class Backup extends Command
{
    protected $signature = 'easyit:backup {--path= : Folder for the zip (default storage/app/backups)} {--keep=7 : How many backups to keep}';

    protected $description = 'Back up the database and uploaded files to one zip file';

    public function handle(): int
    {
        $dir = $this->option('path') ?: storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = $dir.DIRECTORY_SEPARATOR.'backup-'.now()->format('Y-m-d-His-v').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE) !== true) {
            $this->error("Cannot write {$file}");

            return self::FAILURE;
        }

        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            $rows = [];
            DB::table($table)->orderByRaw('1')->chunk(1000, function ($chunk) use (&$rows) {
                foreach ($chunk as $row) {
                    $rows[] = (array) $row;
                }
            });
            $zip->addFromString("database/{$table}.json", json_encode($rows, JSON_UNESCAPED_UNICODE));
        }

        foreach (['app/private', 'app/public'] as $base) {
            $root = storage_path($base);
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && ! str_contains($f->getPathname(), 'backups')) {
                    $zip->addFile($f->getPathname(), 'files/'.$base.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1)));
                }
            }
        }
        $zip->addFromString('README.txt', 'EasyIT AI Workspace backup made '.now()->toDateTimeString().".\nKeep ".DesktopKey::whereToFind()." with it: API keys in the database are encrypted with that key.\n");
        $zip->close();

        $all = glob($dir.DIRECTORY_SEPARATOR.'backup-*.zip');
        sort($all);
        foreach (array_slice($all, 0, max(0, count($all) - (int) $this->option('keep'))) as $old) {
            unlink($old);
        }

        $this->info("Backup written: {$file}");

        return self::SUCCESS;
    }
}
