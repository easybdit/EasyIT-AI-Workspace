<?php

namespace Tests\Feature;

use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\McpServer;
use App\Models\ToolApproval;
use App\Services\Tools\Calculator;
use EasyAI\LaravelAI\Agent\ToolCall;
use EasyAI\LaravelAI\Facades\AI;
use EasyAI\LaravelAI\Response\AIResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function fakeMcp(array &$calls): void
    {
        Http::fake(['mcp.test/*' => function ($request) use (&$calls) {
            $method = $request['method'];
            $calls[] = $method;

            return match ($method) {
                'initialize' => Http::response(['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => ['protocolVersion' => '2025-06-18']], 200, ['Mcp-Session-Id' => 'sess-1']),
                'notifications/initialized' => Http::response('', 202),
                'tools/list' => Http::response("event: message\ndata: ".json_encode(['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => ['tools' => [
                    ['name' => 'create_ticket', 'description' => 'Opens a support ticket', 'inputSchema' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string']]]],
                ]]])."\n\n", 200, ['Content-Type' => 'text/event-stream']),
                'tools/call' => Http::response(['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => ['content' => [['type' => 'text', 'text' => 'Ticket #42 created']]]]),
            };
        }]);
    }

    public function test_admin_connects_an_mcp_server_and_its_tools_are_listed(): void
    {
        $calls = [];
        $this->fakeMcp($calls);
        $user = $this->owner();
        $this->actingAs($user)->post('/admin/mcp', ['name' => 'Helpdesk', 'url' => 'https://mcp.test/mcp', 'auth_header' => 'Bearer t'])->assertSessionHas('success', '1 tools found.');
        $server = McpServer::first();
        $this->assertSame('create_ticket', $server->tools[0]['name']);
        $this->assertSame(['Authorization' => 'Bearer t'], $server->headers);
        Http::assertSent(fn ($r) => $r['method'] === 'tools/list' && $r->header('Mcp-Session-Id') === ['sess-1']);
    }

    public function test_a_tool_that_changes_things_waits_for_approval_then_runs(): void
    {
        $calls = [];
        $this->fakeMcp($calls);
        $user = $this->owner();
        $provider = $this->provider($user);
        $this->actingAs($user);
        $server = McpServer::create(['name' => 'Helpdesk', 'url' => 'https://mcp.test/mcp', 'tools' => [['name' => 'create_ticket', 'description' => 'x', 'inputSchema' => ['type' => 'object']]], 'auto_approve' => []]);
        $assistant = Assistant::create(['name' => 'Support', 'provider_id' => $provider->id, 'tools' => ["mcp:{$server->id}"], 'visibility' => 'team']);
        $toolName = "mcp{$server->id}_create_ticket";
        $callTool = fn () => new AIResponse('', 5, 5, 'llama3.2', 'ollama', [], [new ToolCall('c1', $toolName, ['title' => 'Printer broken'])]);
        AI::fake([$callTool(), 'I need your approval to open the ticket.', $callTool(), 'Done: ticket #42.']);

        $id = $this->postJson('/chat', ['assistant_id' => $assistant->id])->json('id');
        $events = $this->sse($this->post("/chat/{$id}/send", ['content' => 'Open a ticket: printer broken'])->streamedContent());
        $approvalEvent = collect($events)->firstWhere('type', 'approval');
        $this->assertNotNull($approvalEvent);
        $this->assertNotContains('tools/call', $calls, 'The tool must not run before approval.');

        $this->postJson("/approvals/{$approvalEvent['approval_id']}", ['decision' => 'approve'])->assertOk();
        $this->sse($this->post("/chat/{$id}/send", ['continue' => true])->streamedContent());
        $this->assertContains('tools/call', $calls);
        $this->assertSame('used', ToolApproval::first()->status);
        $this->assertSame('Ticket #42 created', ToolApproval::first()->result);
    }

    public function test_another_user_cannot_approve_my_tool_call(): void
    {
        $owner = $this->owner();
        $other = $this->memberOf($owner->currentTeam);
        $this->actingAs($owner);
        $conv = Conversation::create(['user_id' => $owner->id]);
        $a = ToolApproval::create(['conversation_id' => $conv->id, 'user_id' => $owner->id, 'tool' => '1:x', 'arguments' => []]);
        $this->actingAs($other)->postJson("/approvals/{$a->id}", ['decision' => 'approve'])->assertNotFound();
        $this->assertSame('pending', $a->fresh()->status);
    }

    public function test_calculator_is_safe(): void
    {
        $this->assertSame(14.0, Calculator::evaluate('2 + 3 * 4'));
        $this->assertSame(20.0, Calculator::evaluate('(2 + 3) * 4'));
        $this->assertSame(-1.5, Calculator::evaluate('-3 / 2'));
        $this->expectException(\InvalidArgumentException::class);
        Calculator::evaluate('system("ls")');
    }
}
