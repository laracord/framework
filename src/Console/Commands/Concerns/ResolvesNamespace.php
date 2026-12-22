<?php

namespace Laracord\Console\Commands\Concerns;

use Laracord\Application;

trait ResolvesNamespace
{
    /**
     * Resolve the namespace of a bot class.
     */
    protected function resolveNamespace(string $rootNamespace, string $namespace): string
    {
        return $this->laravel instanceof Application
            ? "{$rootNamespace}\\{$namespace}"
            : "{$rootNamespace}\\Discord\\{$namespace}";
    }
}
