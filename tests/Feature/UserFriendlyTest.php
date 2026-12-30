<?php

namespace Tests\Feature;

use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Team;
use App\Models\TeamInvite;
use App\Models\User;
use App\Support\ErrorExplainer;
use App\Support\ModelLabels;
use EasyAI\LaravelAI\Facades\AI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class UserFriendlyTest extends TestCase
{
    use RefreshDatabase;

    protected function conversation(User $user, $provider): Conversation
    {
        return Conversation::create(['user_id' => $user->id, 'provider_id' => $provider->id, 'model' => 'llama3.2', 'title' => 'Fees']);
    }

    public function test_a_file_dropped_into_a_chat_is_indexed_and_used_for_answers(): void
    {
        Storage::fake('local');
        Http::fake(['ollama.test/api/embed' => fn ($r) => Http::response(['embeddings' => array_map(fn ($t) => [str_contains(mb_strtolower($t), 'fee') ? 1.0 : 0.01, 0.5], (array) $r['input'])])]);
        $user = $this->owner();
        $p = $this->provider($user);
        $this->actingAs($user);
        $c = $this->conversation($user, $p);

        $this->postJson("/chat/{$c->id}/files", ['files' => [UploadedFile::fake()->createWithContent('fees.txt', 'The tuition fee is 5000 taka per month.')]])
            ->assertOk()->assertJsonPath('files.0.name', 'fees.txt')->assertJsonPath('files.0.status', 'ready');

        $kb = KnowledgeBase::where('conversation_id', $c->id)->firstOrFail();
        $this->assertContains($kb->id, $c->fresh()->knowledge_base_ids);
        // Chat files stay out of the Knowledge page.
        $this->get('/knowledge')->assertInertia(fn ($page) => $page->has('knowledgeBases', 0));

        AI::fake(['The fee is 5000 taka [1].'])->embedding([1.0, 0.01]);
        $events = $this->sse($this->post("/chat/{$c->id}/send", ['content' => 'What is the fee?'])->streamedContent());
        $this->assertSame('fees.txt', collect($events)->firstWhere('type', 'citations')['citations'][0]['document']);

        $this->postJson("/chat/{$c->id}/files", ['files' => [UploadedFile::fake()->create('virus.exe', 5)]])->assertStatus(422);
        $doc = $kb->documents()->first();
        $this->deleteJson("/chat/{$c->id}/files/{$doc->id}")->assertOk()->assertJsonCount(0, 'files');

        $other = $this->memberOf($user->currentTeam);
        $this->actingAs($other)->getJson("/chat/{$c->id}/files")->assertNotFound();
    }

    public function test_models_get_friendly_names_and_admins_can_rename_them(): void
    {
        $user = $this->owner();
        $p = $this->provider($user, ['default_model' => 'qwen3:8b', 'models' => ['gemma3:1b']]);
        $auto = ModelLabels::for($p, 'qwen3:8b');
        $this->assertSame('Qwen3 8B', $auto['label']);
        $this->assertEqualsCanonicalizing(['bangla', 'thinking', 'smart'], $auto['badges']);
        $this->assertContains('fast', ModelLabels::for($p, 'gemma3:1b')['badges']);

        $this->actingAs($user)->post('/admin/settings', [
            'team_name' => 'EasyIT',
            'model_labels' => [['key' => "{$p->id}:qwen3:8b", 'label' => 'Smart Bangla helper', 'badges' => 'smart,bangla,nonsense']],
        ])->assertSessionHasNoErrors();

        $this->get('/chat')->assertInertia(fn ($page) => $page
            ->where('providers.0.meta.qwen3:8b.label', 'Smart Bangla helper')
            ->where('providers.0.meta.qwen3:8b.badges', ['smart', 'bangla']));
    }

    public function test_invite_link_lets_people_join_with_the_chosen_role(): void
    {
        config(['workspace.allow_registration' => false]);
        $owner = $this->owner();
        $this->actingAs($owner)->post('/admin/invites', ['role' => 'viewer', 'days' => 7, 'max_uses' => 1])->assertSessionHas('success');
        $invite = TeamInvite::firstOrFail();
        auth()->logout();

        $this->get("/join/{$invite->token}")->assertRedirect("/register?invite={$invite->token}");
        $this->get("/register?invite={$invite->token}")->assertInertia(fn ($p) => $p->where('invite.team', $owner->currentTeam->name)->where('invite.usable', true));
        $this->post('/register', ['name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123', 'invite' => $invite->token])->assertRedirect();
        $rina = User::where('email', 'rina@example.com')->firstOrFail();
        $this->assertSame('viewer', $rina->roleIn($owner->currentTeam));
        auth()->logout();

        // Used up: the next person is turned away.
        $this->post('/register', ['name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123', 'invite' => $invite->token])
            ->assertSessionHasErrors('email');
        $this->assertNull(User::where('email', 'karim@example.com')->first());
        // Without an invite, sign-up stays closed.
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123'])->assertForbidden();
    }

    public function test_sign_ups_can_wait_for_admin_approval(): void
    {
        config(['workspace.allow_registration' => true, 'workspace.mode' => 'selfhosted']);
        $owner = $this->owner();
        $team = $owner->currentTeam;
        $team->update(['settings' => ['signup' => ['require_approval' => true]]]);

        $this->post('/register', ['name' => 'Sumi', 'email' => 'sumi@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123']);
        $sumi = User::where('email', 'sumi@example.com')->firstOrFail();
        $this->assertSame('pending', $sumi->roleIn($team));
        $this->actingAs($sumi)->get('/chat')->assertRedirect('/pending');
        $this->get('/pending')->assertInertia(fn ($p) => $p->component('Auth/Pending'));
        $this->postJson('/chat', [])->assertForbidden();

        $this->actingAs($owner)->post("/admin/users/{$sumi->id}/approve")->assertSessionHas('success');
        $this->assertSame('member', $sumi->fresh()->roleIn($team));
        $this->actingAs($sumi->fresh())->get('/pending')->assertRedirect('/chat');
    }

    public function test_errors_are_explained_in_plain_words_with_a_fix_for_admins(): void
    {
        $user = $this->owner();
        $p = $this->provider($user);
        $this->actingAs($user);

        $down = ErrorExplainer::explain(new RuntimeException('cURL error 7: Failed to connect to 127.0.0.1 port 11434: Connection refused'), $p, 'llama3.2', true);
        $this->assertStringContainsString('Ollama is not running', $down['message']);
        $this->assertSame(route('admin.ollama.show', $p), $down['action']['url']);

        $missing = ErrorExplainer::explain(new RuntimeException('model "qwen3:30b" not found, try pulling it first'), $p, 'qwen3:30b', false);
        $this->assertStringContainsString('not installed', $missing['message']);
        $this->assertNull($missing['action']);

        $cloud = $this->provider($user, ['driver' => 'openai', 'name' => 'OpenAI', 'url' => null]);
        $this->assertStringContainsString('API key', ErrorExplainer::explain(new RuntimeException('HTTP 401 Unauthorized'), $cloud, 'gpt-4o', true)['message']);

        $c = $this->conversation($user, $p);
        AI::fake([new RuntimeException('cURL error 7: Connection refused')]);
        $events = $this->sse($this->post("/chat/{$c->id}/send", ['content' => 'Hi'])->streamedContent());
        $error = collect($events)->firstWhere('type', 'error');
        $this->assertStringContainsString('Ollama is not running', $error['message']);
        $this->assertSame('Open Ollama settings', $error['action']['label']);
    }

    public function test_getting_started_list_shows_for_admins_until_hidden(): void
    {
        $user = $this->owner();
        $this->provider($user);
        $this->actingAs($user)->get('/chat')->assertInertia(fn ($p) => $p->where('onboarding.steps.0.done', true)->where('onboarding.steps.1.done', false));
        $this->post('/onboarding/dismiss')->assertRedirect();
        $this->get('/chat')->assertInertia(fn ($p) => $p->where('onboarding', null));
    }

    public function test_assistant_gallery_adds_a_ready_made_assistant(): void
    {
        $user = $this->owner();
        $this->provider($user);
        $this->actingAs($user)->get('/assistants')->assertInertia(fn ($p) => $p->where('templates.0.key', 'teacher'));
        $this->post('/assistants/templates/accountant')->assertRedirect();
        $a = Assistant::firstOrFail();
        $this->assertSame('Accounts helper', $a->name);
        $this->assertSame(['calculator'], $a->tools);
        $this->assertNotEmpty($a->starters);
        $this->post('/assistants/templates/nope')->assertNotFound();
    }

    public function test_editing_a_question_replaces_it_and_everything_after(): void
    {
        $user = $this->owner();
        $p = $this->provider($user);
        $this->actingAs($user);
        $c = $this->conversation($user, $p);
        AI::fake(['First answer', 'Second answer']);
        $this->post("/chat/{$c->id}/send", ['content' => 'What is 2+2?'])->streamedContent();
        $q = $c->messages()->where('role', 'user')->first();
        $this->post("/chat/{$c->id}/send", ['content' => 'What is 3+3?', 'edit_message_id' => $q->id])->streamedContent();
        $this->assertSame(['What is 3+3?', 'Second answer'], $c->messages()->pluck('content')->all());
    }

    public function test_search_finds_chats_by_title_and_text_for_the_owner_only(): void
    {
        $user = $this->owner();
        $p = $this->provider($user);
        $this->actingAs($user);
        $c = $this->conversation($user, $p);
        $c->messages()->create(['role' => 'user', 'content' => 'bus route to Agrabad']);
        $this->getJson('/search?q=agrabad')->assertOk()->assertJsonPath('chats.0.title', 'Fees');
        $other = $this->memberOf($user->currentTeam);
        $this->actingAs($other)->getJson('/search?q=agrabad')->assertJsonCount(0, 'chats');
    }

    public function test_usage_meter_and_answer_downloads(): void
    {
        $user = $this->owner();
        $user->forceFill(['monthly_limit_usd' => 10])->save();
        $p = $this->provider($user);
        $this->actingAs($user);
        $this->get('/chat')->assertInertia(fn ($page) => $page->where('usage.limit', 10)->where('usage.percent', 0));

        $c = $this->conversation($user, $p);
        $m = $c->messages()->create(['role' => 'assistant', 'content' => "**Fee:** 5000\n\n<script>alert(1)</script>"]);
        $doc = $this->get("/messages/{$m->id}/download/doc")->assertOk()->assertHeader('Content-Type', 'application/msword; charset=utf-8');
        $this->assertStringContainsString('<strong>Fee:</strong>', $doc->getContent());
        $this->assertStringNotContainsString('<script>alert', $doc->getContent());
        $this->get("/messages/{$m->id}/download/print")->assertOk()->assertSee('window.print', false);
        $this->get("/messages/{$m->id}/download/exe")->assertNotFound();
        $this->actingAs($this->memberOf($user->currentTeam))->get("/messages/{$m->id}/download/doc")->assertNotFound();
    }

    public function test_owner_can_back_up_and_restore_from_the_admin_page(): void
    {
        array_map('unlink', glob(storage_path('app/backups/backup-*.zip')) ?: []);
        $user = $this->owner();
        $p = $this->provider($user);
        $this->actingAs($user);
        $this->conversation($user, $p);
        $this->post('/admin/backups')->assertSessionHas('success');
        $this->get('/admin/health')->assertInertia(fn ($page) => $page->has('backups', 1));
        $name = $this->get('/admin/health')->viewData('page')['props']['backups'][0]['name'];
        $this->get("/admin/backups/{$name}")->assertOk();

        Conversation::query()->delete();
        $copy = tempnam(sys_get_temp_dir(), 'easyit');
        copy(storage_path("app/backups/{$name}"), $copy);
        $zip = new UploadedFile($copy, $name, 'application/zip', null, true);
        $this->post('/admin/backups/restore', ['file' => $zip, 'confirm' => 'nope'])->assertSessionHasErrors('confirm');
        $this->post('/admin/backups/restore', ['file' => $zip, 'confirm' => 'RESTORE'])->assertRedirect('/login');
        $this->assertSame(1, Conversation::withoutGlobalScopes()->count());

        $member = $this->memberOf(Team::first(), 'admin');
        $this->actingAs($member)->post('/admin/backups')->assertForbidden();
        array_map('unlink', glob(storage_path('app/backups/backup-*.zip')));
    }
}
