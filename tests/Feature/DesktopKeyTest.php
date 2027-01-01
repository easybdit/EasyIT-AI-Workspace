<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Support\DesktopKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Fortify\Fortify;
use RuntimeException;
use Tests\TestCase;

/** The desktop app keeps saved secrets readable after an update (audit SEC-15). */
class DesktopKeyTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'easyit-key-'.bin2hex(random_bytes(6));
        config(['nativephp-internal.running' => true, 'nativephp-internal.storage_path' => $this->storage]);
    }

    protected function tearDown(): void
    {
        Model::encryptUsing(null);
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function newKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /** What a newly installed version does when it starts: its own APP_KEY, the same app-data folder. */
    private function startVersion(string $appKey): void
    {
        config(['app.key' => $appKey]);
        $this->app->forgetInstance('encrypter');
        DesktopKey::register();
    }

    public function test_saved_secrets_survive_an_update_with_a_new_app_key(): void
    {
        $owner = $this->owner();
        $this->startVersion($this->newKey());
        $id = $this->provider($owner, ['api_key' => 'sk-secret'])->id;
        $owner->forceFill(['two_factor_secret' => Fortify::currentEncrypter()->encrypt('TOTP')])->save();

        $this->startVersion($this->newKey());

        $this->assertSame('sk-secret', Provider::withoutGlobalScopes()->findOrFail($id)->api_key);
        $this->assertSame('TOTP', Fortify::currentEncrypter()->decrypt($owner->fresh()->two_factor_secret));
    }

    public function test_secrets_from_v0_1_4_are_read_and_moved_to_the_installs_own_key(): void
    {
        $shipped = $this->newKey();
        $old = new Encrypter(base64_decode(substr($shipped, 7)), 'AES-256-CBC');
        $owner = $this->owner();
        $id = $this->provider($owner)->id;
        DB::table('providers')->where('id', $id)->update(['api_key' => $old->encrypt('sk-old', false)]);
        $owner->forceFill(['two_factor_secret' => $old->encrypt('TOTP')])->save();

        config(['workspace.desktop_older_keys' => [$shipped]]);
        $this->startVersion($this->newKey());
        $this->assertSame('sk-old', Provider::withoutGlobalScopes()->findOrFail($id)->api_key);

        $this->assertSame(2, DesktopKey::upgradeSecrets());
        $this->assertSame(0, DesktopKey::upgradeSecrets());

        // The key inside the old installer no longer opens anything.
        config(['workspace.desktop_older_keys' => []]);
        $this->startVersion($this->newKey());
        $this->assertSame('sk-old', Provider::withoutGlobalScopes()->findOrFail($id)->api_key);
        $this->assertSame('TOTP', Fortify::currentEncrypter()->decrypt($owner->fresh()->two_factor_secret));
    }

    public function test_the_shipped_keys_of_older_installers_are_usable(): void
    {
        $this->assertNotEmpty(config('workspace.desktop_older_keys'));
        foreach (config('workspace.desktop_older_keys') as $shipped) {
            $old = new Encrypter(base64_decode(substr($shipped, 7)), 'AES-256-CBC');
            $this->assertSame('sk-old', DesktopKey::encrypter()->decrypt($old->encrypt('sk-old', false), false));
        }
    }

    public function test_a_value_no_key_can_read_is_left_alone(): void
    {
        $id = $this->provider($this->owner())->id;
        $lost = (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encrypt('sk-lost', false);
        DB::table('providers')->where('id', $id)->update(['api_key' => $lost]);
        $this->startVersion($this->newKey());

        $this->assertSame(0, DesktopKey::upgradeSecrets());
        $this->assertSame($lost, DB::table('providers')->where('id', $id)->value('api_key'));
    }

    public function test_the_app_key_used_for_native_events_is_not_changed(): void
    {
        $shipped = $this->newKey();
        $this->startVersion($shipped);

        $this->assertSame(base64_decode(substr($shipped, 7)), app('encrypter')->getKey());
        $this->assertNotSame(app('encrypter')->getKey(), DesktopKey::key());
    }

    public function test_each_install_has_its_own_key_and_a_damaged_one_is_not_replaced(): void
    {
        $first = DesktopKey::key();
        $this->assertSame($first, DesktopKey::key());

        file_put_contents(DesktopKey::path(), 'damaged');
        try {
            DesktopKey::key();
            $this->fail('A damaged key was accepted.');
        } catch (RuntimeException) {
            $this->assertSame('damaged', file_get_contents(DesktopKey::path()));
        }

        unlink(DesktopKey::path());
        $this->assertNotSame($first, DesktopKey::key());
    }

    public function test_docker_and_no_docker_installs_keep_using_app_key(): void
    {
        config(['nativephp-internal.running' => false]);
        DesktopKey::register();

        $this->assertNull(Model::$encrypter);
        $this->assertFileDoesNotExist(DesktopKey::path());
    }
}
