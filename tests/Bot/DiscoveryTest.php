<?php

namespace Laracord\Tests\Bot;

use Laracord\Laracord;
use Laracord\Tests\Fixtures\Commands\EchoCommand;
use Laracord\Tests\Fixtures\Events\MessageCreated;
use Laracord\Tests\Fixtures\Menus\ShowAvatar;
use Laracord\Tests\Fixtures\SlashCommands\GreetCommand;
use Laracord\Tests\Fixtures\SlashCommands\Tickets\OpenTicket;
use Laracord\Tests\Fixtures\Tasks\Counter;
use Laracord\Tests\TestCase;

class DiscoveryTest extends TestCase
{
    public function test_components_are_discovered(): void
    {
        $path = __DIR__.'/../Fixtures';
        $namespace = 'Laracord\\Tests\\Fixtures';

        $bot = $this->boot(fn (Laracord $bot) => $bot
            ->discoverCommands("{$path}/Commands", "{$namespace}\\Commands")
            ->discoverSlashCommands("{$path}/SlashCommands", "{$namespace}\\SlashCommands")
            ->discoverContextMenus("{$path}/Menus", "{$namespace}\\Menus")
            ->discoverEvents("{$path}/Events", "{$namespace}\\Events")
            ->discoverTasks("{$path}/Tasks", "{$namespace}\\Tasks")
        );

        $this->assertArrayHasKey(EchoCommand::class, $bot->getCommands());
        $this->assertArrayHasKey(GreetCommand::class, $bot->getSlashCommands());
        $this->assertArrayNotHasKey(OpenTicket::class, $bot->getSlashCommands());
        $this->assertArrayHasKey(ShowAvatar::class, $bot->getContextMenus());
        $this->assertArrayHasKey(MessageCreated::class, $bot->getEvents());
        $this->assertArrayHasKey(Counter::class, $bot->getTasks());
    }
}
