<?php

namespace App\Http\Middleware;

use App\Support\Teams;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Makes sure a signed-in user always has a current team they belong to. */
class EnsureTeam
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user) {
            $user->loadMissing('teams');
            if (! $user->current_team_id || ! $user->teams->contains('id', $user->current_team_id)) {
                $team = $user->teams->first();
                if (! $team) {
                    // Self-hosted: someone with no team was removed from the organisation.
                    // They must not get a new team of their own (an owner role there would
                    // open install-wide pages such as backups). An invite link still works.
                    if (config('workspace.mode') === 'selfhosted' && ! $user->is_super_admin) {
                        if ($request->routeIs('join', 'logout')) {
                            return $next($request);
                        }

                        return $this->noAccess($request);
                    }
                    $team = Teams::createFor($user);
                }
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

    protected function noAccess(Request $request)
    {
        $message = 'You no longer have access to this workspace. Ask an admin for a new invite link.';
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        abort_if($request->expectsJson(), 403, $message);

        return redirect()->route('login')->with('error', $message);
    }
}
