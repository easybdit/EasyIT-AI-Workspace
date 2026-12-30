<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * A one-time code for creating the first (owner) account. The installer shows it
 * and opens the sign-up page with it, so someone else on the network cannot claim
 * a fresh install before its owner does. Kept outside the backed-up folders.
 */
class SetupCode
{
    public static function enabled(): bool
    {
        return (bool) config('workspace.setup_code');
    }

    public static function path(): string
    {
        return storage_path('app/.setup-code');
    }

    /** True while nobody has an account yet and the code is switched on. */
    public static function required(): bool
    {
        return self::enabled() && User::count() === 0;
    }

    /** The code for this install, made on first use. Null once an account exists. */
    public static function current(): ?string
    {
        if (! self::required()) {
            return null;
        }
        $path = self::path();
        $code = is_file($path) ? trim((string) file_get_contents($path)) : '';
        if ($code === '') {
            $code = Str::upper(Str::random(4).'-'.Str::random(4));
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0750, true);
            }
            file_put_contents($path, $code);
            @chmod($path, 0600);
        }

        return $code;
    }

    public static function matches(?string $given): bool
    {
        $code = self::current();

        return $code !== null && is_string($given) && hash_equals(Str::upper($code), Str::upper(trim($given)));
    }

    public static function forget(): void
    {
        if (is_file(self::path())) {
            @unlink(self::path());
        }
    }
}
