<?php

namespace Laracord\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Foundation\Console\ConsoleMakeCommand as FoundationConsoleMakeCommand;
use Laracord\Console\Commands\Concerns\ResolvesNamespace;

class MakeCommandMiddlewareCommand extends FoundationConsoleMakeCommand
{
    use ResolvesNamespace;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'make:command-middleware
                            {name : The name of the command middleware}
                            {--f|force : Create the class even if the command middleware already exists}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Create a new command middleware';

    /**
     * {@inheritdoc}
     */
    protected $type = 'Command middleware';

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
    protected function replaceClass($stub, $name): string
    {
        return GeneratorCommand::replaceClass($stub, $name);
    }

    /**
     * {@inheritdoc}
     */
    protected function getStub(): string
    {
        $relativePath = '/stubs/command-middleware.stub';

        return file_exists($customPath = $this->laravel->basePath(trim($relativePath, '/')))
            ? $customPath
            : __DIR__.$relativePath;
    }

    /**
     * {@inheritdoc}
     */
    protected function getDefaultNamespace($rootNamespace): string
    {
        return $this->resolveNamespace($rootNamespace, 'Commands\Middleware');
    }
}
