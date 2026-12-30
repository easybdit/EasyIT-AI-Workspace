<?php

namespace App\Console\Commands;

use App\Support\SetupCode;
use Illuminate\Console\Command;

/**
 * php artisan easyit:setup-code
 * Shows the one-time code for creating the owner account on a fresh install.
 * The installers run it and open the sign-up page with the code filled in.
 */
class SetupCodeCommand extends Command
{
    protected $signature = 'easyit:setup-code {--plain : Print only the code (nothing once an account exists)}';

    protected $description = 'Show the one-time code for creating the first (owner) account';

    public function handle(): int
    {
        $code = SetupCode::current();
        if ($this->option('plain')) {
            if ($code) {
                $this->line($code);
            }

            return self::SUCCESS;
        }
        if (! $code) {
            $this->info(SetupCode::enabled() ? 'An owner account already exists, so no setup code is needed.' : 'Setup codes are switched off on this install.');

            return self::SUCCESS;
        }
        $this->line('');
        $this->line('  Setup code for the owner account: '.$code);
        $this->line('  Open '.rtrim((string) config('app.url'), '/').'/register?setup='.$code);
        $this->line('');

        return self::SUCCESS;
    }
}
