<?php

namespace Laracord\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Laracord\Console\Commands\Concerns\ResolvesNamespace;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class MakeSlashCommand extends GeneratorCommand
{
    use ResolvesNamespace;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'make:slash-command';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Create a new Discord slash command';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Discord slash command';

    /**
     * Replace the class name for the given stub.
     *
     * @param  string  $stub
     * @param  string  $name
     * @return string
     */
    protected function replaceClass($stub, $name)
    {
        $stub = parent::replaceClass($stub, $name);

        $command = $this->option('command') ?: Str::of($name)->classBasename()->kebab()->value();

        $title = Str::of($command)->replace('-', ' ')->apa();

        $stub = str_replace(['dummy:command', '{{ command }}', '{{ title }}'], [$command, $command, $title], $stub);

        return $stub;
    }

    /**
     * Get the stub file for the generator.
     *
     * @return string
     */
    protected function getStub()
    {
        $relativePath = $this->option('subcommand')
            ? '/stubs/subcommand.stub'
            : '/stubs/slash-command.stub';

        return file_exists($customPath = $this->laravel->basePath(trim($relativePath, '/')))
            ? $customPath
            : __DIR__.$relativePath;
    }

    /**
     * Get the default namespace for the class.
     *
     * @param  string  $rootNamespace
     * @return string
     */
    protected function getDefaultNamespace($rootNamespace)
    {
        return $this->resolveNamespace($rootNamespace, 'SlashCommands');
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getArguments()
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of the slash command'],
        ];
    }

    /**
     * Get the console command options.
     *
     * @return array
     */
    protected function getOptions()
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the Discord slash command already exists'],
            ['command', null, InputOption::VALUE_OPTIONAL, 'The Discord slash command that will be used to invoke the class'],
            ['subcommand', 's', InputOption::VALUE_NONE, 'Create a subcommand instead of a slash command'],
        ];
    }
}
