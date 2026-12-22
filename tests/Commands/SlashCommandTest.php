<?php

namespace Laracord\Tests\Commands;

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
}
