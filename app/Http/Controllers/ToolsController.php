<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Prompt;
use App\Models\Provider;
use App\Services\ChatImporter;
use App\Services\ProviderFactory;
use App\Services\SpendGuard;
use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/** Compare models, the prompt library and chat import. */
class ToolsController extends Controller
{
    public function compare(Request $request)
    {
        $allowed = $request->user()->allowedModels();

        return Inertia::render('Compare', [
            'models' => Provider::where('enabled', true)->get()->flatMap(fn ($p) => collect($p->modelList())
                ->filter(fn ($m) => $allowed === null || in_array("{$p->id}:{$m}", $allowed, true))
                ->map(fn ($m) => ['key' => "{$p->id}:{$m}", 'label' => "{$p->name} · {$m}"]))->values(),
        ]);
    }

    public function compareStream(Request $request, ProviderFactory $factory, SpendGuard $guard, UsageService $usage)
    {
        abort_unless($request->user()->canChat(), 403);
        $data = $request->validate(['model' => ['required', 'string'], 'prompt' => ['required', 'string', 'max:20000']]);
        [$pid, $model] = array_pad(explode(':', $data['model'], 2), 2, null);
        $provider = Provider::where('enabled', true)->findOrFail((int) $pid);
        abort_unless($request->user()->canUseModel($provider->id, $model), 403);
        $user = $request->user();
        $team = $user->currentTeam;

        return response()->stream(function () use ($factory, $provider, $model, $data, $guard, $usage, $team, $user) {
            $emit = function (array $e) {
                echo 'data: ' . json_encode($e, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            if (! $guard->check($team, $user)['allowed']) {
                $emit(['type' => 'error', 'message' => 'Monthly spend limit reached.']);

                return;
            }
            $start = microtime(true);
            try {
                $res = $factory->make($provider, $model)->stream([['role' => 'user', 'content' => $data['prompt']]], function ($chunk, $type = 'content') use ($emit) {
                    if ($type === 'content') {
                        $emit(['type' => 'token', 'text' => $chunk]);
                    }
                });
                $usage->record($team->id, $user->id, $res, 'compare');
                $emit(['type' => 'done', 'seconds' => round(microtime(true) - $start, 1), 'tokens' => $res->getCompletionTokens(), 'cost' => $usage->cost($res)]);
            } catch (Throwable $e) {
                $emit(['type' => 'error', 'message' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    public function prompts(Request $request)
    {
        return Inertia::render('Prompts', [
            'prompts' => Prompt::where(fn ($q) => $q->where('visibility', 'team')->orWhere('user_id', $request->user()->id))->orderBy('command')->get(),
        ]);
    }

    public function savePrompt(Request $request, ?Prompt $prompt = null)
    {
        if ($prompt?->exists) {
            abort_unless($prompt->user_id === $request->user()->id || $request->user()->isTeamAdmin(), 403);
        }
        $data = $request->validate([
            'command' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN_-]+$/u'],
            'title' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:20000'],
            'visibility' => ['required', Rule::in(['team', 'private'])],
        ]);
        $prompt?->exists ? $prompt->update($data) : Prompt::create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Prompt saved.');
    }

    public function deletePrompt(Request $request, Prompt $prompt)
    {
        abort_unless($prompt->user_id === $request->user()->id || $request->user()->isTeamAdmin(), 403);
        $prompt->delete();

        return back();
    }

    public function import(Request $request, ChatImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'max:51200', 'extensions:json']]);
        try {
            $count = $importer->import($request->user(), file_get_contents($request->file('file')->getRealPath()));
        } catch (Throwable $e) {
            return back()->with('error', 'Import failed: ' . $e->getMessage());
        }
        AuditLog::record('chats.imported', null, ['count' => $count]);

        return redirect()->route('chat.index')->with('success', "{$count} chats imported into the Imported folder.");
    }
}
