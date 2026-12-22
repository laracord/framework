<?php

namespace Laracord\Tests\Commands;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Auth\Access\Response;
use Laracord\Commands\SlashCommand;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\BlockMiddleware;
use Laracord\Tests\Fixtures\SlashCommands\GreetCommand;
use Laracord\Tests\TestCase;

class SlashCommandTest extends TestCase
{
    /**
     * Boot the bot with the command.
     */
    protected function register(array $properties = []): GreetCommand
    {
        $command = GreetCommand::with($properties);

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand($command));

        return $command;
    }

    public function test_commands_receive_their_options(): void
    {
        $command = $this->register();

        $this->slash('greet', ['who' => 'Alice']);

        $this->assertSame([['who' => 'Alice']], $command->handled);
    }

    public function test_commands_can_autocomplete_their_options(): void
    {
        $this->register();

        $this->autocomplete('greet', ['who' => 'b'])->assertSuggested(['Bob']);
    }

    public function test_autocomplete_is_enabled_for_options_with_choices(): void
    {
        $this->boot();

        $command = new class extends SlashCommand
        {
            protected $name = 'ticket';

            protected $description = 'Manage your tickets.';

            protected $options = [
                [
                    'name' => 'open',
                    'type' => Option::SUB_COMMAND,
                    'options' => [
                        ['name' => 'topic', 'type' => Option::STRING],
                        ['name' => 'message', 'type' => Option::STRING],
                    ],
                ],
            ];

            public function autocomplete(): array
            {
                return ['open.topic' => ['Billing', 'Support']];
            }
        };

        $command = json_decode(json_encode($command->create()), true);

        $options = array_column($command['options'][0]['options'], 'autocomplete', 'name');

        $this->assertSame(['topic' => true, 'message' => null], $options);
    }

    public function test_commands_can_be_stopped_by_middleware(): void
    {
        $command = $this->register(['middleware' => [BlockMiddleware::class]]);

        $this->slash('greet', ['who' => 'Alice']);

        $this->assertSame([], $command->handled);
    }

    public function test_commands_can_be_limited_to_admins(): void
    {
        config(['discord.admins' => ['5']]);

        $command = $this->register(['admin' => true]);

        $this->slash('greet', ['who' => 'Alice'])->assertMessageSent('Permission Denied', ephemeral: true);

        $this->assertSame([], $command->handled);
    }

    public function test_admins_can_use_admin_commands(): void
    {
        config(['discord.admins' => ['2']]);

        $command = $this->register(['admin' => true]);

        $this->slash('greet', ['who' => 'Alice']);

        $this->assertCount(1, $command->handled);
    }

    public function test_commands_can_authorize_their_users(): void
    {
        $command = new class extends GreetCommand
        {
            public function authorize(Interaction $interaction): bool
            {
                return $interaction->member->permissions->kick_members && $this->value('who') === 'Alice';
            }
        };

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand($command));

        $this->slash('greet', ['who' => 'Alice'])->assertMessageSent('Permission Denied', ephemeral: true);

        $this->asUser('5', ['permissions' => '2'])
            ->slash('greet', ['who' => 'Alice'])
            ->slash('greet', ['who' => 'Bob']);

        $this->assertSame([['who' => 'Alice']], $command->handled);
    }

    public function test_commands_can_explain_why_a_user_is_denied(): void
    {
        $command = new class extends GreetCommand
        {
            public function authorize(): Response
            {
                return Response::deny('You need the Moderator role.');
            }
        };

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand($command));

        $this->slash('greet', ['who' => 'Alice'])->assertMessageSent('You need the Moderator role.', ephemeral: true);

        $this->assertSame([], $command->handled);
    }
}
