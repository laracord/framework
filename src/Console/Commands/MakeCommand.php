<?php

namespace Laracord\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Laracord\Application;
use Laracord\Console\Commands\Concerns\ResolvesNamespace;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class MakeCommand extends GeneratorCommand
{
    use ResolvesNamespace;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'make:command';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Create a new Discord command';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Discord command';

    /**
     * Create a new command instance.
     */
    public function __construct(Filesystem $files, ApplicationContract $app)
    {
        if (! $app instanceof Application) {
            $this->name = 'make:discord-command';
        }

        parent::__construct($files);
    }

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
        $customPath = $this->laravel->basePath('stubs/'.Str::after($this->getName(), 'make:').'.stub');

        return file_exists($customPath)
            ? $customPath
            : __DIR__.'/stubs/command.stub';
    }

    /**
     * Get the default namespace for the class.
     *
     * @param  string  $rootNamespace
     * @return string
     */
    protected function getDefaultNamespace($rootNamespace)
    {
        return $this->resolveNamespace($rootNamespace, 'Commands');
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getArguments()
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of the command'],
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
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the Discord command already exists'],
            ['command', null, InputOption::VALUE_OPTIONAL, 'The Discord command that will be used to invoke the class'],
        ];
    }
}
