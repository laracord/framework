<?php

namespace Laracord\Tests\Events;

use Error;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Laracord\Events\Event;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Events\ExplodingEvent;
use Laracord\Tests\Fixtures\Events\MessageCreated;
use Laracord\Tests\TestCase;
use ReflectionClass;

class EventTest extends TestCase
{
    /**
     * Dispatch a message to the event.
     */
    protected function dispatch(Event $event): void
    {
        $this->boot(fn (Laracord $bot) => $bot->registerEvent($event));

        $this->say('Hello');
    }

    /**
     * Retrieve the event parameters.
     */
    protected function parameters(): Collection
    {
        return collect(File::json(__DIR__.'/../../resources/data/events.json'))->collapse();
    }

    public function test_events_are_handled(): void
    {
        $event = new MessageCreated;

        $this->dispatch($event);

        $this->assertSame(['Hello'], $event->handled);
    }

    public function test_events_can_be_disabled(): void
    {
        $event = MessageCreated::with(['enabled' => false]);

        $this->dispatch($event);

        $this->assertSame([], $event->handled);
    }

    public function test_an_invalid_handler_is_logged(): void
    {
        $this->dispatch(MessageCreated::with(['handler' => 'UNKNOWN']));

        $this->assertLogged('event handler UNKNOWN is invalid.');
    }

    public function test_a_failing_event_is_reported(): void
    {
        Exceptions::fake();

        $this->dispatch(new ExplodingEvent);

        Exceptions::assertReported(fn (Error $e) => $e->getMessage() === 'Event exploded');
    }

    public function test_every_event_can_be_generated(): void
    {
        $events = collect(Event::getEvents())
            ->pluck('class')
            ->reject('ChannelInfo');

        $this->assertEmpty($events->diff($this->parameters()->keys()));
        $this->assertEmpty($this->parameters()->keys()->diff($events));
    }

    public function test_generated_events_use_existing_classes(): void
    {
        $classes = $this->parameters()
            ->flatten()
            ->map(fn (string $class) => ltrim($class, '?'))
            ->filter(fn (string $class) => str_contains($class, '\\'))
            ->unique();

        foreach ($classes as $class) {
            $this->assertSame($class, (new ReflectionClass($class))->getName());
        }
    }
}
