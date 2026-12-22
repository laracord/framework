<?php

namespace Laracord\Tests\Fixtures\SlashCommands;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Laracord\Commands\SlashCommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class SettingsCommand extends SlashCommand
{
    use HasProperties;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'settings';

    /**
     * The command description.
     *
     * @var string|null
     */
    protected $description = 'Change the settings.';

    /**
     * The command options.
     *
     * @var array
     */
    protected $options = [
        [
            'name' => 'owner',
            'description' => 'Set the owner.',
            'type' => Option::SUB_COMMAND,
            'options' => [
                [
                    'name' => 'user',
                    'description' => 'The new owner.',
                    'type' => Option::USER,
                    'required' => true,
                ],
                [
                    'name' => 'silent',
                    'description' => 'Whether to stay silent.',
                    'type' => Option::BOOLEAN,
                ],
            ],
        ],
    ];

    /**
     * Handle the slash command.
     */
    public function handle(Interaction $interaction): void
    {
        $owner = $interaction->data->resolved->users->get('id', $this->value('owner.user'));

        $this->handled[] = [$owner->username, $this->value('owner.silent')];
    }
}
