<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Desktop app only: the key that protects secrets saved in the database (provider
 * API keys, MCP headers, two-factor secrets). Each install makes its own on first
 * run and keeps it in the user's app-data folder, so updates do not lose it and
 * no two computers share it.
 *
 * APP_KEY stays as built into the installer on purpose: NativePHP's Electron side
 * signs its events with the APP_KEY in the packaged .env, and PHP checks them with
 * the same key. Changing app.key here would make PHP refuse every native event.
 */
class DesktopKey
{
    /** Every column that holds an encrypted value. */
    public const ENCRYPTED = [
        'providers' => ['api_key'],
        'mcp_servers' => ['headers'],
        'users' => ['two_factor_secret', 'two_factor_recovery_codes'],
    ];

    public static function enabled(): bool
    {
        return (bool) config('nativephp-internal.running');
    }

    /** Where to find the key a backup needs, for messages to the user. */
    public static function whereToFind(): string
    {
        return self::enabled() ? 'the key file '.self::path() : 'APP_KEY from your .env';
    }

    public static function path(): string
    {
        return (config('nativephp-internal.storage_path') ?: storage_path()).'/app/.app_key';
    }

    /** Use this install's key for model attributes and Fortify's two-factor secrets. */
    public static function register(): void
    {
        if (self::enabled()) {
            Model::encryptUsing(self::encrypter());
        }
    }

    /** Writes with this install's key; also reads what older versions wrote. */
    public static function encrypter(): Encrypter
    {
        return (new Encrypter(self::key(), 'AES-256-CBC'))->previousKeys(self::olderKeys());
    }

    /** This install's key (raw bytes), made on first use. */
    public static function key(): string
    {
        $path = self::path();
        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0750, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('Cannot create the folder for the encryption key: '.dirname($path));
        }
        // Several PHP processes start together, so only one may make the key.
        $file = fopen($path, 'c+');
        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new RuntimeException("Cannot open the encryption key file: {$path}");
        }
        try {
            $saved = trim((string) stream_get_contents($file));
            if ($saved === '') {
                $saved = 'base64:'.base64_encode(random_bytes(32));
                if (fwrite($file, $saved) !== strlen($saved) || ! fflush($file)) {
                    ftruncate($file, 0);
                    throw new RuntimeException("Cannot write the encryption key file: {$path}");
                }
                @fsync($file);
                @chmod($path, 0600);
            }
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }

        // Never replace a damaged key: that would make the saved secrets unreadable for good.
        return self::parse($saved) ?? throw new RuntimeException("The encryption key file is damaged: {$path}. Put back a copy of it.");
    }

    /**
     * Save secrets written by an older version again with this install's key.
     * Values no known key can read are left as they are. Returns how many changed.
     */
    public static function upgradeSecrets(): int
    {
        $own = new Encrypter(self::key(), 'AES-256-CBC');
        $any = self::encrypter();
        $changed = 0;
        foreach (self::ENCRYPTED as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->get(['id', ...$columns]) as $row) {
                foreach ($columns as $column) {
                    $value = $row->{$column};
                    if ($value === null || $value === '' || self::decrypt($own, $value) !== null) {
                        continue;
                    }
                    $plain = self::decrypt($any, $value);
                    if ($plain === null) {
                        Log::warning("Could not read {$table}.{$column} of row {$row->id} with any known key; it has to be entered again.");

                        continue;
                    }
                    // Only if it is still the value read above, so a change made meanwhile wins.
                    $changed += DB::table($table)->where('id', $row->id)->where($column, $value)
                        ->update([$column => $own->encrypt($plain, false)]);
                }
            }
        }

        return $changed;
    }

    /** Keys older desktop installers shipped with (they only read, never write). */
    protected static function olderKeys(): array
    {
        $keys = [...(array) config('workspace.desktop_older_keys', []), (string) config('app.key')];

        return array_values(array_filter(array_map(self::parse(...), $keys)));
    }

    protected static function parse(string $key): ?string
    {
        $raw = base64_decode(str_replace('base64:', '', trim($key)), true);

        return $raw !== false && strlen($raw) === 32 ? $raw : null;
    }

    protected static function decrypt(Encrypter $encrypter, string $value): ?string
    {
        try {
            return $encrypter->decrypt($value, false);
        } catch (Throwable) {
            return null;
        }
    }
}
