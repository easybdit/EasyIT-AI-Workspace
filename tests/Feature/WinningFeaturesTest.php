<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\Message;
use App\Models\Prompt;
use App\Models\Provider;
use App\Models\UsageRecord;
use EasyAI\LaravelAI\Exceptions\ProviderException;
use EasyAI\LaravelAI\Facades\AI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WinningFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_setup_wizard_finds_ollama_and_creates_the_provider(): void
    {
        Http::fake([
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'llama3.2:3b'], ['name' => 'qwen3:8b']]]),
            '*' => Http::response('', 500),
        ]);
        $owner = $this->owner();
        $this->actingAs($owner)->get('/chat')->assertRedirect('/admin/setup');
        $this->get('/admin/setup')->assertInertia(fn ($p) => $p->component('Admin/Setup')->where('ollama.url', 'http://127.0.0.1:11434'));
        $this->post('/admin/setup/ollama', ['url' => 'http://127.0.0.1:11434', 'model' => 'llama3.2:3b', 'installed' => ['llama3.2:3b', 'qwen3:8b'], 'pull' => []])
            ->assertRedirect('/chat');
        $p = Provider::first();
        $this->assertSame('llama3.2:3b', $p->default_model);
        $this->assertSame(['qwen3:8b'], $p->models);
        $this->get('/chat')->assertOk();
    }

    public function test_setup_wizard_tests_a_cloud_key_before_saving(): void
    {
        $owner = $this->owner();
        AI::fake([new ProviderException('401 invalid api key', 'openai')]);
        $this->actingAs($owner)->post('/admin/setup/cloud', ['driver' => 'openai', 'api_key' => 'sk-bad'])->assertSessionHas('error');
        $this->assertSame(0, Provider::count());
        AI::fake(['OK']);
        $this->post('/admin/setup/cloud', ['driver' => 'openai', 'api_key' => 'sk-good'])->assertRedirect('/chat');
        $this->assertSame(config('ai.providers.openai.model'), Provider::first()->default_model);
    }

    public function test_ollama_manager_lists_downloads_and_removes_models(): void
    {
        Http::fake([
            'ollama.test/api/tags' => Http::response(['models' => [['name' => 'llama3.2', 'size' => 2147483648, 'details' => ['family' => 'llama', 'parameter_size' => '3B']]]]),
            'ollama.test/api/pull' => Http::response(['status' => 'success']),
            'ollama.test/api/delete' => Http::response(''),
        ]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['models' => ['qwen3']]);
        $this->actingAs($owner)->get("/admin/ollama/{$p->id}")->assertInertia(fn ($page) => $page->where('models.0.size_gb', 2));
        $this->post("/admin/ollama/{$p->id}/pull", ['model' => 'gemma3:4b'])->assertSessionHas('success');
        $this->assertContains('gemma3:4b', $p->fresh()->models);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/pull') && $r['model'] === 'gemma3:4b');
        $this->post("/admin/ollama/{$p->id}/pull", ['model' => 'bad; rm -rf /'])->assertSessionHasErrors('model');
        $this->delete("/admin/ollama/{$p->id}/model", ['model' => 'qwen3'])->assertSessionHas('success');
        $this->assertNotContains('qwen3', $p->fresh()->models);
    }

    public function test_import_from_chatgpt_export(): void
    {
        $user = $this->owner();
        $export = [[
            'title' => 'Trip plan',
            'create_time' => 1700000000,
            'current_node' => 'c',
            'mapping' => [
                'root' => ['id' => 'root', 'message' => null, 'parent' => null, 'children' => ['a']],
                'a' => ['id' => 'a', 'parent' => 'root', 'message' => ['author' => ['role' => 'user'], 'content' => ['parts' => ['Plan a trip to Cox\'s Bazar']]]],
                'b' => ['id' => 'b', 'parent' => 'a', 'message' => ['author' => ['role' => 'assistant'], 'content' => ['parts' => ['An old answer on another branch']]]],
                'c' => ['id' => 'c', 'parent' => 'a', 'message' => ['author' => ['role' => 'assistant'], 'content' => ['parts' => ['Day 1: the beach']], 'metadata' => ['model_slug' => 'gpt-4o']]],
            ],
        ]];
        $file = UploadedFile::fake()->createWithContent('conversations.json', json_encode($export));
        $this->actingAs($user)->post('/import', ['file' => $file])->assertSessionHas('success', '1 chats imported into the Imported folder.');
        $c = Conversation::first();
        $this->assertSame('Trip plan', $c->title);
        $this->assertSame(['Plan a trip to Cox\'s Bazar', 'Day 1: the beach'], $c->messages()->pluck('content')->all());
        $this->assertSame('2023-11-14', $c->created_at->toDateString());
    }

    public function test_import_from_open_webui_export(): void
    {
        $user = $this->owner();
        $export = [['title' => 'Physics help', 'created_at' => 1735400000, 'chat' => ['messages' => [
            ['role' => 'user', 'content' => 'What is gravity?'],
            ['role' => 'assistant', 'content' => 'A force.', 'model' => 'llama3'],
        ]]]];
        $this->actingAs($user)->post('/import', ['file' => UploadedFile::fake()->createWithContent('chat-export.json', json_encode($export))]);
        $this->assertSame(['What is gravity?', 'A force.'], Message::pluck('content')->all());
        $this->assertSame('Imported', Conversation::first()->folder);
    }

    public function test_compare_streams_each_model_and_counts_usage(): void
    {
        AI::fake(['Answer A']);
        $user = $this->owner();
        $p = $this->provider($user);
        $events = $this->sse($this->actingAs($user)->post('/compare/stream', ['model' => "{$p->id}:qwen3", 'prompt' => 'Hi'])->streamedContent());
        $this->assertSame('Answer A', $events[0]['text']);
        $this->assertSame('done', $events[1]['type']);
        $this->assertSame('compare', UsageRecord::first()->source);
    }

    public function test_prompts_are_shared_with_the_team_and_private_ones_stay_private(): void
    {
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        $this->actingAs($owner)->post('/prompts', ['command' => 'letter', 'title' => 'Letter', 'content' => 'Write to {{name}}', 'visibility' => 'team'])->assertSessionHas('success');
        $this->post('/prompts', ['command' => 'mine', 'title' => 'Mine', 'content' => 'x', 'visibility' => 'private']);
        $this->post('/prompts', ['command' => 'bad cmd!', 'title' => 'x', 'content' => 'x', 'visibility' => 'team'])->assertSessionHasErrors('command');
        $this->actingAs($member)->get('/prompts')->assertInertia(fn ($p) => $p->has('prompts', 1)->where('prompts.0.command', 'letter'));
        $this->delete('/prompts/'.Prompt::where('command', 'letter')->value('id'))->assertForbidden();
    }

    public function test_groups_limit_models_and_assistants_on_the_server_too(): void
    {
        AI::fake(['ok']);
        $owner = $this->owner();
        $p = $this->provider($owner, ['default_model' => 'small', 'models' => ['big']]);
        $teacher = $this->memberOf($owner->currentTeam);
        $other = $this->memberOf($owner->currentTeam);
        $this->actingAs($owner);
        $group = Group::create(['name' => 'Teachers', 'models' => ["{$p->id}:small"]]);
        $group->users()->attach($teacher->id);
        $staffOnly = Assistant::create(['name' => 'Exam helper', 'visibility' => 'team', 'group_ids' => [$group->id]]);
        Assistant::create(['name' => 'Everyone', 'visibility' => 'team']);

        $this->actingAs($teacher)->get('/chat')->assertInertia(fn ($pg) => $pg->where('providers.0.models', ['small'])->has('assistants', 2));
        $this->actingAs($other)->get('/chat')->assertInertia(fn ($pg) => $pg->where('providers.0.models', ['small', 'big'])->has('assistants', 1));
        $this->postJson('/chat', ['assistant_id' => $staffOnly->id])->assertNotFound();

        // Picking a blocked model directly is refused by the server, not only hidden in the UI.
        $this->actingAs($teacher);
        $id = $this->postJson('/chat', ['provider_id' => $p->id, 'model' => 'big'])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'x'])->streamedContent());
        $this->assertStringContainsString("don't have access", collect($events)->last()['message']);
    }

    public function test_website_widget_streams_answers_and_only_listed_sites_can_embed_it(): void
    {
        AI::fake(['Admissions open in January.']);
        $owner = $this->owner();
        $p = $this->provider($owner);
        $this->actingAs($owner);
        $a = Assistant::create(['name' => 'Admissions', 'provider_id' => $p->id, 'instructions' => 'Answer about admissions.', 'visibility' => 'team']);
        $this->post("/admin/assistants/{$a->id}/widget", ['enabled' => true, 'origins' => ['https://school.example'], 'greeting' => 'Hello!'])->assertSessionHas('success');
        $token = $a->fresh()->widget_token;
        $this->assertSame(32, strlen($token));
        auth()->logout();

        $this->get("/widget/{$token}.js")->assertOk()->assertHeader('Content-Type', 'application/javascript');
        $this->get("/widget/{$token}")->assertOk()->assertHeader('Content-Security-Policy', 'frame-ancestors https://school.example')->assertSee('Hello!');
        $events = $this->sse($this->post("/widget/{$token}/chat", ['messages' => [['role' => 'user', 'content' => 'When do admissions open?']]])->streamedContent());
        $this->assertSame('Admissions open in January.', $events[0]['text']);
        $this->assertSame('widget', UsageRecord::first()->source);
        $this->get('/widget/'.str_repeat('x', 32))->assertNotFound();

        $this->actingAs($owner)->post("/admin/assistants/{$a->id}/widget", ['enabled' => false]);
        auth()->logout();
        $this->get("/widget/{$token}")->assertNotFound();
    }

    public function test_feedback_and_pictures_in_chat(): void
    {
        Storage::fake('local');
        $fake = AI::fake(['A red bus.']);
        $user = $this->owner();
        $this->provider($user, ['driver' => 'openai', 'default_model' => 'gpt-6-luna']);
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $this->post("/chat/{$id}/send", ['content' => 'What is this?', 'images' => [UploadedFile::fake()->image('bus.png', 20, 20)]])->streamedContent();

        $sent = $fake->recorded()[0]['messages'];
        $last = end($sent);
        $this->assertSame('image', $last['content'][1]['type']);
        $this->assertSame('image/png', $last['content'][1]['mime']);
        $userMsg = Message::where('role', 'user')->first();
        $this->get("/messages/{$userMsg->id}/images/0")->assertOk();

        $reply = Message::where('role', 'assistant')->first();
        $this->postJson("/messages/{$reply->id}/feedback", ['feedback' => -1, 'note' => 'wrong colour'])->assertOk();
        $this->assertSame(-1, $reply->fresh()->feedback);
        $other = $this->owner();
        $this->actingAs($other)->postJson("/messages/{$reply->id}/feedback", ['feedback' => 1])->assertNotFound();
    }

    public function test_health_page_backup_command_and_install_manifest(): void
    {
        Http::fake(['*' => Http::response(['models' => []])]);
        $owner = $this->owner();
        $this->provider($owner);
        $this->actingAs($owner)->get('/admin/health')->assertInertia(fn ($p) => $p->where('checks.0.name', 'Database')->where('checks.0.ok', true));

        $dir = sys_get_temp_dir().'/easyit-backup-'.uniqid();
        $this->artisan('easyit:backup', ['--path' => $dir])->assertSuccessful();
        $zips = glob("{$dir}/backup-*.zip");
        $this->assertCount(1, $zips);
        $zip = new \ZipArchive;
        $zip->open($zips[0]);
        $this->assertNotFalse($zip->locateName('database/users.json'));
        $zip->close();

        $owner->currentTeam->update(['settings' => ['brand' => ['name' => 'PIS AI', 'primary_color' => '#112233']]]);
        $this->get('/manifest.webmanifest')->assertJsonPath('name', 'PIS AI')->assertJsonPath('theme_color', '#112233');
        $this->get('/icon.svg')->assertOk()->assertSee('#112233', false);
    }

    public function test_api_respects_group_model_limits(): void
    {
        $owner = $this->owner();
        $p = $this->provider($owner, ['default_model' => 'small', 'models' => ['big']]);
        $member = $this->memberOf($owner->currentTeam);
        $this->actingAs($owner);
        Group::create(['name' => 'G', 'models' => ["{$p->id}:small"]])->users()->attach($member->id);
        [, $key] = ApiToken::issue($member, 'k');
        auth()->logout();
        $this->getJson('/api/v1/models', ['Authorization' => "Bearer {$key}"])->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/chat/completions', ['model' => "{$p->id}:big", 'messages' => [['role' => 'user', 'content' => 'x']]], ['Authorization' => "Bearer {$key}"])->assertForbidden();
    }
}
