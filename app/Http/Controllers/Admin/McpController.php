<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\McpServer;
use App\Services\Tools\McpClient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class McpController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/Mcp', [
            'servers' => McpServer::orderBy('name')->get(['id', 'name', 'url', 'tools', 'auto_approve', 'enabled']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'url', 'max:255'],
            'auth_header' => ['nullable', 'string', 'max:1000'],
        ]);
        $server = McpServer::create([
            'name' => $data['name'],
            'url' => $data['url'],
            'headers' => ! empty($data['auth_header']) ? ['Authorization' => $data['auth_header']] : [],
            'auto_approve' => [],
        ]);
        AuditLog::record('mcp.created', $server->name, ['url' => $server->url]);

        return $this->refresh($server);
    }

    public function refresh(McpServer $server)
    {
        try {
            $tools = (new McpClient($server))->listTools();
            $server->update(['tools' => array_map(fn ($t) => [
                'name' => $t['name'],
                'description' => mb_substr($t['description'] ?? '', 0, 1000),
                'inputSchema' => $t['inputSchema'] ?? ['type' => 'object', 'properties' => (object) []],
            ], $tools)]);

            return back()->with('success', count($tools) . ' tools found.');
        } catch (Throwable $e) {
            return back()->with('error', 'Could not reach the MCP server: ' . mb_substr($e->getMessage(), 0, 300));
        }
    }

    public function update(Request $request, McpServer $server)
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'auto_approve' => ['array'],
            'auto_approve.*' => ['string', 'max:200'],
        ]);
        $server->update($data);
        AuditLog::record('mcp.updated', $server->name, $data);

        return back()->with('success', 'Saved.');
    }

    public function destroy(McpServer $server)
    {
        AuditLog::record('mcp.deleted', $server->name);
        $server->delete();

        return back();
    }
}
