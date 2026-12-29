<?php

namespace Tests;

use App\Models\Provider;
use App\Models\Team;
use App\Models\User;
use App\Support\Teams;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** A user who owns a fresh team, signed in. */
    protected function owner(array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $team = Teams::createFor($user);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    protected function memberOf(Team $team, string $role = 'member'): User
    {
        $user = User::factory()->create(['current_team_id' => $team->id]);
        $team->users()->attach($user->id, ['role' => $role]);

        return $user->fresh();
    }

    protected function provider(User $user, array $attrs = []): Provider
    {
        return Provider::withoutGlobalScopes()->create(array_merge([
            'team_id' => $user->current_team_id,
            'name' => 'Test Ollama',
            'driver' => 'ollama',
            'url' => 'http://ollama.test',
            'default_model' => 'llama3.2',
            'models' => ['qwen3'],
            'embedding_model' => 'nomic-embed-text',
            'enabled' => true,
        ], $attrs));
    }

    /** Parses a server-sent-events body into a list of decoded events. */
    protected function sse(string $body): array
    {
        $events = [];
        foreach (explode("\n\n", $body) as $block) {
            if (str_starts_with($block, 'data: ') && ($json = json_decode(substr($block, 6), true)) !== null) {
                $events[] = $json;
            }
        }

        return $events;
    }
}
