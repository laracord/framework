<?php

namespace Laracord\Tests\Sharding;

use Closure;
use Laracord\Sharding\Payload;
use Laracord\Sharding\ShardException;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PayloadTest extends TestCase
{
    #[DataProvider('values')]
    public function test_values_can_be_sent(mixed $value): void
    {
        $this->assertEquals($value, Payload::unserialize(Payload::serialize($value)));
    }

    /**
     * The values.
     */
    public static function values(): array
    {
        return [
            'null' => [null],
            'number' => [42],
            'binary string' => ["\0\xFF\n"],
            'array' => [['guilds' => [1, 2]]],
            'collection' => [collect(['alice', 'bob'])],
        ];
    }

    #[DataProvider('callbacks')]
    public function test_callbacks_can_be_sent(Closure $callback): void
    {
        $this->assertSame(6, Payload::unserialize(Payload::serialize($callback))(3));
    }

    /**
     * The callbacks.
     */
    public static function callbacks(): array
    {
        $two = 2;

        return [
            'arrow function' => [fn (int $value) => $value * 2],
            'captured variable' => [fn (int $value) => $value * $two],
            'function' => [function (int $value) use ($two) {
                return $value * $two;
            }],
            'nested closure' => [fn (int $value) => collect([1, 2, 3])->sum(fn (int $number) => $number)],
        ];
    }

    #[DataProvider('ambiguous')]
    public function test_callbacks_that_cannot_be_distinguished_are_refused(Closure $callback): void
    {
        $this->expectExceptionObject(new ShardException('The callback must be on its own line to be sent to another shard.'));

        Payload::serialize($callback);
    }

    /**
     * The callbacks that share a line.
     */
    public static function ambiguous(): array
    {
        $nested = fn () => fn () => 1;
        $siblings = [fn (int $first) => $first, fn (int $second) => $second];

        return [
            'nested' => [$nested()],
            'siblings' => [$siblings[1]],
        ];
    }

    public function test_named_functions_are_refused(): void
    {
        $this->expectExceptionObject(new ShardException('Unable to send [strlen] to another shard. Use a closure instead.'));

        Payload::serialize(strlen(...));
    }

    public function test_objects_that_cannot_be_serialized_are_refused(): void
    {
        $this->expectException(ShardException::class);
        $this->expectExceptionMessage('Unable to send the value to another shard');

        Payload::serialize(['callback' => fn () => 1]);
    }

    public function test_a_discord_part_is_sent_as_its_attributes(): void
    {
        $guild = $this->discord()->guilds->first();

        $this->assertSame('Laracord', Payload::unserialize(Payload::serialize($guild))['name']);
    }

    public function test_nested_discord_parts_are_refused(): void
    {
        $guild = $this->discord()->guilds->first();

        $this->expectExceptionObject(new ShardException(
            'Unable to send [Discord\Parts\Guild\Guild] to another shard. Use its ID or attributes instead.'
        ));

        Payload::serialize(fn () => $guild->name);
    }
}
