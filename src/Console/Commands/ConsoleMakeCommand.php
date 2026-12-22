<?php

namespace Laracord\Console\Commands;

use Illuminate\Foundation\Console\ConsoleMakeCommand as FoundationConsoleMakeCommand;

class ConsoleMakeCommand extends FoundationConsoleMakeCommand
{
    /**
     * {@inheritdoc}
     */
    protected $signature = 'make:console-command
                            {name : The name of the console command}
                            {--f|force : Create the class even if the console command already exists}
                            {--command= : The terminal command that will be used to invoke the class}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Create a new console command';

    /**
     * {@inheritdoc}
     */
    protected function getNameInput(): string
    {
        return ucfirst(parent::getNameInput());
    }

    /**
     * {@inheritdoc}
     */
    protected function getStub(): string
    {
        $relativePath = '/stubs/console.stub';

        return file_exists($customPath = $this->laravel->basePath(trim($relativePath, '/')))
            ? $customPath
            : __DIR__.$relativePath;
    }

    /**
     * {@inheritdoc}
     */
    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\Console\Commands';
    }
}
