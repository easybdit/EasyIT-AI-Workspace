<?php

namespace Tests\Feature;

use App\Services\OllamaService;
use App\Support\OllamaErrors;
use App\Support\OllamaPulls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Finding Ollama without typing an address, and plain words when it is not there. */
class OllamaConnectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** Only the given addresses answer; every other one fails to connect, like a stopped Ollama. */
    protected function onlyAnswering(array $answers, ?string $message = null): void
    {
        Http::fake(function ($request) use ($answers, $message) {
            foreach ($answers as $pattern => $response) {
                if (str_contains($request->url(), $pattern)) {
                    return $response;
                }
            }

            return Http::failedConnection($message)($request);
        });
    }

    public function test_inside_docker_the_ollama_container_and_the_host_come_before_127_0_0_1(): void
    {
        config(['workspace.in_docker' => true, 'workspace.ollama_url' => null]);
        $this->assertSame(['http://ollama:11434', 'http://host.docker.internal:11434', 'http://127.0.0.1:11434'], OllamaService::candidateUrls());

        config(['workspace.in_docker' => false]);
        $this->assertSame('http://127.0.0.1:11434', OllamaService::candidateUrls()[0]);

        config(['workspace.ollama_url' => 'http://gpu-box:11434/']);
        $this->assertSame('http://gpu-box:11434', OllamaService::candidateUrls()[0]);
    }

    public function test_the_ollama_page_finds_ollama_at_a_new_address_and_saves_it(): void
    {
        config(['workspace.in_docker' => true]);
        $this->onlyAnswering([
            'host.docker.internal:11434/api/tags' => Http::response(['models' => [['name' => 'gemma3:1b', 'size' => 815000000]]]),
            'host.docker.internal:11434' => Http::response([]),
        ]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['url' => 'http://127.0.0.1:11434']);

        $this->actingAs($owner)->get("/admin/ollama/{$p->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('error', null)->where('models.0.name', 'gemma3:1b'));
        $this->assertSame('http://host.docker.internal:11434', $p->fresh()->url);
    }

    public function test_when_ollama_is_not_running_the_page_explains_it_in_plain_words(): void
    {
        config(['workspace.in_docker' => true]);
        $this->onlyAnswering([]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['url' => 'http://127.0.0.1:11434']);

        $this->actingAs($owner)->get("/admin/ollama/{$p->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('error', OllamaErrors::NOT_RUNNING)
                ->where('problem.code', 'not_running')
                ->where('problem.in_docker', true)
                ->where('problem.tried.0', 'http://ollama:11434'));
        $this->assertSame('http://127.0.0.1:11434', $p->fresh()->url);
    }

    public function test_an_address_the_admin_typed_is_not_replaced(): void
    {
        $this->onlyAnswering(['127.0.0.1:11434/api/tags' => Http::response(['models' => []])]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['url' => 'http://gpu-box.lan:11434']);

        $this->actingAs($owner)->get("/admin/ollama/{$p->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('error', OllamaErrors::NOT_RUNNING)->where('problem.custom_url', true));
        $this->assertSame('http://gpu-box.lan:11434', $p->fresh()->url);
    }

    public function test_a_download_that_cannot_reach_ollama_shows_a_plain_message_not_the_technical_error(): void
    {
        $this->onlyAnswering([], 'fopen(http://127.0.0.1:11434/api/pull): Failed to open stream: Connection refused');
        $owner = $this->owner();
        $p = $this->provider($owner, ['url' => 'http://127.0.0.1:11434']);

        $this->actingAs($owner)->post("/admin/ollama/{$p->id}/pull", ['model' => 'gemma3:1b']);
        $state = OllamaPulls::get($p->id, 'gemma3:1b');
        $this->assertSame('failed', $state['state']);
        $this->assertSame(OllamaErrors::NOT_RUNNING, $state['error']);
        $this->assertStringNotContainsString('fopen', $state['error']);
    }

    public function test_a_download_moves_to_the_address_where_ollama_answers(): void
    {
        config(['workspace.in_docker' => true]);
        $this->onlyAnswering([
            'ollama:11434/api/tags' => Http::response(['models' => []]),
            'ollama:11434/api/pull' => Http::response(json_encode(['status' => 'success'])."\n"),
        ]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['url' => 'http://127.0.0.1:11434']);

        $this->actingAs($owner)->post("/admin/ollama/{$p->id}/pull", ['model' => 'gemma3:1b']);
        $this->assertSame('done', OllamaPulls::get($p->id, 'gemma3:1b')['state']);
        $this->assertSame('http://ollama:11434', $p->fresh()->url);
        $this->assertContains('gemma3:1b', $p->fresh()->models);
    }

    public function test_every_plain_ollama_message_has_a_bangla_translation(): void
    {
        $bn = json_decode(file_get_contents(lang_path('bn.json')), true);
        foreach ((new \ReflectionClass(OllamaErrors::class))->getConstants() as $message) {
            $this->assertArrayHasKey($message, $bn, $message);
        }
    }

    public function test_the_setup_page_shows_what_this_computer_has_before_installing(): void
    {
        $this->onlyAnswering([]);
        $owner = $this->owner();

        $this->actingAs($owner)->get('/admin/setup')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('checks.0.label', 'Ollama (free local AI)')
                ->where('checks.0.state', 'missing')
                ->where('checks.1.label', 'Memory (RAM)')
                ->where('checks.2.label', 'Free disk space'));
    }
}
