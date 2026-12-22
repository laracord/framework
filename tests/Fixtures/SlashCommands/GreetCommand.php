<?php

namespace Laracord\Tests\Fixtures\SlashCommands;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Laracord\Commands\SlashCommand;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class GreetCommand extends SlashCommand
{
    use HasProperties;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'greet';

    /**
     * The command description.
     *
     * @var string|null
     */
    protected $description = 'Greet someone.';

    /**
     * The command options.
     *
     * @var array
     */
    protected $options = [
        [
            'name' => 'who',
            'description' => 'Who to greet.',
            'type' => Option::STRING,
        ],
    ];

    /**
     * Handle the slash command.
     */
    public function handle(Interaction $interaction): void
    {
        $this->handled[] = $this->value();
    }

    /**
     * Set the autocomplete choices.
     */
    public function autocomplete(): array
    {
        return [
            'who' => fn (Interaction $interaction, ?string $value) => collect(['Alice', 'Bob'])
                ->filter(fn (string $name) => str_starts_with(strtolower($name), strtolower($value ?? '')))
                ->values(),
        ];
    }
}
