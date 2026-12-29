<?php

namespace App\Services\Tools;

use App\Models\McpServer;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A small Model Context Protocol client over streamable HTTP (JSON-RPC 2.0).
 * Supports initialize, tools/list and tools/call, which is what chat needs.
 */
class McpClient
{
    protected ?string $sessionId = null;

    protected int $id = 0;

    public function __construct(protected McpServer $server)
    {
    }

    public function listTools(): array
    {
        $this->initialize();
        $result = $this->rpc('tools/list');

        return $result['tools'] ?? [];
    }

    public function callTool(string $name, array $arguments): mixed
    {
        $this->initialize();
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        $texts = [];
        foreach ($result['content'] ?? [] as $part) {
            if (($part['type'] ?? '') === 'text') {
                $texts[] = $part['text'];
            }
        }

        return ($result['isError'] ?? false)
            ? ['error' => implode("\n", $texts) ?: 'The tool reported an error.']
            : implode("\n", $texts);
    }

    protected function initialize(): void
    {
        if ($this->sessionId !== null) {
            return;
        }
        $this->sessionId = '';
        $this->rpc('initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => config('easywebui.name'), 'version' => '0.1.0'],
        ]);
        $this->notify('notifications/initialized');
    }

    protected function headers(): array
    {
        $headers = array_merge(
            ['Accept' => 'application/json, text/event-stream'],
            $this->server->headers ?? []
        );
        if ($this->sessionId) {
            $headers['Mcp-Session-Id'] = $this->sessionId;
        }

        return $headers;
    }

    protected function notify(string $method): void
    {
        Http::withHeaders($this->headers())->timeout(15)
            ->post($this->server->url, ['jsonrpc' => '2.0', 'method' => $method]);
    }

    protected function rpc(string $method, array $params = []): array
    {
        $response = Http::withHeaders($this->headers())->timeout(60)->post($this->server->url, [
            'jsonrpc' => '2.0',
            'id' => ++$this->id,
            'method' => $method,
            'params' => (object) $params,
        ]);

        if ($session = $response->header('Mcp-Session-Id')) {
            $this->sessionId = $session;
        }
        if (! $response->successful()) {
            throw new RuntimeException("MCP server {$this->server->name} answered {$response->status()}.");
        }

        $body = $response->body();
        if (str_contains((string) $response->header('Content-Type'), 'text/event-stream')) {
            $payload = null;
            foreach (preg_split("/\r?\n/", $body) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $payload = json_decode(trim(substr($line, 5)), true) ?: $payload;
                }
            }
        } else {
            $payload = json_decode($body, true);
        }

        if (isset($payload['error'])) {
            throw new RuntimeException('MCP error: ' . ($payload['error']['message'] ?? 'unknown'));
        }

        return $payload['result'] ?? [];
    }
}
