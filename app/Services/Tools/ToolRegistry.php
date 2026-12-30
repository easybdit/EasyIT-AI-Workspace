<?php

namespace App\Services\Tools;

use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\McpServer;
use App\Models\ToolApproval;
use App\Services\Rag\RagService;
use EasyAI\LaravelAI\Agent\Tool;
use EasyAI\LaravelAI\Agent\Tools\WebSearchTool;
use Throwable;

/**
 * Builds the package Tool objects an assistant may use. Read-only tools run
 * straight away. MCP tools that are not on the server's auto-approve list
 * pause and ask the user first: the first call records a pending approval,
 * and only once the user approves does the call run.
 */
class ToolRegistry
{
    /** @var array<int, array{tool: string, approval_id: int, arguments: array}> */
    public array $pendingApprovals = [];

    public function __construct(protected RagService $rag) {}

    /** @return Tool[] */
    public function forConversation(Conversation $conversation, ?Assistant $assistant): array
    {
        $enabled = $assistant?->tools ?? [];
        $tools = [];

        if (in_array('current_time', $enabled, true)) {
            $tools[] = Tool::make('current_time', 'Returns the current date and time in the user\'s time zone.', [
                'type' => 'object', 'properties' => (object) [],
            ], fn () => now(config('app.timezone'))->toDayDateTimeString());
        }

        if (in_array('calculator', $enabled, true)) {
            $tools[] = Tool::make('calculator', 'Evaluates a basic arithmetic expression with + - * / ( ) and decimals.', [
                'type' => 'object',
                'properties' => ['expression' => ['type' => 'string']],
                'required' => ['expression'],
            ], fn (array $a) => ['result' => Calculator::evaluate($a['expression'] ?? '')]);
        }

        if (in_array('web_search', $enabled, true) && class_exists(WebSearchTool::class)) {
            try {
                $tools[] = WebSearchTool::make();
            } catch (Throwable) {
                // No search key configured; leave the tool out.
            }
        }

        if (in_array('knowledge_search', $enabled, true) && ($ids = $this->knowledgeBaseIds($conversation, $assistant))) {
            $tools[] = Tool::make('knowledge_search', 'Searches the team\'s uploaded documents and returns matching passages with their source.', [
                'type' => 'object',
                'properties' => ['query' => ['type' => 'string']],
                'required' => ['query'],
            ], fn (array $a) => $this->rag->search($ids, (string) ($a['query'] ?? ''), 5));
        }

        foreach ($this->mcpServers($enabled) as $server) {
            foreach ($server->tools ?? [] as $def) {
                $name = $this->mcpToolName($server, $def['name']);
                $auto = in_array($def['name'], $server->auto_approve ?? [], true);
                $tools[] = Tool::make(
                    $name,
                    mb_substr(($def['description'] ?? $def['name'])." (from {$server->name})", 0, 1000),
                    $def['inputSchema'] ?? ['type' => 'object', 'properties' => (object) []],
                    fn (array $a) => $auto
                        ? (new McpClient($server))->callTool($def['name'], $a)
                        : $this->approvalGate($conversation, $server, $def['name'], $a)
                );
            }
        }

        return $tools;
    }

    protected function approvalGate(Conversation $conversation, McpServer $server, string $tool, array $arguments): mixed
    {
        $key = "{$server->id}:{$tool}";
        $approved = ToolApproval::where('conversation_id', $conversation->id)
            ->where('tool', $key)->where('status', 'approved')->whereNull('result')
            ->get()->first(fn ($a) => $a->arguments == $arguments);

        if ($approved) {
            $result = (new McpClient($server))->callTool($tool, $arguments);
            $approved->update(['result' => is_string($result) ? $result : json_encode($result), 'status' => 'used']);

            return $result;
        }

        $approval = ToolApproval::create([
            'team_id' => $conversation->team_id,
            'conversation_id' => $conversation->id,
            'user_id' => $conversation->user_id,
            'tool' => $key,
            'arguments' => $arguments,
            'status' => 'pending',
        ]);
        $this->pendingApprovals[] = ['tool' => "{$server->name}: {$tool}", 'approval_id' => $approval->id, 'arguments' => $arguments];

        return ['status' => 'waiting_for_user_approval', 'message' => 'The user must approve this action first. Tell the user what you want to do and that it waits for their approval. Do not claim it was done.'];
    }

    protected function mcpServers(array $enabled)
    {
        $ids = collect($enabled)->filter(fn ($t) => str_starts_with((string) $t, 'mcp:'))->map(fn ($t) => (int) substr($t, 4))->all();

        return $ids ? McpServer::whereIn('id', $ids)->where('enabled', true)->get() : collect();
    }

    protected function mcpToolName(McpServer $server, string $tool): string
    {
        return substr(preg_replace('/[^a-zA-Z0-9_-]/', '_', "mcp{$server->id}_{$tool}"), 0, 64);
    }

    public function knowledgeBaseIds(Conversation $conversation, ?Assistant $assistant): array
    {
        $ids = array_values(array_unique(array_map('intval', array_merge($conversation->knowledge_base_ids ?? [], $assistant?->knowledge_base_ids ?? []))));
        if (! $ids) {
            return [];
        }
        // Saved lists may be old: keep only the team's knowledge bases and this chat's own files.
        $allowed = KnowledgeBase::usableIn($conversation)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_intersect($ids, $allowed));
    }
}
