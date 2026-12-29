<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\UsageRecord;
use EasyAI\LaravelAI\Facades\AI;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_openai_compatible_models_and_chat(): void
    {
        AI::fake(['Hi from the API']);
        $user = $this->owner();
        $p = $this->provider($user);
        [, $key] = ApiToken::issue($user, 'VS Code');

        $this->getJson('/api/v1/models', ['Authorization' => "Bearer {$key}"])
            ->assertOk()->assertJsonPath('data.0.id', "{$p->id}:llama3.2");

        $this->postJson('/api/v1/chat/completions', [
            'model' => "{$p->id}:llama3.2",
            'messages' => [['role' => 'system', 'content' => 'Be brief.'], ['role' => 'user', 'content' => 'Hello']],
        ], ['Authorization' => "Bearer {$key}"])
            ->assertOk()
            ->assertJsonPath('object', 'chat.completion')
            ->assertJsonPath('choices.0.message.content', 'Hi from the API');

        $this->assertSame('api', UsageRecord::first()->source);
        $this->assertNotNull(ApiToken::first()->last_used_at);
    }

    public function test_streaming_follows_the_openai_format(): void
    {
        AI::fake(['streamed']);
        $user = $this->owner();
        $p = $this->provider($user);
        [, $key] = ApiToken::issue($user, 'x');
        $body = $this->post('/api/v1/chat/completions', ['model' => "{$p->id}:llama3.2", 'stream' => true, 'messages' => [['role' => 'user', 'content' => 'Hi']]], ['Authorization' => "Bearer {$key}"])->streamedContent();
        $this->assertStringContainsString('"delta":{"content":"streamed"}', $body);
        $this->assertStringEndsWith("data: [DONE]\n\n", $body);
    }

    public function test_bad_keys_and_other_teams_models_are_refused(): void
    {
        $this->getJson('/api/v1/models', ['Authorization' => 'Bearer nope'])->assertUnauthorized();
        $a = $this->owner();
        $b = $this->owner();
        $pa = $this->provider($a);
        [, $keyB] = ApiToken::issue($b, 'x');
        $this->postJson('/api/v1/chat/completions', ['model' => "{$pa->id}:llama3.2", 'messages' => [['role' => 'user', 'content' => 'x']]], ['Authorization' => "Bearer {$keyB}"])
            ->assertNotFound()->assertJsonPath('error.type', 'model_not_found');
    }

    public function test_tokens_are_stored_hashed(): void
    {
        $user = $this->owner();
        [$token, $plain] = ApiToken::issue($user, 'x');
        $this->assertNotSame($plain, $token->token_hash);
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
    }
}
