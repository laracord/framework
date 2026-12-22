<?php

namespace Laracord\Tests\Fixtures\SlashCommands\Tickets;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Laracord\Commands\Subcommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class OpenTicket extends Subcommand
{
    use HasProperties;

    /**
     * The subcommand name.
     *
     * @var string
     */
    protected $name = 'open';

    /**
     * The subcommand description.
     *
     * @var string|null
     */
    protected $description = 'Open a ticket.';

    /**
     * The subcommand options.
     *
     * @var array
     */
    protected $options = [
        [
            'name' => 'topic',
            'description' => 'What do you need help with?',
            'type' => Option::STRING,
            'required' => true,
        ],
    ];

    /**
     * Handle the subcommand.
     */
    public function handle(Interaction $interaction): void
    {
        $this->handled[] = $this->value('topic');

        $this
            ->message('Your ticket was opened.')
            ->button('Cancel', route: 'cancel')
            ->reply($interaction);
    }

    /**
     * Set the autocomplete choices.
     */
    public function autocomplete(): array
    {
        return [
            'topic' => ['Billing', 'Support'],
        ];
    }

    /**
     * The subcommand interaction routes.
     */
    public function interactions(): array
    {
        return [
            'cancel' => fn (Interaction $interaction) => $this->handled[] = 'cancelled',
        ];
    }
}
