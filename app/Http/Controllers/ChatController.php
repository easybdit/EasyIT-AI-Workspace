<?php

namespace App\Http\Controllers;

use App\Models\Assistant;
use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Provider;
use App\Models\ToolApproval;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    public function index(Request $request, ?Conversation $conversation = null)
    {
        $user = $request->user();
        if ($conversation) {
            abort_unless($conversation->user_id === $user->id, 404);
            $conversation->load(['messages', 'assistant:id,name']);
        }

        $search = trim((string) $request->query('q'));
        $conversations = Conversation::where('user_id', $user->id)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")
                ->orWhereHas('messages', fn ($m) => $m->where('content', 'like', "%{$search}%"))))
            ->orderByDesc('pinned')->orderByDesc('updated_at')
            ->take(200)->get(['id', 'title', 'folder', 'pinned', 'updated_at']);

        return Inertia::render('Chat/Index', [
            'conversations' => $conversations,
            'conversation' => $conversation ? [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'provider_id' => $conversation->provider_id,
                'model' => $conversation->model,
                'assistant' => $conversation->assistant,
                'knowledge_base_ids' => $conversation->knowledge_base_ids ?? [],
                'share_url' => $conversation->share_token ? route('share.show', $conversation->share_token) : null,
                'messages' => $conversation->messages->map->only(['id', 'role', 'content', 'model', 'status', 'citations', 'tool_calls', 'created_at']),
                'pending_approvals' => ToolApproval::where('conversation_id', $conversation->id)->where('status', 'pending')->get(['id', 'tool', 'arguments']),
            ] : null,
            'providers' => $this->providersForUser($request),
            'assistants' => Assistant::where(fn ($q) => $q->where('visibility', 'team')->orWhere('user_id', $user->id))->orderBy('name')->get(['id', 'name', 'description']),
            'knowledgeBases' => KnowledgeBase::orderBy('name')->get(['id', 'name']),
            'search' => $search,
        ]);
    }

    protected function providersForUser(Request $request): array
    {
        $team = $request->user()->currentTeam;
        $allowed = $team->setting('models_by_role.' . $request->user()->roleIn());

        return Provider::where('enabled', true)->orderBy('name')->get()
            ->map(function (Provider $p) use ($allowed) {
                $models = $p->modelList();
                if (is_array($allowed) && $allowed) {
                    $models = array_values(array_filter($models, fn ($m) => in_array("{$p->id}:{$m}", $allowed, true)));
                }

                return ['id' => $p->id, 'name' => $p->name, 'driver' => $p->driver, 'models' => $models, 'default_model' => $p->default_model];
            })
            ->filter(fn ($p) => $p['models'])->values()->all();
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canChat(), 403);
        $data = $request->validate([
            'assistant_id' => ['nullable', 'integer'],
            'provider_id' => ['nullable', 'integer'],
            'model' => ['nullable', 'string', 'max:200'],
        ]);
        $assistant = isset($data['assistant_id']) ? Assistant::findOrFail($data['assistant_id']) : null;
        $provider = isset($data['provider_id']) ? Provider::findOrFail($data['provider_id']) : null;

        $conversation = Conversation::create([
            'user_id' => $request->user()->id,
            'assistant_id' => $assistant?->id,
            'provider_id' => $provider?->id,
            'model' => $data['model'] ?? null,
        ]);

        return $request->wantsJson()
            ? response()->json(['id' => $conversation->id])
            : redirect()->route('chat.show', $conversation);
    }

    public function update(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'folder' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pinned' => ['sometimes', 'boolean'],
            'provider_id' => ['sometimes', 'nullable', 'integer'],
            'model' => ['sometimes', 'nullable', 'string', 'max:200'],
            'knowledge_base_ids' => ['sometimes', 'array'],
            'knowledge_base_ids.*' => ['integer'],
        ]);
        if (! empty($data['provider_id'])) {
            Provider::findOrFail($data['provider_id']);
        }
        if (! empty($data['knowledge_base_ids'])) {
            $data['knowledge_base_ids'] = KnowledgeBase::whereIn('id', $data['knowledge_base_ids'])->pluck('id')->all();
        }
        $conversation->update($data);

        return $request->wantsJson() ? response()->json(['ok' => true]) : back();
    }

    public function destroy(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);
        $conversation->delete();

        return redirect()->route('chat.index');
    }

    public function send(Request $request, Conversation $conversation, ChatService $chat): StreamedResponse
    {
        $this->own($request, $conversation);
        abort_unless($request->user()->canChat(), 403);
        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:100000'],
            'continue' => ['sometimes', 'boolean'],
            'regenerate' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['regenerate'])) {
            $conversation->messages()->where('role', 'assistant')->latest('id')->first()?->delete();
        } elseif (empty($data['continue'])) {
            abort_if(trim((string) ($data['content'] ?? '')) === '', 422, 'Message is empty.');
            $isFirst = ! $conversation->messages()->exists();
            $conversation->messages()->create(['role' => 'user', 'content' => $data['content']]);
            if ($isFirst) {
                $chat->suggestTitle($conversation, $data['content']);
            }
        }

        $user = $request->user();

        return response()->stream(function () use ($chat, $conversation, $user) {
            $emit = function (array $event) {
                echo 'data: ' . json_encode($event, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $emit(['type' => 'start', 'title' => $conversation->fresh()->title]);
            $chat->reply($conversation, $user, $emit);
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function decide(Request $request, ToolApproval $approval)
    {
        abort_unless($approval->user_id === $request->user()->id && $approval->status === 'pending', 404);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        $approval->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected']);
        \App\Models\AuditLog::record('tool.' . $approval->status, $approval->tool, ['arguments' => $approval->arguments]);
        if ($data['decision'] === 'reject') {
            $approval->conversation_id && Conversation::find($approval->conversation_id)?->messages()->create([
                'role' => 'user', 'content' => "I did not approve the action {$approval->tool}. Do not run it.",
            ]);
        }

        return response()->json(['ok' => true, 'status' => $approval->status]);
    }

    public function share(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);
        $conversation->update(['share_token' => $conversation->share_token ? null : Str::random(40)]);

        return response()->json(['share_url' => $conversation->share_token ? route('share.show', $conversation->share_token) : null]);
    }

    public function export(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);
        $md = "# {$conversation->title}\n\n";
        foreach ($conversation->messages as $m) {
            $md .= '**' . ($m->role === 'user' ? 'You' : 'AI') . ":**\n\n{$m->content}\n\n";
        }

        return response($md, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . Str::slug($conversation->title ?: 'chat') . '.md"',
        ]);
    }

    protected function own(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
    }
}
