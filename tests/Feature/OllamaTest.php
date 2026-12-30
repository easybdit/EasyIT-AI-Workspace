<?php

namespace Tests\Feature;

use App\Services\HardwareService;
use App\Services\ProviderFactory;
use App\Support\OllamaErrors;
use App\Support\OllamaLibrary;
use App\Support\OllamaPulls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaTest extends TestCase
{
    use RefreshDatabase;

    protected function fakeHardware(float $ram, ?array $gpu = null): void
    {
        $this->app->instance(HardwareService::class, new class($ram, $gpu) extends HardwareService
        {
            public function __construct(private float $ram, private ?array $gpu) {}

            public function detect(bool $fresh = false): array
            {
                return ['os' => 'Linux', 'ram_gb' => $this->ram, 'gpu' => $this->gpu];
            }
        });
    }

    public function test_download_progress_adds_up_all_layers_and_finishes(): void
    {
        $lines = [
            ['status' => 'pulling manifest'],
            ['status' => 'pulling aaa', 'digest' => 'sha256:aaa', 'total' => 3000, 'completed' => 1500],
            ['status' => 'pulling bbb', 'digest' => 'sha256:bbb', 'total' => 1000, 'completed' => 1000],
            ['status' => 'pulling aaa', 'digest' => 'sha256:aaa', 'total' => 3000, 'completed' => 3000],
            ['status' => 'verifying sha256 digest'],
            ['status' => 'success'],
        ];
        Http::fake(['ollama.test/api/pull' => Http::response(implode("\n", array_map('json_encode', $lines))."\n")]);
        $owner = $this->owner();
        $p = $this->provider($owner);

        $this->actingAs($owner)->post("/admin/ollama/{$p->id}/pull", ['model' => 'gemma3:4b'])->assertSessionHas('success');

        $state = OllamaPulls::get($p->id, 'gemma3:4b');
        $this->assertSame('done', $state['state']);
        $this->assertSame(4000, $state['total']);
        $this->assertEquals(100, $state['percent']);
        $this->assertContains('gemma3:4b', $p->fresh()->models);
        $this->getJson("/admin/ollama/{$p->id}/progress")->assertOk()->assertJsonPath('downloads.0.model', 'gemma3:4b');
    }

    public function test_a_failed_download_shows_the_reason(): void
    {
        Http::fake(['ollama.test/api/pull' => Http::response(json_encode(['error' => 'pull model manifest: file does not exist'])."\n")]);
        $owner = $this->owner();
        $p = $this->provider($owner);
        $this->actingAs($owner)->post("/admin/ollama/{$p->id}/pull", ['model' => 'nosuchmodel:1b']);
        $state = OllamaPulls::get($p->id, 'nosuchmodel:1b');
        $this->assertSame('failed', $state['state']);
        $this->assertSame(OllamaErrors::NO_MODEL, $state['error']);
        $this->assertNotContains('nosuchmodel:1b', $p->fresh()->models);
    }

    public function test_recommended_install_picks_models_that_fit_the_computer(): void
    {
        $this->fakeHardware(8);
        Http::fake(['ollama.test/api/pull' => Http::response(json_encode(['status' => 'success'])."\n"), '*' => Http::response(['models' => []])]);
        $owner = $this->owner();
        $p = $this->provider($owner, ['default_model' => null, 'models' => []]);

        $this->actingAs($owner)->post("/admin/ollama/{$p->id}/recommended")->assertSessionHas('success');

        $p->refresh();
        $this->assertSame('gemma3:4b', $p->default_model);
        $this->assertSame('bge-m3', $p->embedding_model);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/pull') && $r['model'] === 'bge-m3');
    }

    public function test_library_marks_what_fits(): void
    {
        $small = OllamaLibrary::find('gemma3:1b');
        $big = OllamaLibrary::find('qwen3:30b');
        $this->assertSame('cpu', OllamaLibrary::fit($small, ['ram_gb' => 8, 'gpu' => null]));
        $this->assertSame('too_big', OllamaLibrary::fit($big, ['ram_gb' => 8, 'gpu' => null]));
        $this->assertSame('gpu', OllamaLibrary::fit(OllamaLibrary::find('qwen3:8b'), ['ram_gb' => 16, 'gpu' => ['vram_gb' => 12, 'kind' => 'nvidia']]));
        $this->assertSame(['chat' => 'qwen3:14b', 'embedding' => 'bge-m3'], OllamaLibrary::recommend(['ram_gb' => 16, 'gpu' => ['vram_gb' => 16]]));
        $this->assertSame('gemma3:1b', OllamaLibrary::recommend(['ram_gb' => 4, 'gpu' => null])['chat']);
        $this->assertTrue(OllamaLibrary::isInstalled('phi4-mini', ['phi4-mini:latest']));
    }

    public function test_page_shows_library_hardware_and_gpu_use(): void
    {
        $this->fakeHardware(16, ['name' => 'RTX 3060', 'vram_gb' => 12.0, 'kind' => 'nvidia']);
        Http::fake([
            'ollama.test/api/tags' => Http::response(['models' => [['name' => 'gemma3:4b', 'size' => 3300000000]]]),
            'ollama.test/api/ps' => Http::response(['models' => [['name' => 'gemma3:4b', 'size' => 4000, 'size_vram' => 2000]]]),
            'ollama.test/api/version' => Http::response(['version' => '0.13.0']),
        ]);
        $owner = $this->owner();
        $p = $this->provider($owner);

        $this->actingAs($owner)->get("/admin/ollama/{$p->id}")->assertInertia(fn ($page) => $page
            ->where('version', '0.13.0')
            ->where('hardware.gpu.name', 'RTX 3060')
            ->where('running.0.gpu_percent', 50)
            ->where('recommended.chat', 'qwen3:14b')
            ->where('library.4.name', 'gemma3:4b')
            ->where('library.4.installed', true));

        $this->get('/admin/health')->assertInertia(fn ($page) => $page->where('checks', fn ($checks) => collect($checks)
            ->contains(fn ($c) => str_starts_with($c['name'], 'GPU use') && ! $c['ok'] && str_contains($c['detail'], '50% GPU'))));
    }

    public function test_memory_settings_reach_ollama_and_unload_frees_a_model(): void
    {
        Http::fake([
            'ollama.test/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'hi'], 'done' => true, 'prompt_eval_count' => 1, 'eval_count' => 1]),
            'ollama.test/api/generate' => Http::response(['done' => true]),
        ]);
        $owner = $this->owner();
        $p = $this->provider($owner);

        $this->actingAs($owner)->put("/admin/ollama/{$p->id}/settings", ['keep_alive' => '30m', 'num_ctx' => 8192, 'ram_gb' => 12])->assertSessionHas('success');
        $this->put("/admin/ollama/{$p->id}/settings", ['keep_alive' => 'forever'])->assertSessionHasErrors('keep_alive');
        $p->refresh();
        $this->assertSame(['keep_alive' => '30m', 'num_ctx' => 8192, 'ram_gb' => 12], $p->options);

        app(ProviderFactory::class)->make($p)->chat([['role' => 'user', 'content' => 'Hi']]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/chat') && $r['keep_alive'] === '30m' && $r['options']['num_ctx'] === 8192);

        $this->post("/admin/ollama/{$p->id}/unload", ['model' => 'llama3.2'])->assertSessionHas('success');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/generate') && $r['keep_alive'] === 0);
    }

    public function test_only_admins_can_install_or_uninstall(): void
    {
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        $p = $this->provider($owner);
        $this->actingAs($member)->post("/admin/ollama/{$p->id}/pull", ['model' => 'gemma3:4b'])->assertForbidden();
        $this->delete("/admin/ollama/{$p->id}/model", ['model' => 'qwen3'])->assertForbidden();
        $this->post("/admin/ollama/{$p->id}/recommended")->assertForbidden();
    }
}
