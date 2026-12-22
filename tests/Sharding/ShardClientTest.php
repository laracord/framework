<?php

namespace Laracord\Tests\Sharding;

use Illuminate\Support\Facades\Event;
use Laracord\Facades\Shard;
use Laracord\Laracord;
use Laracord\Sharding\ShardException;
use Laracord\Tests\Fixtures\Events\Announcement;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use React\Promise\Deferred;
use RuntimeException;

class ShardClientTest extends TestCase
{
    public function test_callbacks_run_without_shards(): void
    {
        $this->boot();

        $members = Shard::run(
            fn (Laracord $bot) => collect($bot->discord()->guilds)->sum('member_count')
        );

        $this->assertSame([1], $members->all());
    }

    public function test_promises_are_awaited(): void
    {
        $result = Shard::on(0)->run(function (Laracord $bot) {
            $deferred = new Deferred;

            $bot->getLoop()->addTimer(0.001, fn () => $deferred->resolve('done'));

            return $deferred->promise();
        });

        $this->assertSame('done', $result);
    }

    public function test_exceptions_are_thrown(): void
    {
        $this->expectExceptionObject(new RuntimeException('Exploded'));

        Shard::run(fn () => throw new RuntimeException('Exploded'));
    }

    public function test_events_are_dispatched_without_shards(): void
    {
        Event::fake();

        Shard::broadcast(new Announcement('Hello'));

        Event::assertDispatched(fn (Announcement $event) => $event->message === 'Hello');
    }

    #[DataProvider('guilds')]
    public function test_guilds_belong_to_a_shard(string $guild, int $count, int $shard): void
    {
        $this->bot()->setShard(0, $count);

        $this->assertSame($shard, Shard::idFor($guild));
        $this->assertSame($shard, Shard::forGuild($guild)->id);
    }

    /**
     * The guilds and the shards they belong to.
     */
    public static function guilds(): array
    {
        return [
            'first shard' => ['197038439483310086', 2, 0],
            'last shard' => ['20971520', 2, 1],
            'direct messages' => ['0', 16, 0],
        ];
    }

    public function test_unknown_shards_are_refused(): void
    {
        $this->expectExceptionObject(new ShardException('Shard 1 does not exist.'));

        Shard::on(1);
    }

    public function test_shards_without_a_manager_cannot_reach_each_other(): void
    {
        $this->bot()->setShard(1, 2);

        $this->assertSame(1, Shard::id());
        $this->assertSame(2, Shard::count());

        $this->expectException(ShardException::class);
        $this->expectExceptionMessage('--shards');

        Shard::run(fn () => 1);
    }
}
