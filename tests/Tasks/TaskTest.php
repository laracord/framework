<?php

namespace Laracord\Tests\Tasks;

use Illuminate\Support\Facades\Exceptions;
use Laracord\Laracord;
use Laracord\Tasks\Exceptions\InvalidTaskInterval;
use Laracord\Tests\Fixtures\Tasks\Counter;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class TaskTest extends TestCase
{
    /**
     * Boot the bot with the task.
     */
    protected function register(array $properties = [], int $shards = 0): Counter
    {
        $task = Counter::with($properties);

        $this->boot(fn (Laracord $bot) => $shards
            ? $bot->setShard(1, $shards)->registerTask($task)
            : $bot->registerTask($task)
        );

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

    #[DataProvider('shards')]
    public function test_tasks_can_run_on_a_single_shard(?int $shard, bool $booted): void
    {
        $task = $this->register(['shard' => $shard], shards: 2);

        $this->assertSame($booted, $task->isBooted());
    }

    /**
     * The shards and whether the task runs on the second shard.
     */
    public static function shards(): array
    {
        return [
            'every shard' => [null, true],
            'same shard' => [1, true],
            'other shard' => [0, false],
        ];
    }

    public function test_tasks_for_a_single_shard_run_without_shards(): void
    {
        $this->assertTrue($this->register(['shard' => 0])->isBooted());
    }
}
