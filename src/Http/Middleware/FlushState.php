<?php

namespace Laracord\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

class FlushState
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(protected Application $app)
    {
        //
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $this->app->forgetScopedInstances();

        Facade::clearResolvedInstances();

        if ($this->app->resolved('auth')) {
            $this->app->make('auth')->forgetGuards();
            $this->app->forgetInstance('auth.driver');
        }

        if ($this->app->resolved('cookie')) {
            $this->app->make('cookie')->flushQueuedCookies();
        }

        if ($this->app->resolved('session')) {
            with($this->app->make('session'), function ($session) {
                $session->flush();
                $session->regenerate();
            });
        }

        if ($this->app->resolved('livewire')) {
            $this->app->make('livewire')->flushState();
        }

        $redirector = $this->app->make('redirect');

        try {
            return $next($request);
        } finally {
            $this->app->instance('redirect', $redirector);
        }
    }
}
