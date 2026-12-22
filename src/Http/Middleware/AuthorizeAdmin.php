<?php

namespace Laracord\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laracord\Laracord;

class AuthorizeAdmin
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(protected Laracord $bot)
    {
        //
    }

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $user = $request->user()) {
            throw new AuthenticationException;
        }

        abort_unless($this->bot->isAdmin($user->discord_id), 403);

        return $next($request);
    }
}
