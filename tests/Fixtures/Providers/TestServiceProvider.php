<?php

namespace Laracord\Tests\Fixtures\Providers;

use Closure;
use Laracord\Laracord;
use Laracord\LaracordServiceProvider;

class TestServiceProvider extends LaracordServiceProvider
{
    /**
     * The callback used to configure the bot.
     */
    public static ?Closure $configure = null;

    /**
     * {@inheritdoc}
     */
    public function bot(Laracord $bot): Laracord
    {
        return static::$configure ? (static::$configure)($bot) : $bot;
    }
}
