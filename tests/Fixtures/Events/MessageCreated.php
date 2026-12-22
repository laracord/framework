<?php

namespace Laracord\Tests\Fixtures\Events;

use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class MessageCreated extends Event
{
    use HasProperties;

    /**
     * The event handler.
     *
     * @var string
     */
    protected $handler = Events::MESSAGE_CREATE;

    /**
     * Handle the event.
     */
    public function handle(Message $message, Discord $discord): void
    {
        $this->handled[] = $message->content;
    }
}
