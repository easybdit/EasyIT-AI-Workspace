<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTeamAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isTeamAdmin(), 403, 'Only team owners and admins can open this page.');

        return $next($request);
    }
}
