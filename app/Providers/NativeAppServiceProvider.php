<?php

namespace App\Providers;

use App\Support\DesktopKey;
use Illuminate\Support\Facades\Artisan;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\Window;

/**
 * Desktop app (Windows, macOS, Linux) through NativePHP. The same Laravel app
 * runs inside, with SQLite in the user's app-data folder and the queue worker
 * and scheduler run by NativePHP, so one person can install it like any other
 * program. The first account made in it owns the workspace, and the setup page
 * finds Ollama on this computer (http://127.0.0.1:11434).
 */
class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        // NativePHP also migrates when the app version changes; this covers a fresh database.
        Artisan::call('migrate', ['--force' => true]);

        // Secrets saved by v0.1.4 used the key inside the installer; move them to this install's key.
        rescue(fn () => DesktopKey::upgradeSecrets());

        Menu::create(
            Menu::app(),
            Menu::file(),
            Menu::edit(),
            Menu::make(Menu::reload(), Menu::fullscreen())->label('View'),
            Menu::window(),
            Menu::make(
                Menu::link('https://github.com/easybdit/EasyIT-AI-Workspace#readme', 'Guide')->openInBrowser(),
                Menu::link('https://github.com/easybdit/EasyIT-AI-Workspace/issues', 'Report a problem')->openInBrowser(),
                Menu::link('https://ollama.com/download', 'Get Ollama (free local AI)')->openInBrowser(),
            )->label('Help'),
        );

        Window::open()
            ->title(config('workspace.name'))
            ->width(1200)
            ->height(800)
            ->minWidth(800)
            ->minHeight(560)
            ->showDevTools(false)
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
