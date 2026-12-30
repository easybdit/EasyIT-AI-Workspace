<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/** Puts a backup made by "php artisan easyit:backup" back: every table and the uploaded files. */
class BackupRestorer
{
    public const PUBLIC_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'avif', 'ico'];

    public const BLOCKED_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'cgi', 'pl', 'py', 'sh', 'bat', 'cmd', 'ps1', 'exe', 'dll', 'so', 'com', 'scr', 'vbs', 'jsp', 'asp', 'aspx'];

    public function restore(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('This file is not a backup zip.');
        }
        if ($zip->locateName('README.txt') === false || ! str_contains((string) $zip->getFromName('README.txt'), 'EasyIT AI Workspace backup')) {
            $zip->close();
            throw new RuntimeException('This zip is not an EasyIT AI Workspace backup.');
        }

        $existing = collect(Schema::getTableListing())
            ->map(fn ($t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t)->all();
        $tables = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^database/([A-Za-z0-9_]+)\.json$#', $name, $m) && in_array($m[1], $existing, true)) {
                $tables[$m[1]] = $name;
            }
        }
        if (! isset($tables['users'], $tables['teams'])) {
            $zip->close();
            throw new RuntimeException('The backup has no users or teams, so it was not restored.');
        }

        $order = $this->dependencyOrder(array_keys($tables));
        $rows = 0;
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($zip, $tables, $order, &$rows) {
                // Empty children before parents, then fill parents before children, so this
                // works even where the database keeps checking foreign keys.
                foreach (array_reverse($order) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($order as $table) {
                    $entry = $tables[$table];
                    $data = json_decode((string) $zip->getFromName($entry), true) ?: [];
                    $columns = Schema::getColumnListing($table);
                    foreach (array_chunk($data, 200) as $chunk) {
                        DB::table($table)->insert(array_map(fn ($r) => array_intersect_key($r, array_flip($columns)), $chunk));
                        $rows += count($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Uploaded files: only paths inside storage/app/private and storage/app/public.
        // storage/app/public is served by the web server, so only pictures may go there,
        // and nothing that a web server could run goes anywhere.
        $files = 0;
        $skipped = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! preg_match('#^files/(app/(?:private|public))/(.+)$#', $name, $m) || str_contains($m[2], '..')) {
                continue;
            }
            if (str_starts_with(basename($m[2]), '.')) {
                continue; // .gitignore and other hidden files are not uploads
            }
            if (! self::fileAllowed($m[1], $m[2])) {
                $skipped++;

                continue;
            }
            $target = storage_path($m[1].'/'.$m[2]);
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0750, true);
            }
            file_put_contents($target, $zip->getFromIndex($i));
            $files++;
        }
        $zip->close();

        return ['tables' => count($tables), 'rows' => $rows, 'files' => $files, 'skipped' => $skipped];
    }

    /** Pictures only in the public folder; no scripts or server settings anywhere. */
    public static function fileAllowed(string $base, string $relative): bool
    {
        $relative = str_replace('\\', '/', $relative);
        if (str_contains($relative, "\0") || str_starts_with($relative, '/')) {
            return false;
        }
        foreach (explode('/', $relative) as $part) {
            // .htaccess, .user.ini and other hidden files can change how a server runs code.
            if ($part === '' || str_starts_with($part, '.')) {
                return false;
            }
        }
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if ($base === 'app/public') {
            return in_array($ext, self::PUBLIC_EXTENSIONS, true);
        }

        return ! in_array($ext, self::BLOCKED_EXTENSIONS, true);
    }

    /** Tables sorted so that every table comes after the tables it points to. */
    protected function dependencyOrder(array $tables): array
    {
        $deps = [];
        foreach ($tables as $t) {
            $deps[$t] = collect(rescue(fn () => Schema::getForeignKeys($t), [], false))
                ->pluck('foreign_table')->filter(fn ($f) => $f !== $t && in_array($f, $tables, true))->unique()->values()->all();
        }
        $order = [];
        while ($deps) {
            $ready = array_keys(array_filter($deps, fn ($d) => ! array_diff($d, $order)));
            if (! $ready) {
                // A loop of references: add the rest as they are.
                $ready = array_keys($deps);
            }
            sort($ready);
            foreach ($ready as $t) {
                $order[] = $t;
                unset($deps[$t]);
            }
        }

        return $order;
    }
}
