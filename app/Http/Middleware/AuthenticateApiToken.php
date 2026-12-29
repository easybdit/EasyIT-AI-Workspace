<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::withoutGlobalScopes()->with('user')->where('token_hash', hash('sha256', $plain))->first() : null;
        if (! $token || ! $token->user) {
            return response()->json(['error' => ['message' => 'Invalid API key.', 'type' => 'invalid_request_error']], 401);
        }
        $user = $token->user;
        $user->forceFill(['current_team_id' => $token->team_id]);
        Auth::setUser($user);
        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        return $next($request);
    }
}
