<?php

namespace Laracord\Tests\Fixtures\Commands;

use Discord\Parts\Channel\Message;
use Laracord\Commands\Command;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class EchoCommand extends Command
{
    use HasProperties;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'echo';

    /**
     * The command aliases.
     *
     * @var array
     */
    protected $aliases = ['say'];

    /**
     * The command description.
     *
     * @var string|null
     */
    protected $description = 'Echo a message.';

    /**
     * The command usage.
     *
     * @var string
     */
    protected $usage = '<message>';

    /**
     * Handle the command.
     */
    public function handle(Message $message, array $args): void
    {
        $this->handled[] = $args;
    }
}
