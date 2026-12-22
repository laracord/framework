<?php

namespace Laracord\Tests\Fixtures\SlashCommands\Tickets;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Laracord\Commands\Subcommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class CloseTicket extends Subcommand
{
    use HasProperties;

    /**
     * The subcommand name.
     *
     * @var string
     */
    protected $name = 'close';

    /**
     * The subcommand description.
     *
     * @var string|null
     */
    protected $description = 'Close a ticket.';

    /**
     * The subcommand options.
     *
     * @var array
     */
    protected $options = [
        [
            'name' => 'id',
            'description' => 'The ID of the ticket.',
            'type' => Option::INTEGER,
        ],
    ];

    /**
     * Handle the subcommand.
     */
    public function handle(Interaction $interaction): void
    {
        $this->handled[] = $this->value('id');
    }
}
