<?php

namespace Laracord\Tests\Bot;

use Discord\Http\Request;
use Laracord\Commands\ApplicationCommand;
use Laracord\Commands\ContextMenu;
use Laracord\Laracord;
use Laracord\Testing\Fakes\DriverFake;
use Laracord\Tests\Fixtures\Menus\ShowAvatar;
use Laracord\Tests\Fixtures\SlashCommands\GreetCommand;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use React\EventLoop\Loop;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;

class ApplicationCommandsTest extends TestCase
{
    /**
     * Boot the bot with the given command.
     */
    protected function register(ApplicationCommand $command, array $existing = [], ?int $shard = null): Laracord
    {
        $this->fakeResponse('GET applications/1/commands', $existing);

        return $this->boot(function (Laracord $bot) use ($command, $shard) {
            if (! is_null($shard)) {
                $bot->setShard($shard, 2);
            }

            return $command instanceof ContextMenu
                ? $bot->registerContextMenu($command)
                : $bot->registerSlashCommand($command);
        });
    }

    /**
     * Retrieve an existing command.
     */
    protected static function existing(array $attributes = []): array
    {
        return [
            'id' => '900',
            'application_id' => '1',
            'version' => '1',
            'default_member_permissions' => null,
            'type' => 1,
            'name' => 'greet',
            'name_localizations' => null,
            'description' => 'Greet someone.',
            'description_localizations' => null,
            'dm_permission' => false,
            'contexts' => null,
            'integration_types' => [0],
            'nsfw' => false,
            'options' => [static::option()],
            ...$attributes,
        ];
    }

    /**
     * Retrieve an existing command option.
     */
    protected static function option(array $attributes = []): array
    {
        return [
            'type' => 3,
            'name' => 'who',
            'description' => 'Who to greet.',
            'autocomplete' => true,
            ...$attributes,
        ];
    }

    public function test_the_bot_responds_while_the_existing_commands_are_loading(): void
    {
        $loading = new Deferred;

        $this->app->instance(DriverFake::class, new class($loading) extends DriverFake
        {
            public function __construct(protected Deferred $loading)
            {
                //
            }

            public function runRequest(Request $request): PromiseInterface
            {
                $response = parent::runRequest($request);

                return $request->getMethod() === 'get' && str_contains($request->getUrl(), '/commands')
                    ? $this->loading->promise()->then(fn () => $response)
                    : $response;
            }
        });

        $command = new GreetCommand;

        $this->bot()->registerSlashCommand($command)->boot();

        $this->tick();

        $this->assertTrue($this->bot()->isBooted());
        $this->assertRequestNotSent('POST applications/1/commands');

        Loop::addTimer(0.01, fn () => $loading->resolve(null));

        $this->slash('greet', ['who' => 'Alice']);

        $this->assertSame([['who' => 'Alice']], $command->handled);
        $this->assertRequestSent('POST applications/1/commands');
    }

    public function test_new_commands_are_created(): void
    {
        $this->register(new GreetCommand);

        $this->assertRequestSent(
            'POST applications/1/commands',
            fn (array $command) => $command['name'] === 'greet' && $command['dm_permission'] === false
        );
    }

    #[DataProvider('unchanged')]
    public function test_unchanged_commands_are_not_updated(ApplicationCommand $command, array $existing): void
    {
        $this->register($command, [$existing]);

        $this->assertRequestNotSent('POST *');
        $this->assertRequestNotSent('DELETE *');
    }

    /**
     * The unchanged commands.
     */
    public static function unchanged(): array
    {
        return [
            'slash command' => [
                new GreetCommand,
                static::existing(),
            ],
            'default options' => [
                new GreetCommand,
                static::existing(['options' => [static::option(['required' => false])]]),
            ],
            'context menu' => [
                new ShowAvatar,
                static::existing(['type' => 2, 'name' => 'Show Avatar', 'description' => '', 'options' => null]),
            ],
        ];
    }

    #[DataProvider('changes')]
    public function test_changed_commands_are_updated(array $attributes): void
    {
        $this->register(new GreetCommand, [static::existing($attributes)]);

        $this->assertCount(1, $this->driver()->requests('POST applications/1/commands'));
    }

    /**
     * The changed command attributes.
     */
    public static function changes(): array
    {
        return [
            'description' => [['description' => 'Old description.']],
            'direct messages' => [['dm_permission' => true]],
            'nsfw' => [['nsfw' => true]],
            'permissions' => [['default_member_permissions' => '8']],
            'added option' => [['options' => []]],
            'removed option' => [['options' => [static::option(), static::option(['name' => 'how'])]]],
            'changed option' => [['options' => [static::option(['required' => true])]]],
            'autocomplete' => [['options' => [static::option(['autocomplete' => false])]]],
        ];
    }

    public function test_removed_commands_are_deleted(): void
    {
        $this->register(new GreetCommand, [static::existing(), static::existing(['id' => '901', 'name' => 'old'])]);

        $this->assertCount(1, $this->driver()->requests('DELETE *'));
        $this->assertCount(1, $this->driver()->requests('DELETE applications/1/commands/901'));
    }

    public function test_moving_a_command_to_a_guild_replaces_it(): void
    {
        $this->register(GreetCommand::with(['guild' => '100']), [static::existing()]);

        $this->assertCount(1, $this->driver()->requests('DELETE applications/1/commands/900'));
        $this->assertCount(1, $this->driver()->requests('POST applications/1/guilds/100/commands'));
    }

    public function test_an_inaccessible_guild_does_not_prevent_registration(): void
    {
        $this->fakeResponse(
            'GET applications/1/guilds/100/commands',
            ['message' => 'Missing Access', 'code' => 50001],
            status: 403
        );

        $this->register(new GreetCommand);

        $this->assertCount(1, $this->driver()->requests('POST applications/1/commands'));
        $this->assertLogged('Failed to retrieve the application commands for guild Laracord (100)');
    }

    #[DataProvider('shards')]
    public function test_commands_are_registered_by_a_single_shard(int $shard, ?string $guild, array $requests): void
    {
        $this->inGuild(['id' => (string) ($shard << 22), 'name' => 'Laracord']);

        $this->register(GreetCommand::with(['guild' => $guild]), shard: $shard);

        $this->assertSame($requests, $this->driver()->requests('POST *')->pluck('request')->all());

        $this->slash('greet', ['who' => 'Alice']);

        $this->assertSame([['who' => 'Alice']], $this->bot()->getSlashCommand('greet')->handled);
    }

    /**
     * The shards and the commands they register.
     */
    public static function shards(): array
    {
        $guild = (string) (1 << 22);

        return [
            'first shard' => [0, null, ['POST applications/1/commands']],
            'other shard' => [1, null, []],
            'guild on the shard' => [1, $guild, ["POST applications/1/guilds/{$guild}/commands"]],
            'guild on another shard' => [0, $guild, []],
        ];
    }

    public function test_moving_a_command_to_a_guild_on_another_shard_deletes_it(): void
    {
        $this->register(GreetCommand::with(['guild' => (string) (1 << 22)]), [static::existing()], shard: 0);

        $this->assertRequestSent('DELETE applications/1/commands/900');
    }
}
