<?php

namespace Laracord\Tests\Bot;

use Laracord\Commands\ApplicationCommand;
use Laracord\Commands\ContextMenu;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Menus\ShowAvatar;
use Laracord\Tests\Fixtures\SlashCommands\GreetCommand;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ApplicationCommandsTest extends TestCase
{
    /**
     * Boot the bot with the given command.
     */
    protected function register(ApplicationCommand $command, array $existing = []): Laracord
    {
        $this->fakeResponse('GET applications/1/commands', $existing);

        return $this->boot(fn (Laracord $bot) => $command instanceof ContextMenu
            ? $bot->registerContextMenu($command)
            : $bot->registerSlashCommand($command)
        );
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
            ...$attributes,
        ];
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
                static::existing(['options' => [static::option(['required' => false, 'autocomplete' => false])]]),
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
}
