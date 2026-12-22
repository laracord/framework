<?php

namespace Laracord;

use Discord\Discord;
use Illuminate\Log\LogManager;
use Laracord\Console\Console;
use Laracord\Discord\Message;

trait HasLaracord
{
    /**
     * The bot instance.
     */
    protected ?Laracord $bot = null;

    /**
     * Retrieve the bot instance.
     */
    protected function bot(): Laracord
    {
        if ($this->bot) {
            return $this->bot;
        }

        return $this->bot = app('bot');
    }

    /**
     * Retrieve the Discord instance.
     */
    protected function discord(): Discord
    {
        return $this->bot()->discord();
    }

    /**
     * Retrieve the console instance.
     */
    protected function console(): Console
    {
        return $this->bot()->console();
    }

    /**
     * Retrieve the logger instance.
     */
    protected function logger(): LogManager
    {
        return $this->bot()->getLogger();
    }

    /**
     * Build an embed for use in a Discord message.
     *
     * @param  string  $content
     * @return Message
     */
    protected function message($content = '')
    {
        return app(Message::class)
            ->content($content);
    }
}
