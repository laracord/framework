<?php

namespace Laracord\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Foundation\Console\ConsoleMakeCommand as FoundationConsoleMakeCommand;
use Illuminate\Support\Str;

class PromptMakeCommand extends FoundationConsoleMakeCommand
{
    /**
     * {@inheritdoc}
     */
    protected $signature = 'make:prompt
                            {name : The name of the console prompt}
                            {--f|force : Create the class even if the console prompt already exists}
                            {--command= : The name that will be used to invoke the prompt}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Create a new console prompt';

    /**
     * {@inheritdoc}
     */
    protected $type = 'Console prompt';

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
        $command = $this->option('command') ?: Str::of($name)->classBasename()->beforeLast('Prompt')->kebab()->toString();

        return str_replace('dummy:command', $command, GeneratorCommand::replaceClass($stub, $name));
    }

    /**
     * {@inheritdoc}
     */
    protected function getStub(): string
    {
        $relativePath = '/stubs/prompt.stub';

        return file_exists($customPath = $this->laravel->basePath(trim($relativePath, '/')))
            ? $customPath
            : __DIR__.$relativePath;
    }

    /**
     * {@inheritdoc}
     */
    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\Console\Prompts';
    }
}
