<?php

namespace Laracord\Tests\Fixtures;

use Closure;
use Laracord\Commands\Middleware\Context;
use Laracord\Commands\Middleware\Middleware;

class BlockMiddleware implements Middleware
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(protected string $user = '2')
    {
        //
    }

    /**
     * Block the command for the user.
     */
    public function handle(Context $context, Closure $next)
    {
        return $context->getUser()->id === $this->user
            ? null
            : $next($context);
    }
}
