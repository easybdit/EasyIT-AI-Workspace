<?php

namespace Tests\Feature;

use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\UsageRecord;
use EasyAI\LaravelAI\Facades\AI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reply_streams_and_is_saved_with_usage(): void
    {
        AI::fake(['Assalamu alaikum! How can I help?']);
        $user = $this->owner();
        $provider = $this->provider($user);

        $this->actingAs($user);
        $id = $this->postJson('/chat', ['provider_id' => $provider->id, 'model' => 'qwen3'])->json('id');
        $res = $this->post("/chat/{$id}/send", ['content' => 'Hello there']);
        $res->assertOk();
        $events = $this->sse($res->streamedContent());

        $this->assertSame('start', $events[0]['type']);
        $this->assertSame('Assalamu alaikum! How can I help?', collect($events)->where('type', 'token')->pluck('text')->implode(''));
        $this->assertSame('done', collect($events)->last()['type']);

        $conversation = Conversation::find($id);
        $this->assertSame('Hello there', $conversation->title);
        $this->assertSame(['user', 'assistant'], $conversation->messages()->pluck('role')->all());
        $this->assertSame('Assalamu alaikum! How can I help?', $conversation->messages()->where('role', 'assistant')->value('content'));
        $this->assertSame(1, UsageRecord::count());
    }

    public function test_the_conversation_history_and_assistant_instructions_reach_the_model(): void
    {
        $fake = AI::fake(['first', 'second']);
        $user = $this->owner();
        $provider = $this->provider($user);
        $this->actingAs($user);
        $assistant = Assistant::create(['name' => 'Teacher', 'instructions' => 'You are a patient teacher.', 'provider_id' => $provider->id, 'visibility' => 'team']);
        $id = $this->postJson('/chat', ['assistant_id' => $assistant->id])->json('id');
        $this->post("/chat/{$id}/send", ['content' => 'One'])->streamedContent();
        $this->post("/chat/{$id}/send", ['content' => 'Two'])->streamedContent();

        $last = $fake->recorded()[1];
        $this->assertStringContainsString('You are a patient teacher.', $last['system']);
        $this->assertSame(['One', 'first', 'Two'], array_column(array_filter($last['messages'], fn ($m) => $m['role'] !== 'system'), 'content'));
    }

    public function test_regenerate_replaces_the_last_reply(): void
    {
        AI::fake(['old answer', 'new answer']);
        $user = $this->owner();
        $this->provider($user);
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $this->post("/chat/{$id}/send", ['content' => 'Q'])->streamedContent();
        $this->post("/chat/{$id}/send", ['regenerate' => true])->streamedContent();
        $this->assertSame(['Q', 'new answer'], Message::where('conversation_id', $id)->orderBy('id')->pluck('content')->all());
    }

    public function test_a_viewer_cannot_chat(): void
    {
        $owner = $this->owner();
        $this->provider($owner);
        $viewer = $this->memberOf($owner->currentTeam, 'viewer');
        $this->actingAs($viewer)->postJson('/chat', [])->assertForbidden();
    }

    public function test_without_a_provider_the_user_gets_a_clear_message(): void
    {
        $user = $this->owner();
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'Hi'])->streamedContent());
        $this->assertSame('error', collect($events)->last()['type']);
        $this->assertStringContainsString('No AI provider', collect($events)->last()['message']);
    }

    public function test_share_link_shows_the_chat_without_sign_in_and_can_be_turned_off(): void
    {
        AI::fake(['Shared answer']);
        $user = $this->owner();
        $this->provider($user);
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $this->post("/chat/{$id}/send", ['content' => 'Q'])->streamedContent();
        $url = $this->postJson("/chat/{$id}/share")->json('share_url');
        auth()->logout();
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertInertia(fn ($p) => $p->component('Share/Show')->where('messages.1.content', 'Shared answer'));
        $this->actingAs($user)->postJson("/chat/{$id}/share")->assertJson(['share_url' => null]);
        auth()->logout();
        $this->get(parse_url($url, PHP_URL_PATH))->assertNotFound();
    }

    public function test_privacy_setting_keeps_reply_text_out_of_the_database(): void
    {
        AI::fake(['secret answer']);
        $user = $this->owner();
        $user->currentTeam->update(['settings' => ['privacy' => ['store_message_text' => false]]]);
        $this->provider($user);
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'Q'])->streamedContent());
        $this->assertSame('secret answer', collect($events)->where('type', 'token')->pluck('text')->implode(''));
        $this->assertStringNotContainsString('secret', Message::where('role', 'assistant')->value('content'));
    }
}
