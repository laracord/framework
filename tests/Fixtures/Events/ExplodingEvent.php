<?php

namespace Laracord\Tests\Fixtures\Events;

use Discord\WebSockets\Event as Events;
use Error;
use Laracord\Events\Event;

class ExplodingEvent extends Event
{
    /**
     * The event handler.
     *
     * @var string
     */
    protected $handler = Events::MESSAGE_CREATE;

    /**
     * Handle the event.
     */
    public function handle(): void
    {
        throw new Error('Event exploded');
    }
}
