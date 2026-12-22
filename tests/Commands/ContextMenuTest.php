<?php

namespace Laracord\Tests\Commands;

use Laracord\Laracord;
use Laracord\Tests\Fixtures\Menus\ShowAvatar;
use Laracord\Tests\TestCase;

class ContextMenuTest extends TestCase
{
    /**
     * Boot the bot with the context menu.
     */
    protected function register(array $properties = []): ShowAvatar
    {
        $menu = ShowAvatar::with($properties);

        $this->boot(fn (Laracord $bot) => $bot->registerContextMenu($menu));

        return $menu;
    }

    public function test_menus_receive_their_target(): void
    {
        $menu = $this->register();

        $this->menu('Show Avatar', '9');

        $this->assertSame(['9'], $menu->handled);
    }

    public function test_menus_can_be_limited_to_admins(): void
    {
        config(['discord.admins' => ['5']]);

        $menu = $this->register(['admin' => true]);

        $this->menu('Show Avatar', '9')->assertMessageSent('Permission Denied', ephemeral: true);

        $this->assertSame([], $menu->handled);
    }

    public function test_admins_can_use_admin_menus(): void
    {
        config(['discord.admins' => ['2']]);

        $menu = $this->register(['admin' => true]);

        $this->menu('Show Avatar', '9');

        $this->assertSame(['9'], $menu->handled);
    }

    public function test_menus_can_have_interaction_routes(): void
    {
        $menu = $this->register();

        $menu->message('Hello')->button('Wave', route: 'wave')->send('200');

        $this->click('Wave');

        $this->assertSame(['wave'], $menu->handled);
    }
}
