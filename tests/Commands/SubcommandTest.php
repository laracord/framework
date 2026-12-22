<?php

namespace Laracord\Tests\Commands;

use InvalidArgumentException;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\BlockMiddleware;
use Laracord\Tests\Fixtures\RecordMiddleware;
use Laracord\Tests\Fixtures\SlashCommands\TicketCommand;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\CloseTicket;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\ManageTickets;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\OpenTicket;
use Laracord\Tests\TestCase;

class SubcommandTest extends TestCase
{
    /**
     * Boot the bot with the subcommand.
     */
    protected function register(array $properties = [], array $command = []): OpenTicket
    {
        $subcommand = OpenTicket::with($properties);

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand(
            TicketCommand::with(['subcommands' => [$subcommand], ...$command])
        ));

        return $subcommand;
    }

    public function test_subcommands_are_sent_to_discord(): void
    {
        $this->boot();

        $command = json_decode(json_encode((new TicketCommand)->create()), true);

        $this->assertSame(
            [['open', 1, 'topic'], ['manage', 2, 'close']],
            array_map(fn (array $option) => [
                $option['name'],
                $option['type'],
                $option['options'][0]['name'],
            ], $command['options'])
        );

        $this->assertTrue($command['options'][0]['options'][0]['autocomplete']);
    }

    public function test_subcommands_receive_their_options(): void
    {
        $subcommand = $this->register();

        $this->slash('ticket open', ['topic' => 'Billing'])->assertMessageSent('Your ticket was opened.');

        $this->assertSame(['Billing'], $subcommand->handled);
    }

    public function test_subcommands_can_autocomplete_their_options(): void
    {
        $this->register();

        $this->autocomplete('ticket open', ['topic' => ''])->assertSuggested(['Billing', 'Support']);
    }

    public function test_subcommands_can_have_interaction_routes(): void
    {
        $subcommand = $this->register();

        $this->slash('ticket open', ['topic' => 'Billing'])->click('Cancel');

        $this->assertSame(['Billing', 'cancelled'], $subcommand->handled);
    }

    public function test_subcommands_can_be_grouped(): void
    {
        $subcommand = CloseTicket::with(['middleware' => [$middleware = new RecordMiddleware]]);

        $this->register(command: ['subcommands' => [ManageTickets::with(['subcommands' => [$subcommand]])]]);

        $this->slash('ticket manage close', ['id' => 5]);

        $this->assertSame([5], $subcommand->handled);
        $this->assertSame(['/ticket manage close'], $middleware->recorded);
    }

    public function test_subcommands_can_be_limited_to_admins(): void
    {
        config(['discord.admins' => ['5']]);

        $subcommand = $this->register(['admin' => true]);

        $this->slash('ticket open', ['topic' => 'Billing'])->assertMessageSent('Permission Denied', ephemeral: true);
        $this->asUser('5')->slash('ticket open', ['topic' => 'Support']);

        $this->assertSame(['Support'], $subcommand->handled);
    }

    public function test_subcommands_are_restricted_by_their_command(): void
    {
        config(['discord.admins' => ['5']]);

        $subcommand = $this->register(command: ['admin' => true]);

        $this->slash('ticket open', ['topic' => 'Billing'])->assertMessageSent('Permission Denied', ephemeral: true);

        $this->assertSame([], $subcommand->handled);
    }

    public function test_subcommands_can_be_stopped_by_middleware(): void
    {
        $subcommand = $this->register(['middleware' => [BlockMiddleware::class]]);

        $this->slash('ticket open', ['topic' => 'Billing']);

        $this->assertSame([], $subcommand->handled);
    }

    public function test_global_middleware_runs_once(): void
    {
        $global = new RecordMiddleware;

        $this->boot(fn (Laracord $bot) => $bot
            ->registerCommandMiddleware($global)
            ->registerSlashCommand(TicketCommand::class)
        );

        $this->slash('ticket open', ['topic' => 'Billing']);

        $this->assertSame(['/ticket'], $global->recorded);
    }

    public function test_disabled_subcommands_are_not_registered(): void
    {
        $this->boot();

        $command = TicketCommand::with([
            'subcommands' => [OpenTicket::class, CloseTicket::with(['enabled' => false])],
        ]);

        $this->assertSame(['open'], array_keys($command->getSubcommands()));
        $this->assertCount(1, $command->getRegisteredOptions());
    }

    public function test_subcommands_cannot_be_registered_as_slash_commands(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand(OpenTicket::class));
    }
}
