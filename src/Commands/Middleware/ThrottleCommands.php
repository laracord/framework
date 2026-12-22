<?php

namespace Laracord\Commands\Middleware;

use Closure;
use Illuminate\Support\Facades\RateLimiter;
use Laracord\Discord\Facades\Message;

class ThrottleCommands implements Middleware
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(protected int $maxAttempts = 60, protected int $decayMinutes = 1)
    {
        //
    }

    /**
     * Handle the command.
     *
     * @return mixed
     */
    public function handle(Context $context, Closure $next)
    {
        $key = $this->resolveRequestSignature($context);

        if (RateLimiter::tooManyAttempts($key, $this->maxAttempts)) {
            Message::content('You are being rate limited. Please try again later.')
                ->error()
                ->reply($context->source, ephemeral: true);

            return;
        }

        RateLimiter::hit($key, $this->decayMinutes * 60);

        return $next($context);
    }

    /**
     * Resolve the unique request signature for the rate limiter.
     */
    protected function resolveRequestSignature(Context $context): string
    {
        return sha1($context->getUser()->id.'|'.$context->getGuildId().'|'.class_basename($context->command ?? $context->source));
    }
}
