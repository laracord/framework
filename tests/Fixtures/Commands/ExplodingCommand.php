<?php

namespace Laracord\Tests\Fixtures\Commands;

use Error;
use Laracord\Commands\Command;

class ExplodingCommand extends Command
{
    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'explode';

    /**
     * Handle the command.
     */
    public function handle(): void
    {
        throw new Error('Command exploded');
    }
}
