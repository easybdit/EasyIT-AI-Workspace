<?php

namespace App\Http\Controllers;

use App\Models\Assistant;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\KnowledgeBase;
use App\Models\McpServer;
use App\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AssistantController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Assistants/Index', [
            'assistants' => Assistant::with('provider:id,name')->visibleTo($user)->orderBy('name')->get()
                ->map(fn ($a) => $a->toArray() + ['widget_script' => $a->widget_token ? route('widget.script', $a->widget_token) : null]),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'isAdmin' => $user->isTeamAdmin(),
            'providers' => Provider::where('enabled', true)->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'models' => $p->modelList()]),
            'knowledgeBases' => KnowledgeBase::whereNull('conversation_id')->orderBy('name')->get(['id', 'name']),
            'templates' => collect(config('assistant-templates'))->map(fn ($t, $key) => ['key' => $key] + collect($t)->only(['name', 'icon', 'description', 'starters'])->all())->values(),
            'tools' => array_merge(
                array_map(fn ($t) => ['id' => $t, 'name' => $t], Assistant::BUILTIN_TOOLS),
                McpServer::where('enabled', true)->get()->map(fn ($s) => ['id' => "mcp:{$s->id}", 'name' => "MCP: {$s->name}"])->all()
            ),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canChat(), 403);
        $assistant = Assistant::create($this->validated($request) + ['user_id' => $request->user()->id]);
        AuditLog::record('assistant.created', $assistant->name);

        return back()->with('success', 'Assistant saved.');
    }

    public function update(Request $request, Assistant $assistant)
    {
        $this->authorizeEdit($request, $assistant);
        $assistant->update($this->validated($request));
        AuditLog::record('assistant.updated', $assistant->name);

        return back()->with('success', 'Assistant saved.');
    }

    public function destroy(Request $request, Assistant $assistant)
    {
        $this->authorizeEdit($request, $assistant);
        AuditLog::record('assistant.deleted', $assistant->name);
        $assistant->delete();

        return back();
    }

    protected function authorizeEdit(Request $request, Assistant $assistant): void
    {
        abort_unless($request->user()->isTeamAdmin() || $assistant->user_id === $request->user()->id, 403);
    }

    /** Add a ready-made assistant from the gallery. */
    public function fromTemplate(Request $request, string $key)
    {
        abort_unless($request->user()->canChat(), 403);
        $t = config("assistant-templates.{$key}");
        abort_unless(is_array($t), 404);
        $tools = array_values(array_intersect($t['tools'] ?? [], Assistant::BUILTIN_TOOLS));
        $assistant = Assistant::create([
            'user_id' => $request->user()->id,
            'name' => $t['name'],
            'description' => $t['description'],
            'instructions' => $t['instructions'],
            'tools' => $tools,
            'starters' => $t['starters'] ?? [],
            'icon' => $t['icon'] ?? null,
            'visibility' => $request->user()->isTeamAdmin() ? 'team' : 'private',
            'knowledge_base_ids' => [],
        ]);
        AuditLog::record('assistant.created', $assistant->name, ['template' => $key]);

        return redirect()->route('chat.index', ['assistant' => $assistant->id])->with('success', "{$assistant->name} is ready. Ask it anything.");
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'provider_id' => ['nullable', 'integer'],
            'model' => ['nullable', 'string', 'max:200'],
            'knowledge_base_ids' => ['array'],
            'knowledge_base_ids.*' => ['integer'],
            'tools' => ['array'],
            'tools.*' => ['string', 'max:50'],
            'visibility' => ['required', Rule::in(['team', 'private'])],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer'],
            'starters' => ['nullable', 'array', 'max:6'],
            'starters.*' => ['nullable', 'string', 'max:200'],
        ]);
        $data['starters'] = array_values(array_filter(array_map('trim', $data['starters'] ?? [])));
        $data['group_ids'] = Group::whereIn('id', $data['group_ids'] ?? [])->pluck('id')->all();
        if (! empty($data['provider_id'])) {
            Provider::findOrFail($data['provider_id']);
        }
        $data['knowledge_base_ids'] = KnowledgeBase::usableIn()->whereIn('id', $data['knowledge_base_ids'] ?? [])->pluck('id')->all();
        $mcpIds = McpServer::pluck('id')->map(fn ($id) => "mcp:{$id}")->all();
        $data['tools'] = array_values(array_filter($data['tools'] ?? [], fn ($t) => in_array($t, Assistant::BUILTIN_TOOLS, true) || in_array($t, $mcpIds, true)));

        return $data;
    }
}
