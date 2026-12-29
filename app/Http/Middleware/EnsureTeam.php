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
            if ($user->locale && array_key_exists($user->locale, config('easywebui.locales'))) {
                app()->setLocale($user->locale);
            }
        }

        return $next($request);
    }
}
