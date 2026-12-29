<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Provider;
use App\Models\UsageRecord;
use EasyAI\LaravelAI\Facades\AI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimitsAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_over_their_monthly_limit_is_stopped(): void
    {
        AI::fake(['should not be sent']);
        $user = $this->owner(['monthly_limit_usd' => 1]);
        $this->provider($user);
        UsageRecord::withoutGlobalScopes()->create(['team_id' => $user->current_team_id, 'user_id' => $user->id, 'provider' => 'openai', 'model' => 'x', 'cost_usd' => 1.5]);
        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'Hi'])->streamedContent());
        $this->assertSame('error', collect($events)->last()['type']);
        $this->assertStringContainsString('monthly AI spend limit', collect($events)->last()['message']);
    }

    public function test_the_team_fallback_model_takes_over_at_the_limit(): void
    {
        $fake = AI::fake(['cheap answer']);
        $user = $this->owner();
        $this->provider($user, ['driver' => 'openai', 'name' => 'OpenAI', 'default_model' => 'gpt-6-luna']);
        $local = $this->provider($user, ['name' => 'Local', 'default_model' => 'llama3.2']);
        $user->currentTeam->update(['settings' => ['limits' => ['team_monthly_usd' => 5, 'fallback_provider_id' => $local->id, 'fallback_model' => 'llama3.2']]]);
        UsageRecord::withoutGlobalScopes()->create(['team_id' => $user->current_team_id, 'user_id' => $user->id, 'provider' => 'openai', 'model' => 'x', 'cost_usd' => 6]);

        $this->actingAs($user);
        $id = $this->postJson('/chat', [])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'Hi'])->streamedContent());
        $this->assertSame('notice', $events[1]['type']);
        $this->assertSame('llama3.2', $fake->recorded()[0]['model']);
        $this->assertSame('ollama', $fake->recorded()[0]['provider']);
    }

    public function test_teams_never_see_each_others_data(): void
    {
        $a = $this->owner();
        $b = $this->owner();
        $pa = $this->provider($a, ['api_key' => 'sk-team-a-secret']);
        $this->actingAs($a);
        $conv = Conversation::create(['user_id' => $a->id, 'title' => 'A only']);

        $pb = $this->provider($b, ['name' => 'B only']);
        $this->actingAs($b);
        $this->get("/chat/{$conv->id}")->assertNotFound();
        $this->patchJson("/chat/{$conv->id}", ['title' => 'hacked'])->assertNotFound();
        $this->post("/chat/{$conv->id}/send", ['content' => 'x'])->assertNotFound();
        $this->assertSame([$pb->id], Provider::pluck('id')->all());
        $this->put("/admin/providers/{$pa->id}", ['name' => 'x', 'driver' => 'ollama'])->assertNotFound();
        $this->postJson('/chat', ['provider_id' => $pa->id])->assertNotFound();
        $this->get('/chat')->assertInertia(fn ($p) => $p->where('conversations', []));
    }

    public function test_api_keys_are_encrypted_and_never_reach_the_browser(): void
    {
        $user = $this->owner();
        $p = $this->provider($user, ['driver' => 'openai', 'api_key' => 'sk-live-very-secret-1234']);
        $raw = \DB::table('providers')->where('id', $p->id)->value('api_key');
        $this->assertStringNotContainsString('sk-live', $raw);
        $this->actingAs($user)->get('/admin/providers')->assertDontSee('sk-live-very-secret')
            ->assertInertia(fn ($page) => $page->where('providers.0.key', '••••1234'));
        $this->get('/chat')->assertDontSee('sk-live-very-secret');
    }

    public function test_model_access_by_role_limits_the_picker(): void
    {
        $owner = $this->owner();
        $p = $this->provider($owner, ['default_model' => 'llama3.2', 'models' => ['qwen3', 'big-model']]);
        $owner->currentTeam->update(['settings' => ['models_by_role' => ['member' => ["{$p->id}:llama3.2"]]]]);
        $member = $this->memberOf($owner->currentTeam);
        $this->actingAs($member)->get('/chat')->assertInertia(fn ($page) => $page->where('providers.0.models', ['llama3.2']));
        $this->actingAs($owner)->get('/chat')->assertInertia(fn ($page) => $page->where('providers.0.models', ['llama3.2', 'qwen3', 'big-model']));
    }
}
