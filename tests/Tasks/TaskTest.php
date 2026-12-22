<?php

namespace Laracord\Tests\Tasks;

use Illuminate\Support\Facades\Exceptions;
use Laracord\Laracord;
use Laracord\Tasks\Exceptions\InvalidTaskInterval;
use Laracord\Tests\Fixtures\Tasks\Counter;
use Laracord\Tests\TestCase;

class TaskTest extends TestCase
{
    /**
     * Boot the bot with the task.
     */
    protected function register(array $properties = []): Counter
    {
        $task = Counter::with($properties);

        $this->boot(fn (Laracord $bot) => $bot->registerTask($task));

        $this->tick();

        return $task;
    }

    public function test_tasks_wait_for_their_interval(): void
    {
        $task = $this->register();

        $this->assertTrue($task->isBooted());
        $this->assertSame([], $task->handled);
    }

    public function test_tasks_can_be_eager(): void
    {
        $task = $this->register(['eager' => true]);

        $this->assertSame([true], $task->handled);
    }

    public function test_tasks_can_be_disabled(): void
    {
        $task = $this->register(['enabled' => false]);

        $this->assertFalse($task->isBooted());
    }

    public function test_tasks_can_be_stopped(): void
    {
        $task = $this->register();

        $task->stop();

        $this->assertFalse($task->isBooted());
    }

    public function test_an_invalid_interval_is_reported(): void
    {
        Exceptions::fake();

        $task = $this->register(['interval' => 0]);

        $this->assertFalse($task->isBooted());

        Exceptions::assertReported(InvalidTaskInterval::class);
    }
}
