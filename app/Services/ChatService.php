<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Provider;
use App\Models\Team;
use App\Models\User;
use App\Services\Rag\RagService;
use App\Services\Tools\ToolRegistry;
use App\Support\ErrorExplainer;
use EasyAI\LaravelAI\Contracts\AIResponseInterface;
use EasyAI\LaravelAI\Support\MessageFormatter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * One chat turn: limits, RAG context, tools, streaming, saving and usage.
 * $emit receives events: ['type' => 'token'|'thinking'|'tool'|'approval'|'citations'|'done'|'error', ...].
 */
class ChatService
{
    public function __construct(
        protected ProviderFactory $factory,
        protected RagService $rag,
        protected ToolRegistry $tools,
        protected SpendGuard $guard,
        protected UsageService $usage,
    ) {}

    public function resolveProvider(Conversation $conversation, Team $team): array
    {
        $assistant = $conversation->assistant;
        $provider = $conversation->provider
            ?? $assistant?->provider
            ?? Provider::where('enabled', true)->orderBy('id')->first();
        if (! $provider || ! $provider->enabled) {
            throw new RuntimeException('No AI provider is set up yet. An admin can add one under Admin > Providers.');
        }
        $model = $conversation->model ?: $assistant?->model ?: $provider->default_model;

        return [$provider, $model];
    }

    public function history(Conversation $conversation, int $limit = 30): array
    {
        return $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->where('status', 'done')
            ->reorder()->latest('id')->take($limit)->get()->reverse()
            ->map(fn (Message $m) => ['role' => $m->role, 'content' => $this->contentWithImages($m)])
            ->values()->all();
    }

    /** Images attached to a user message go to the model as image blocks (vision models only). */
    protected function contentWithImages(Message $m): string|array
    {
        $images = collect($m->attachments ?? [])->where('type', 'image')
            ->map(function ($a) {
                $disk = Storage::disk(config('workspace.files_disk'));

                return $disk->exists($a['path']) ? ['mime' => $a['mime'], 'data' => base64_encode($disk->get($a['path']))] : null;
            })->filter()->values()->all();

        return $images ? MessageFormatter::withImages($m->content, $images) : $m->content;
    }

    public function reply(Conversation $conversation, User $user, callable $emit): ?Message
    {
        $team = $user->currentTeam;
        $check = $this->guard->check($team, $user);
        $fallback = false;
        if (! $check['allowed']) {
            if (! $team->setting('limits.fallback_provider_id')) {
                $emit(['type' => 'error', 'message' => $check['reason'] === 'team_limit'
                    ? 'Your team has reached its monthly AI spend limit. An admin can raise it.'
                    : 'You have reached your monthly AI spend limit. An admin can raise it.']);

                return null;
            }
            $fallback = true;
        }

        try {
            [$provider, $model] = $this->resolveProvider($conversation, $team);
            if ($fallback) {
                $provider = Provider::findOrFail($team->setting('limits.fallback_provider_id'));
                $model = $team->setting('limits.fallback_model') ?: $provider->default_model;
                $emit(['type' => 'notice', 'message' => "Spend limit reached, so this reply uses {$model}."]);
            }
        } catch (Throwable $e) {
            $emit(['type' => 'error', 'message' => $e->getMessage()]);

            return null;
        }

        if (! $fallback && ! $user->canUseModel($provider->id, $model)) {
            $emit(['type' => 'error', 'message' => "You don't have access to the model {$model}. Pick another model or ask an admin."]);

            return null;
        }

        $assistant = $conversation->assistant;
        $messages = $this->history($conversation);
        $lastUser = collect($messages)->last(fn ($m) => $m['role'] === 'user')['content'] ?? '';
        $question = is_array($lastUser) ? collect($lastUser)->where('type', 'text')->pluck('text')->implode(' ') : $lastUser;

        $system = trim(($assistant?->instructions ?? '')."\n\nToday is ".now()->toFormattedDateString().'. Reply in the language the user writes in.');
        $citations = [];
        $kbIds = $this->tools->knowledgeBaseIds($conversation, $assistant);
        if ($kbIds && ! in_array('knowledge_search', $assistant?->tools ?? [], true)) {
            try {
                $citations = $this->rag->search($kbIds, $question, (int) config('workspace.rag.top_k', 5));
                if ($citations) {
                    $system .= "\n\n".$this->rag->contextBlock($citations);
                    $emit(['type' => 'citations', 'citations' => $this->publicCitations($citations)]);
                }
            } catch (Throwable $e) {
                $emit(['type' => 'notice', 'message' => 'Searching your files failed: '.$e->getMessage()]);
            }
        }

        $message = $conversation->messages()->create([
            'role' => 'assistant', 'content' => '', 'model' => $model, 'status' => 'streaming',
        ]);

        $buffer = '';
        $toolLog = [];
        try {
            $driver = $this->factory->make($provider, $model)->systemPrompt($system);
            $tools = $this->tools->forConversation($conversation, $assistant);
            $onChunk = function (string $chunk, string $type = 'content') use (&$buffer, $emit) {
                if ($type === 'thinking') {
                    $emit(['type' => 'thinking', 'text' => $chunk]);

                    return;
                }
                $buffer .= $chunk;
                $emit(['type' => 'token', 'text' => $chunk]);
            };

            if ($tools) {
                $response = $driver->tools($tools)->run(
                    $messages,
                    (int) config('workspace.agent.max_steps', 6),
                    function ($call, $result) use (&$toolLog, $emit) {
                        $name = $call->name ?? ($call['name'] ?? 'tool');
                        $toolLog[] = ['name' => $name, 'arguments' => $call->arguments ?? null];
                        $emit(['type' => 'tool', 'name' => $name]);
                    },
                    $onChunk,
                    fn (AIResponseInterface $step) => $this->usage->record($team->id, $user->id, $step),
                );
            } else {
                $response = $driver->stream($messages, $onChunk);
                $this->usage->record($team->id, $user->id, $response);
            }

            if ($buffer === '' && $response->getContent() !== '') {
                $buffer = $response->getContent();
                $emit(['type' => 'token', 'text' => $buffer]);
            }

            foreach ($this->tools->pendingApprovals as $pending) {
                $emit(['type' => 'approval'] + $pending);
            }

            $storeText = (bool) $team->setting('privacy.store_message_text', true);
            $message->update([
                'content' => $storeText ? $buffer : '[not stored: privacy setting]',
                'status' => 'done',
                'prompt_tokens' => $response->getPromptTokens(),
                'completion_tokens' => $response->getCompletionTokens(),
                'cost_usd' => $this->usage->cost($response),
                'citations' => $citations ? $this->publicCitations($citations) : null,
                'tool_calls' => $toolLog ?: ($this->tools->pendingApprovals ? ['pending' => $this->tools->pendingApprovals] : null),
            ]);
            $conversation->touch();
            $emit(['type' => 'done', 'message_id' => $message->id, 'usage' => [
                'prompt_tokens' => $response->getPromptTokens(),
                'completion_tokens' => $response->getCompletionTokens(),
            ]]);
        } catch (Throwable $e) {
            report($e);
            $message->update(['content' => $buffer, 'status' => 'error']);
            // Ollama moved (for example the app now runs in Docker): remember the address that
            // answers, so sending the message again works.
            if ($provider?->driver === 'ollama' && OllamaService::isUnreachable($e)
                && ($other = app(OllamaService::class)->findAnother($provider->url))) {
                $provider->update(['url' => $other]);
                $emit(['type' => 'error', 'message' => 'Ollama was found at a new address. Send your message again.', 'action' => null]);

                return $message->fresh();
            }
            $explained = ErrorExplainer::explain($e, $provider, $model, $user->isTeamAdmin());
            $emit(['type' => 'error', 'message' => $explained['message'], 'action' => $explained['action']]);
        }

        return $message->fresh();
    }

    public function publicCitations(array $citations): array
    {
        return array_map(fn ($c) => [
            'n' => $c['n'], 'document' => $c['document'], 'document_id' => $c['document_id'],
            'page' => $c['page'], 'excerpt' => mb_substr($c['content'], 0, 300),
        ], $citations);
    }

    public function suggestTitle(Conversation $conversation, string $firstMessage): void
    {
        $title = trim(preg_replace('/\s+/u', ' ', mb_substr($firstMessage, 0, 60)));
        $conversation->update(['title' => $title !== '' ? $title : 'New chat']);
    }
}
