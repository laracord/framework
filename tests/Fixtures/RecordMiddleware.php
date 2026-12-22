<?php

namespace Laracord\Tests\Fixtures;

use Closure;
use Laracord\Commands\Middleware\Context;
use Laracord\Commands\Middleware\Middleware;

class RecordMiddleware implements Middleware
{
    /**
     * The recorded commands.
     */
    public array $recorded = [];

    /**
     * Record the command.
     */
    public function handle(Context $context, Closure $next)
    {
        $this->recorded[] = $context->command->getSignature();

        return $next($context);
    }
}
