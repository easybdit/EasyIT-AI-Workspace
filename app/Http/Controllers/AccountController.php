<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('Account/Edit', [
            'tokens' => ApiToken::where('user_id', $request->user()->id)->latest()->get(['id', 'name', 'last_four', 'last_used_at', 'created_at']),
            'apiBase' => url('/api/v1'),
        ]);
    }

    public function locale(Request $request)
    {
        $data = $request->validate(['locale' => ['required', Rule::in(array_keys(config('easywebui.locales')))]]);
        $request->user()->update($data);

        return back();
    }

    public function switchTeam(Request $request)
    {
        $data = $request->validate(['team_id' => ['required', 'integer']]);
        abort_unless($request->user()->teams()->where('teams.id', $data['team_id'])->exists(), 403);
        $request->user()->forceFill(['current_team_id' => $data['team_id']])->save();

        return redirect()->route('chat.index');
    }

    public function createToken(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        [, $plain] = ApiToken::issue($request->user(), $data['name']);
        AuditLog::record('api_token.created', $data['name']);

        return back()->with('token', $plain);
    }

    public function deleteToken(Request $request, ApiToken $apiToken)
    {
        abort_unless($apiToken->user_id === $request->user()->id, 404);
        AuditLog::record('api_token.deleted', $apiToken->name);
        $apiToken->delete();

        return back();
    }

    /** Download all of the user's chats as JSON (data export). */
    public function exportData(Request $request)
    {
        $data = Conversation::with('messages:id,conversation_id,role,content,created_at')
            ->where('user_id', $request->user()->id)->get(['id', 'title', 'created_at']);

        return response()->json(['user' => $request->user()->only(['name', 'email']), 'conversations' => $data], 200, [
            'Content-Disposition' => 'attachment; filename="my-chats.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function deleteChats(Request $request)
    {
        Conversation::where('user_id', $request->user()->id)->delete();
        AuditLog::record('chats.deleted_all');

        return back()->with('success', 'All your chats were deleted.');
    }
}
