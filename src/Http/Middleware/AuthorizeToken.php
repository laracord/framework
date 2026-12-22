<?php

namespace Laracord\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthorizeToken
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken() ?? $request->input('token');

        if (! $token || ! is_string($token)) {
            return response()->json(['message' => 'You must specify a token.'], 401);
        }

        $token = PersonalAccessToken::findToken($token);

        if (! $token?->tokenable || ! $token->can('http') || $token->expires_at?->isPast()) {
            return response()->json(['message' => 'You are not authorized.'], 403);
        }

        $request->setUserResolver(static fn () => $token->tokenable);

        return $next($request);
    }
}
