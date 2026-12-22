<?php

namespace Laracord\Console;

use LaravelZero\Framework\Kernel as BaseKernel;
use Psr\Log\NullLogger;
use Throwable;

class Kernel extends BaseKernel
{
    /**
     * Handle an incoming console command.
     */
    public function handle($input, $output = null)
    {
        $this->app->singletonIf('log', NullLogger::class);

        try {
            return parent::handle($input, $output);
        } catch (Throwable $e) {
            $this->reportException($e);
            $this->renderException($output, $e);

            return 1;
        }
    }
}
