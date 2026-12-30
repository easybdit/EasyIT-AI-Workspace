<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TeamInvite;
use Illuminate\Http\Request;
use Inertia\Inertia;

class JoinController extends Controller
{
    /** Opening an invite link: new people go to sign-up, signed-in people join at once. */
    public function show(Request $request, string $token)
    {
        $invite = TeamInvite::withoutGlobalScopes()->where('token', $token)->with('team')->first();
        abort_unless($invite, 404);
        $user = $request->user();
        if (! $user) {
            return redirect()->route('register', ['invite' => $token]);
        }
        if (! $invite->isUsable()) {
            return redirect()->route('chat.index')->with('error', 'This invite link has expired or was used up. Ask for a new one.');
        }
        $team = $invite->team;
        $current = $team->users()->where('users.id', $user->id)->first();
        if (! $current) {
            $team->users()->attach($user->id, ['role' => $invite->role]);
            $invite->increment('uses');
        } elseif ($current->pivot->role === 'pending') {
            $team->users()->updateExistingPivot($user->id, ['role' => $invite->role]);
            $invite->increment('uses');
        }
        $user->forceFill(['current_team_id' => $team->id])->save();
        AuditLog::withoutGlobalScopes()->create(['team_id' => $team->id, 'user_id' => $user->id, 'action' => 'member.joined', 'target' => $user->email]);

        return redirect()->route('chat.index')->with('success', "You joined {$team->name}.");
    }

    public function pending(Request $request)
    {
        if ($request->user()->roleIn() !== 'pending') {
            return redirect()->route('chat.index');
        }

        return Inertia::render('Auth/Pending', ['team' => $request->user()->currentTeam?->name]);
    }
}
