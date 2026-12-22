<?php

namespace Laracord\Console\Commands;

use Illuminate\Foundation\Console\TestMakeCommand as BaseTestMakeCommand;

class TestMakeCommand extends BaseTestMakeCommand
{
    /**
     * {@inheritdoc}
     */
    protected function resolveStubPath($stub): string
    {
        return file_exists($this->laravel->basePath($stub)) || ! file_exists(__DIR__.$stub)
            ? parent::resolveStubPath($stub)
            : __DIR__.$stub;
    }
}
