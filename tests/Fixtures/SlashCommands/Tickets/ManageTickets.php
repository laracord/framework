<?php

namespace Laracord\Tests\Fixtures\SlashCommands\Tickets;

use Laracord\Commands\Subcommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class ManageTickets extends Subcommand
{
    use HasProperties;

    /**
     * The subcommand name.
     *
     * @var string
     */
    protected $name = 'manage';

    /**
     * The subcommand description.
     *
     * @var string|null
     */
    protected $description = 'Manage the tickets of others.';

    /**
     * The subcommands of the group.
     *
     * @var array
     */
    protected $subcommands = [
        CloseTicket::class,
    ];
}
