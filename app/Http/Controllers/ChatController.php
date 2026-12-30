<?php

namespace App\Http\Controllers;

use App\Jobs\IndexDocument;
use App\Models\Assistant;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Prompt;
use App\Models\Provider;
use App\Models\TeamInvite;
use App\Models\ToolApproval;
use App\Services\ChatService;
use App\Services\Rag\DocumentParser;
use App\Support\Brand;
use App\Support\ModelLabels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    public function index(Request $request, ?Conversation $conversation = null)
    {
        $user = $request->user();
        if (! $conversation && $user->isTeamAdmin() && ! Provider::exists()) {
            return redirect()->route('admin.setup');
        }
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
                'messages' => $conversation->messages->map(fn ($m) => $m->only(['id', 'role', 'content', 'model', 'status', 'citations', 'tool_calls', 'feedback', 'created_at']) + [
                    'images' => collect($m->attachments ?? [])->keys()->map(fn ($i) => route('chat.image', [$m->id, $i]))->all(),
                ]),
                'pending_approvals' => ToolApproval::where('conversation_id', $conversation->id)->where('status', 'pending')->get(['id', 'tool', 'arguments']),
                'files' => $this->chatFiles($conversation),
            ] : null,
            'providers' => $this->providersForUser($request),
            'assistants' => Assistant::visibleTo($user)->orderBy('name')->get(['id', 'name', 'description', 'starters', 'icon']),
            'prompts' => Prompt::where(fn ($q) => $q->where('visibility', 'team')->orWhere('user_id', $user->id))->orderBy('command')->get(['id', 'command', 'title', 'content']),
            'knowledgeBases' => KnowledgeBase::whereNull('conversation_id')->orderBy('name')->get(['id', 'name']),
            'search' => $search,
            'fileExtensions' => DocumentParser::EXTENSIONS,
            'preselectAssistant' => $request->integer('assistant') ?: null,
            'onboarding' => fn () => $this->onboarding($request),
        ]);
    }

    protected function providersForUser(Request $request): array
    {
        $allowed = $request->user()->allowedModels();

        return Provider::where('enabled', true)->orderBy('name')->get()
            ->map(function (Provider $p) use ($allowed) {
                $models = $p->modelList();
                if (is_array($allowed) && $allowed) {
                    $models = array_values(array_filter($models, fn ($m) => in_array("{$p->id}:{$m}", $allowed, true)));
                }

                $team = request()->user()->currentTeam;

                return ['id' => $p->id, 'name' => $p->name, 'driver' => $p->driver, 'models' => $models, 'default_model' => $p->default_model,
                    'meta' => collect($models)->mapWithKeys(fn ($m) => [$m => ModelLabels::for($p, $m, $team)])->all()];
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
        $assistant = isset($data['assistant_id']) ? Assistant::visibleTo($request->user())->findOrFail($data['assistant_id']) : null;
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
            // Only the team's knowledge bases and this chat's own files, never another person's chat files.
            $data['knowledge_base_ids'] = KnowledgeBase::usableIn($conversation)->whereIn('id', $data['knowledge_base_ids'])->pluck('id')->all();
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
            'edit_message_id' => ['sometimes', 'integer'],
            'images' => ['sometimes', 'array', 'max:4'],
            'images.*' => ['image', 'mimes:png,jpg,jpeg,webp,gif', 'max:5120'],
        ]);

        // Editing a question: the old question and everything after it is replaced.
        if (! empty($data['edit_message_id'])) {
            $edited = $conversation->messages()->where('role', 'user')->findOrFail($data['edit_message_id']);
            $conversation->messages()->where('id', '>=', $edited->id)->delete();
        }

        if (! empty($data['regenerate'])) {
            $conversation->messages()->where('role', 'assistant')->latest('id')->first()?->delete();
        } elseif (empty($data['continue'])) {
            abort_if(trim((string) ($data['content'] ?? '')) === '' && ! $request->hasFile('images'), 422, 'Message is empty.');
            $isFirst = ! $conversation->messages()->exists();
            $attachments = [];
            foreach ($request->file('images', []) as $image) {
                $attachments[] = [
                    'type' => 'image',
                    'name' => mb_substr($image->getClientOriginalName(), 0, 200),
                    'mime' => $image->getMimeType(),
                    'path' => $image->store("chat-images/{$conversation->team_id}/{$conversation->id}", config('workspace.files_disk')),
                ];
            }
            $conversation->messages()->create(['role' => 'user', 'content' => $data['content'], 'attachments' => $attachments ?: null]);
            if ($isFirst) {
                $chat->suggestTitle($conversation, $data['content']);
            }
        }

        $user = $request->user();

        return response()->stream(function () use ($chat, $conversation, $user) {
            $emit = function (array $event) {
                echo 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE)."\n\n";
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
        AuditLog::record('tool.'.$approval->status, $approval->tool, ['arguments' => $approval->arguments]);
        if ($data['decision'] === 'reject') {
            $approval->conversation_id && Conversation::find($approval->conversation_id)?->messages()->create([
                'role' => 'user', 'content' => "I did not approve the action {$approval->tool}. Do not run it.",
            ]);
        }

        return response()->json(['ok' => true, 'status' => $approval->status]);
    }

    public function feedback(Request $request, Message $message)
    {
        abort_unless($message->role === 'assistant' && $message->conversation()->where('user_id', $request->user()->id)->exists(), 404);
        $data = $request->validate(['feedback' => ['nullable', 'in:-1,1'], 'note' => ['nullable', 'string', 'max:500']]);
        $message->update(['feedback' => $data['feedback'] ?? null, 'feedback_note' => $data['note'] ?? null]);

        return response()->json(['ok' => true]);
    }

    public function image(Request $request, Message $message, int $index)
    {
        abort_unless($message->conversation()->where('user_id', $request->user()->id)->exists(), 404);
        $a = $message->attachments[$index] ?? abort(404);

        return Storage::disk(config('workspace.files_disk'))->response($a['path'], $a['name']);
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
            $md .= '**'.($m->role === 'user' ? 'You' : 'AI').":**\n\n{$m->content}\n\n";
        }

        return response($md, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($conversation->title ?: 'chat').'.md"',
        ]);
    }

    /** Files dropped into this chat, with their indexing state. */
    protected function chatFiles(Conversation $conversation): array
    {
        $kb = KnowledgeBase::where('conversation_id', $conversation->id)->first();

        return $kb ? Document::where('knowledge_base_id', $kb->id)->orderBy('id')
            ->get(['id', 'name', 'size', 'status', 'error'])->toArray() : [];
    }

    public function attach(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);
        abort_unless($request->user()->canChat(), 403);
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:'.config('workspace.max_upload_kb'), 'extensions:'.implode(',', DocumentParser::EXTENSIONS)],
        ]);
        $kb = KnowledgeBase::firstOrCreate(
            ['conversation_id' => $conversation->id],
            ['user_id' => $request->user()->id, 'name' => 'Files in: '.mb_substr($conversation->title ?: 'chat', 0, 80), 'provider_id' => $conversation->provider_id]
        );
        foreach ($request->file('files') as $file) {
            $doc = Document::create([
                'knowledge_base_id' => $kb->id,
                'name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'path' => $file->store("knowledge/{$kb->team_id}/{$kb->id}", config('workspace.files_disk')),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            IndexDocument::dispatch($doc->id);
        }
        $ids = $conversation->knowledge_base_ids ?? [];
        if (! in_array($kb->id, $ids, true)) {
            $conversation->update(['knowledge_base_ids' => [...$ids, $kb->id]]);
        }

        return response()->json(['files' => $this->chatFiles($conversation)]);
    }

    public function files(Request $request, Conversation $conversation)
    {
        $this->own($request, $conversation);

        return response()->json(['files' => $this->chatFiles($conversation)]);
    }

    public function removeFile(Request $request, Conversation $conversation, Document $document)
    {
        $this->own($request, $conversation);
        $kb = KnowledgeBase::where('conversation_id', $conversation->id)->firstOrFail();
        abort_unless($document->knowledge_base_id === $kb->id, 404);
        Storage::disk(config('workspace.files_disk'))->delete($document->path);
        $document->delete();

        return response()->json(['files' => $this->chatFiles($conversation)]);
    }

    /** One answer as a Word file, or a print page the browser can save as PDF. */
    public function download(Request $request, Message $message, string $format)
    {
        $conversation = Conversation::findOrFail($message->conversation_id);
        $this->own($request, $conversation);
        abort_unless(in_array($format, ['doc', 'print'], true), 404);
        $html = view('message-export', [
            'title' => $conversation->title ?: 'Answer',
            'body' => Str::markdown((string) $message->content, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            'brand' => Brand::for($request->user()->currentTeam),
            'date' => $message->created_at?->toDayDateTimeString(),
            'print' => $format === 'print',
        ])->render();
        if ($format === 'print') {
            return response($html);
        }

        return response($html, 200, [
            'Content-Type' => 'application/msword; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($conversation->title ?: 'answer') ?: 'answer').'.doc"',
        ]);
    }

    /** Ctrl+K search across chats, assistants and knowledge. */
    public function search(Request $request)
    {
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? ''));
        $user = $request->user();
        $like = '%'.addcslashes($q, '%_\\').'%';

        return response()->json([
            'chats' => Conversation::where('user_id', $user->id)
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', $like)
                    ->orWhereHas('messages', fn ($m) => $m->where('content', 'like', $like))))
                ->orderByDesc('updated_at')->take(8)->get(['id', 'title'])
                ->map(fn ($c) => ['title' => $c->title, 'url' => route('chat.show', $c->id)]),
            'assistants' => Assistant::visibleTo($user)->when($q !== '', fn ($w) => $w->where('name', 'like', $like))
                ->orderBy('name')->take(5)->get(['id', 'name'])
                ->map(fn ($a) => ['title' => $a->name, 'url' => route('chat.index', ['assistant' => $a->id])]),
            'knowledge' => KnowledgeBase::whereNull('conversation_id')->when($q !== '', fn ($w) => $w->where('name', 'like', $like))
                ->orderBy('name')->take(5)->get(['id', 'name'])
                ->map(fn ($k) => ['title' => $k->name, 'url' => route('knowledge.show', $k->id)]),
        ]);
    }

    /** First steps for admins until they finish or hide the list. */
    protected function onboarding(Request $request): ?array
    {
        $user = $request->user();
        $team = $user->currentTeam;
        if (! $user->isTeamAdmin() || $team->setting('onboarding_dismissed')) {
            return null;
        }
        $steps = [
            ['key' => 'ai', 'done' => Provider::exists(), 'url' => route('admin.setup')],
            ['key' => 'files', 'done' => KnowledgeBase::whereNull('conversation_id')->exists(), 'url' => route('knowledge.index')],
            ['key' => 'assistant', 'done' => Assistant::exists(), 'url' => route('assistants.index')],
            ['key' => 'team', 'done' => $team->users()->count() > 1 || TeamInvite::exists(), 'url' => route('admin.users.index')],
        ];

        return collect($steps)->every('done') ? null : ['steps' => $steps];
    }

    public function dismissOnboarding(Request $request)
    {
        abort_unless($request->user()->isTeamAdmin(), 403);
        $team = $request->user()->currentTeam;
        $team->update(['settings' => array_replace_recursive($team->settings ?? [], ['onboarding_dismissed' => true])]);

        return back();
    }

    protected function own(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
    }
}
