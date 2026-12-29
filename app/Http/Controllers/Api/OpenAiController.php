<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Provider;
use App\Services\ProviderFactory;
use App\Services\SpendGuard;
use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * OpenAI-compatible endpoints, so editors, scripts and other apps can use the
 * team's models with one API key. Model ids look like "<provider id>:<model>".
 */
class OpenAiController extends Controller
{
    public function models(Request $request)
    {
        $data = [];
        foreach (Provider::where('enabled', true)->get() as $p) {
            foreach ($p->modelList() as $m) {
                if (! $request->user()->canUseModel($p->id, $m)) {
                    continue;
                }
                $data[] = ['id' => "{$p->id}:{$m}", 'object' => 'model', 'owned_by' => $p->name, 'created' => $p->created_at?->timestamp];
            }
        }

        return response()->json(['object' => 'list', 'data' => $data]);
    }

    public function chat(Request $request, ProviderFactory $factory, SpendGuard $guard, UsageService $usage)
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:250'],
            'messages' => ['required', 'array', 'min:1'],
            'messages.*.role' => ['required', 'in:system,user,assistant'],
            'messages.*.content' => ['required'],
            'stream' => ['sometimes', 'boolean'],
            'temperature' => ['sometimes', 'numeric', 'between:0,2'],
            'max_tokens' => ['sometimes', 'integer', 'min:1', 'max:200000'],
        ]);
        $user = $request->user();
        $team = $user->currentTeam;
        if (! $user->canChat()) {
            return $this->error('Your role cannot use chat.', 403);
        }
        $check = $guard->check($team, $user);
        if (! $check['allowed']) {
            return $this->error('Monthly spend limit reached.', 429, 'insufficient_quota');
        }

        [$providerId, $model] = array_pad(explode(':', $data['model'], 2), 2, null);
        $provider = ctype_digit((string) $providerId) ? Provider::where('enabled', true)->find((int) $providerId) : null;
        if (! $provider || ! $model) {
            return $this->error("Unknown model {$data['model']}. Call GET /v1/models for the list.", 404, 'model_not_found');
        }

        if (! $user->canUseModel($provider->id, $model)) {
            return $this->error("You don't have access to {$data['model']}.", 403, 'permission_denied');
        }

        $system = collect($data['messages'])->where('role', 'system')->pluck('content')->implode("\n\n");
        $messages = collect($data['messages'])->where('role', '!=', 'system')
            ->map(fn ($m) => ['role' => $m['role'], 'content' => is_string($m['content']) ? $m['content'] : collect($m['content'])->where('type', 'text')->pluck('text')->implode("\n")])
            ->values()->all();

        $driver = $factory->make($provider, $model);
        if ($system !== '') {
            $driver->systemPrompt($system);
        }
        if (isset($data['temperature'])) {
            $driver->temperature((float) $data['temperature']);
        }
        if (isset($data['max_tokens'])) {
            $driver->maxTokens((int) $data['max_tokens']);
        }

        $id = 'chatcmpl-' . Str::random(24);
        $created = time();

        if (! empty($data['stream'])) {
            return response()->stream(function () use ($driver, $messages, $id, $created, $data, $usage, $team, $user) {
                $send = function (array $payload) {
                    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                };
                try {
                    $response = $driver->stream($messages, function (string $chunk, string $type = 'content') use ($send, $id, $created, $data) {
                        if ($type !== 'content') {
                            return;
                        }
                        $send(['id' => $id, 'object' => 'chat.completion.chunk', 'created' => $created, 'model' => $data['model'],
                            'choices' => [['index' => 0, 'delta' => ['content' => $chunk], 'finish_reason' => null]]]);
                    });
                    $usage->record($team->id, $user->id, $response, 'api');
                    $send(['id' => $id, 'object' => 'chat.completion.chunk', 'created' => $created, 'model' => $data['model'],
                        'choices' => [['index' => 0, 'delta' => (object) [], 'finish_reason' => 'stop']]]);
                } catch (Throwable $e) {
                    report($e);
                    $send(['error' => ['message' => 'The provider returned an error.', 'type' => 'provider_error']]);
                }
                echo "data: [DONE]\n\n";
                flush();
            }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
        }

        try {
            $response = $driver->chat($messages);
        } catch (Throwable $e) {
            report($e);

            return $this->error('The provider returned an error: ' . mb_substr($e->getMessage(), 0, 300), 502, 'provider_error');
        }
        $usage->record($team->id, $user->id, $response, 'api');

        return response()->json([
            'id' => $id,
            'object' => 'chat.completion',
            'created' => $created,
            'model' => $data['model'],
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $response->getContent()], 'finish_reason' => 'stop']],
            'usage' => [
                'prompt_tokens' => $response->getPromptTokens(),
                'completion_tokens' => $response->getCompletionTokens(),
                'total_tokens' => $response->getTotalTokens(),
            ],
        ]);
    }

    protected function error(string $message, int $status, string $type = 'invalid_request_error')
    {
        return response()->json(['error' => ['message' => $message, 'type' => $type]], $status);
    }
}
