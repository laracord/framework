<?php

namespace Laracord\Tests\Fixtures\Events;

class Announcement
{
    /**
     * Create a new event instance.
     */
    public function __construct(public string $message)
    {
        //
    }
}
