<?php

namespace App\Http\Middleware;

use App\Support\Teams;
use Closure;
use Illuminate\Http\Request;

/** Makes sure a signed-in user always has a current team they belong to. */
class EnsureTeam
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user) {
            $user->loadMissing('teams');
            if (! $user->current_team_id || ! $user->teams->contains('id', $user->current_team_id)) {
                $team = $user->teams->first() ?? Teams::createFor($user);
                $user->forceFill(['current_team_id' => $team->id])->save();
                $user->load('teams');
            }
            if ($user->locale && array_key_exists($user->locale, config('workspace.locales'))) {
                app()->setLocale($user->locale);
            }
            // People waiting for an admin's approval see only the waiting page.
            if ($user->roleIn() === 'pending' && ! $request->routeIs('logout', 'join', 'pending', 'account.locale')) {
                abort_if($request->expectsJson(), 403, 'Your account is waiting for an admin to approve it.');

                return redirect()->route('pending');
            }
        }

        return $next($request);
    }
}
