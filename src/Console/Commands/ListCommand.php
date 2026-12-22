<?php

namespace Laracord\Console\Commands;

use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Command\ListCommand as BaseListCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ListCommand extends BaseListCommand
{
    /**
     * The Laravel commands to display.
     */
    protected array $commands = [
        'cache:clear',
        'db:seed',
        'key:generate',
        'list',
        'make:controller',
        'make:factory',
        'make:job',
        'make:middleware',
        'make:migration',
        'make:model',
        'make:provider',
        'make:seeder',
        'make:test',
        'migrate',
        'migrate:fresh',
        'migrate:rollback',
        'migrate:status',
        'queue:work',
        'route:list',
        'schedule:list',
        'schedule:work',
    ];

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        parent::configure();

        $this->addOption('all', 'a', InputOption::VALUE_NONE, 'Include every Laravel command');
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (! $input->getOption('all') && ! $input->getArgument('namespace')) {
            $this->hideCommands();
        }

        return parent::execute($input, $output);
    }

    /**
     * Hide the Laravel commands that are rarely used by bots.
     */
    protected function hideCommands(): void
    {
        foreach ($this->getApplication()->all() as $name => $command) {
            if ($this->shouldHide($name, $command)) {
                $this->getApplication()->add($this->resolve($command)->setHidden());
            }
        }
    }

    /**
     * Determine if the command should be hidden.
     */
    protected function shouldHide(string $name, Command $command): bool
    {
        if (defined('LARACORD_BINARY') && Str::is(['make:*', 'test'], $name)) {
            return true;
        }

        return ! in_array($name, $this->commands)
            && Str::startsWith($this->resolve($command)::class, ['Illuminate\\', 'Laravel\\Sanctum\\', 'Symfony\\']);
    }

    /**
     * Resolve the command instance.
     */
    protected function resolve(Command $command): Command
    {
        return $command instanceof LazyCommand
            ? $command->getCommand()
            : $command;
    }
}
