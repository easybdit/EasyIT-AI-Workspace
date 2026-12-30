<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * easybdit/laraveleasyai ships its own demo chat UI at /ai-chat. EasyIT AI Workspace
 * has its own interface, so those routes are switched off here to keep the
 * attack surface small and the branding consistent.
 */
class BlockPackageUi
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('ai-chat') || $request->is('ai-chat/*')) {
            abort(404);
        }

        return $next($request);
    }
}
