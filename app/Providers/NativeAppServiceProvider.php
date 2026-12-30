<?php

namespace App\Providers;

use Illuminate\Support\Facades\Artisan;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Window;

/**
 * Desktop app (Windows, macOS, Linux) through NativePHP. The same Laravel app
 * runs inside, with SQLite in the user's app-data folder and the queue run by
 * NativePHP, so a single person can install it like any other program.
 */
class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        Window::open()
            ->title(config('workspace.name'))
            ->width(1200)
            ->height(800)
            ->minWidth(800)
            ->minHeight(560)
            ->rememberState();
    }

    public function phpIni(): array
    {
        return [
            'memory_limit' => '512M',
            'max_execution_time' => '0',
            'upload_max_filesize' => '25M',
            'post_max_size' => '30M',
        ];
    }
}
