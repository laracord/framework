<?php

namespace Laracord\Tests\Fixtures\SlashCommands;

use Laracord\Commands\SlashCommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\ManageTickets;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\OpenTicket;

class TicketCommand extends SlashCommand
{
    use HasProperties;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'ticket';

    /**
     * The command description.
     *
     * @var string|null
     */
    protected $description = 'Manage your tickets.';

    /**
     * The subcommands of the command.
     *
     * @var array
     */
    protected $subcommands = [
        OpenTicket::class,
        ManageTickets::class,
    ];
}
