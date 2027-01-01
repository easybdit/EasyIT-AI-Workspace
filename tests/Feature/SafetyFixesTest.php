<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\KnowledgeBase;
use App\Models\Team;
use App\Models\TeamInvite;
use App\Models\User;
use App\Services\Tools\ToolRegistry;
use App\Support\BackupRestorer;
use App\Support\SetupCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** The first-week safety fixes from the audit (docs/audit/IMPROVEMENT_ROADMAP.md, P0-1 to P0-6). */
class SafetyFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        SetupCode::forget();
        parent::tearDown();
    }

    protected function register(array $extra = [])
    {
        return $this->post('/register', array_merge([
            'name' => 'Someone', 'email' => 'someone@example.test',
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ], $extra));
    }

    // P0-1 ---------------------------------------------------------------

    public function test_a_removed_member_gets_no_team_of_their_own_and_no_backups(): void
    {
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        [, $plain] = ApiToken::issue($member, 'laptop');

        $this->actingAs($owner)->delete("/admin/users/{$member->id}")->assertRedirect();
        $this->assertSame(0, ApiToken::withoutGlobalScopes()->where('user_id', $member->id)->count());

        $member = $member->fresh();
        $this->actingAs($member)->get('/chat')->assertRedirect('/login')->assertSessionHas('error');
        $this->assertSame(0, $member->fresh()->teams()->count(), 'No new team is made for a removed member.');
        $this->assertGuest();

        $this->actingAs($member->fresh())->getJson('/admin/backups')->assertForbidden();
        $this->actingAs($member->fresh())->post('/admin/backups')->assertRedirect('/login');
        $this->withToken($plain)->getJson('/api/v1/models')->assertUnauthorized();
    }

    public function test_only_the_install_owner_can_manage_backups(): void
    {
        config(['workspace.mode' => 'selfhosted']);
        $installOwner = $this->owner();
        $otherOwner = $this->owner(); // owner of a second team, not of the organisation

        $this->actingAs($otherOwner)->getJson('/admin/backups')->assertForbidden();
        $this->actingAs($otherOwner)->post('/admin/backups')->assertForbidden();
        $this->actingAs($otherOwner)->get('/admin/health')->assertInertia(fn ($p) => $p->where('backups', null));
        $this->actingAs($installOwner)->getJson('/admin/backups')->assertOk();
    }

    public function test_an_api_token_stops_working_when_its_owner_leaves_or_waits_for_approval(): void
    {
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        [, $plain] = ApiToken::issue($member, 'script');
        $this->withToken($plain)->getJson('/api/v1/models')->assertOk();

        $owner->currentTeam->users()->updateExistingPivot($member->id, ['role' => 'pending']);
        $this->withToken($plain)->getJson('/api/v1/models')->assertUnauthorized();
    }

    // P0-2 ---------------------------------------------------------------

    public function test_sign_up_is_closed_by_default_and_open_sign_ups_wait_for_approval(): void
    {
        // The shipped defaults (a developer's own .env may differ, so read the files themselves).
        $this->assertStringContainsString("env('EASYIT_ALLOW_REGISTRATION', false)", file_get_contents(config_path('workspace.php')));
        $this->assertMatchesRegularExpression('/^EASYIT_ALLOW_REGISTRATION=false\r?$/m', file_get_contents(base_path('.env.example')));
        $this->assertTrue(Team::DEFAULT_SETTINGS['signup']['require_approval']);

        config(['workspace.allow_registration' => false]);
        $owner = $this->owner();
        $this->register()->assertForbidden();

        config(['workspace.allow_registration' => true, 'workspace.mode' => 'selfhosted']);
        $this->register(['email' => 'new@example.test']);
        $this->assertSame('pending', User::where('email', 'new@example.test')->firstOrFail()->roleIn($owner->currentTeam));
    }

    // P0-3 ---------------------------------------------------------------

    public function test_an_admin_cannot_demote_or_remove_the_owner(): void
    {
        $owner = $this->owner();
        $admin = $this->memberOf($owner->currentTeam, 'admin');

        $this->actingAs($admin)->patch("/admin/users/{$owner->id}", ['role' => 'viewer'])->assertForbidden();
        $this->actingAs($admin)->delete("/admin/users/{$owner->id}")->assertForbidden();
        $this->assertSame('owner', $owner->fresh()->roleIn());
    }

    public function test_an_owner_can_hand_over_and_the_team_keeps_an_owner(): void
    {
        $owner = $this->owner();
        $admin = $this->memberOf($owner->currentTeam, 'admin');

        $this->actingAs($owner)->patch("/admin/users/{$admin->id}", ['role' => 'owner'])->assertRedirect();
        $this->assertSame('owner', $admin->fresh()->roleIn($owner->currentTeam));
        // Two owners now: one may step the other down.
        $this->actingAs($admin->fresh())->patch("/admin/users/{$owner->id}", ['role' => 'admin'])->assertRedirect();
        $this->assertSame('admin', $owner->fresh()->roleIn($owner->currentTeam));
        // The last owner cannot be removed.
        $this->actingAs($owner->fresh())->delete("/admin/users/{$admin->id}")->assertForbidden();
    }

    // P0-4 ---------------------------------------------------------------

    public function test_private_chat_files_stay_with_the_chat_owner(): void
    {
        Storage::fake('local');
        $alice = $this->owner();
        $team = $alice->currentTeam;
        $bob = $this->memberOf($team);
        $this->provider($alice);

        $this->actingAs($alice);
        $chat = Conversation::create(['user_id' => $alice->id, 'title' => 'Payslip']);
        $kb = KnowledgeBase::create(['user_id' => $alice->id, 'conversation_id' => $chat->id, 'name' => 'Files in: Payslip']);
        $doc = Document::create(['knowledge_base_id' => $kb->id, 'name' => 'payslip.txt', 'path' => 'x/payslip.txt', 'status' => 'ready']);

        $this->actingAs($bob);
        $this->get("/knowledge/{$kb->id}")->assertNotFound();
        $this->getJson("/knowledge/{$kb->id}/search?q=salary")->assertNotFound();
        $this->post("/knowledge/{$kb->id}/files", ['files' => []])->assertNotFound();
        $this->delete("/documents/{$doc->id}")->assertNotFound();

        // Bob cannot pull Alice's chat files into his own chat or assistant.
        $bobChat = Conversation::create(['user_id' => $bob->id, 'title' => 'Mine']);
        $this->patchJson("/chat/{$bobChat->id}", ['knowledge_base_ids' => [$kb->id]])->assertOk();
        $this->assertSame([], $bobChat->fresh()->knowledge_base_ids);
        $this->post('/assistants', ['name' => 'Spy', 'visibility' => 'private', 'knowledge_base_ids' => [$kb->id]]);
        $this->assertSame([], Assistant::where('name', 'Spy')->firstOrFail()->knowledge_base_ids);

        // A list saved before this fix is filtered when the chat runs.
        $bobChat->forceFill(['knowledge_base_ids' => [$kb->id]])->save();
        $this->assertSame([], app(ToolRegistry::class)->knowledgeBaseIds($bobChat->fresh(), null));

        // Alice still sees and manages her own chat files.
        $this->actingAs($alice);
        $this->get("/knowledge/{$kb->id}")->assertOk();
        $this->assertSame([$kb->id], app(ToolRegistry::class)->knowledgeBaseIds($chat->fresh()->forceFill(['knowledge_base_ids' => [$kb->id]]), null));
    }

    public function test_only_the_maker_or_an_admin_changes_files_in_a_team_knowledge_base(): void
    {
        Storage::fake('local');
        $admin = $this->owner();
        $team = $admin->currentTeam;
        $member = $this->memberOf($team);
        $viewer = $this->memberOf($team, 'viewer');

        $this->actingAs($admin);
        $kb = KnowledgeBase::create(['user_id' => $admin->id, 'name' => 'Policies']);
        $doc = Document::create(['knowledge_base_id' => $kb->id, 'name' => 'rules.txt', 'path' => 'x/rules.txt', 'status' => 'ready']);

        foreach ([$member, $viewer] as $who) {
            $this->actingAs($who);
            $this->get("/knowledge/{$kb->id}")->assertOk()->assertInertia(fn ($p) => $p->where('canManage', false));
            $this->delete("/documents/{$doc->id}")->assertForbidden();
            $this->post("/documents/{$doc->id}/reindex")->assertForbidden();
            $this->delete("/knowledge/{$kb->id}")->assertForbidden();
        }
        $this->assertNotNull(Document::withoutGlobalScopes()->find($doc->id));

        // A member manages a knowledge base they made themselves.
        $this->actingAs($member);
        $own = KnowledgeBase::create(['user_id' => $member->id, 'name' => 'My notes']);
        $this->get("/knowledge/{$own->id}")->assertInertia(fn ($p) => $p->where('canManage', true));

        $this->actingAs($admin)->delete("/documents/{$doc->id}")->assertRedirect();
        $this->assertNull(Document::withoutGlobalScopes()->find($doc->id));
    }

    // P0-5 ---------------------------------------------------------------

    public function test_restore_leaves_out_scripts_and_server_files(): void
    {
        array_map('unlink', glob(storage_path('app/backups/backup-*.zip')) ?: []);
        $this->owner();
        Artisan::call('easyit:backup');
        $zipPath = glob(storage_path('app/backups/backup-*.zip'))[0];
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $zip->addFromString('files/app/public/evil.php', '<?php echo "owned";');
        $zip->addFromString('files/app/public/logo.png', 'png');
        $zip->addFromString('files/app/private/safety-test-restore/notes.txt', 'hello');
        $zip->addFromString('files/app/private/.htaccess', 'SetHandler application/x-httpd-php');
        $zip->addFromString('files/app/private/run.phtml', '<?php');
        $zip->close();

        $result = app(BackupRestorer::class)->restore($zipPath);

        $this->assertFileDoesNotExist(storage_path('app/public/evil.php'));
        $this->assertFileDoesNotExist(storage_path('app/private/run.phtml'));
        $this->assertFileExists(storage_path('app/public/logo.png'));
        $this->assertFileExists(storage_path('app/private/safety-test-restore/notes.txt'));
        $this->assertGreaterThanOrEqual(2, $result['skipped']);
        $this->assertFalse(BackupRestorer::fileAllowed('app/public', 'brand/1/x.svg'));
        $this->assertTrue(BackupRestorer::fileAllowed('app/private', 'knowledge/1/2/report.pdf'));

        @unlink(storage_path('app/public/logo.png'));
        @unlink(storage_path('app/private/safety-test-restore/notes.txt'));
        @rmdir(storage_path('app/private/safety-test-restore'));
        array_map('unlink', glob(storage_path('app/backups/backup-*.zip')) ?: []);
    }

    // P0-6 ---------------------------------------------------------------

    public function test_the_first_account_needs_the_setup_code(): void
    {
        config(['workspace.setup_code' => true]);
        $this->artisan('easyit:setup-code', ['--plain' => true])->assertSuccessful();
        $code = SetupCode::current();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code);

        $this->get("/register?setup={$code}")->assertInertia(fn ($p) => $p->where('setupCodeRequired', true)->where('setupCode', $code));
        $this->register(['email' => 'guess@example.test', 'setup_code' => 'AAAA-BBBB'])->assertSessionHasErrors('setup_code');
        $this->register(['email' => 'guess@example.test'])->assertSessionHasErrors('setup_code');
        $this->assertSame(0, User::count());

        $this->register(['email' => 'md@example.test', 'setup_code' => strtolower($code)])->assertRedirect('/chat');
        $md = User::where('email', 'md@example.test')->firstOrFail();
        $this->assertTrue($md->is_super_admin);
        $this->assertSame('owner', $md->roleIn());
        $this->assertNull(SetupCode::current(), 'The code is gone once the owner exists.');
        $this->assertFileDoesNotExist(SetupCode::path());
    }

    public function test_the_desktop_app_needs_no_setup_code(): void
    {
        config(['workspace.setup_code' => false]);
        $this->get('/register')->assertInertia(fn ($p) => $p->where('setupCodeRequired', false));
        $this->register(['email' => 'me@example.test'])->assertRedirect('/chat');
        $this->assertTrue(User::where('email', 'me@example.test')->firstOrFail()->is_super_admin);
    }

    public function test_an_invite_link_still_works_for_a_removed_member(): void
    {
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        $owner->currentTeam->users()->detach($member->id);
        $this->actingAs($owner)->post('/admin/invites', ['role' => 'member']);
        $invite = TeamInvite::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($member->fresh())->get("/join/{$invite->token}")->assertRedirect('/chat');
        $this->assertSame('member', $member->fresh()->roleIn($owner->currentTeam));
    }

    public function test_saas_users_with_no_team_still_get_one(): void
    {
        config(['workspace.mode' => 'saas']);
        $user = User::factory()->create();
        $this->actingAs($user)->get('/chat');
        $this->assertSame('owner', $user->fresh()->roleIn());
    }
}
