<?php

namespace Laracord\Sharding;

use Closure;
use Discord\Parts\Part;
use Illuminate\Support\Str;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\Support\ReflectionClosure;
use Throwable;

class Payload
{
    /**
     * Serialize the value for another shard.
     */
    public static function serialize(mixed $value): string
    {
        if ($value instanceof Closure) {
            static::ensureDistinct($value);

            $value = new SerializableClosure($value);
        }

        if ($value instanceof Part) {
            $value = $value->getRawAttributes();
        }

        try {
            $payload = serialize($value);
        } catch (Throwable $e) {
            throw new ShardException("Unable to send the value to another shard: {$e->getMessage()}", previous: $e);
        }

        if ($class = Str::match('/O:\d+:"(Discord\\\\[^"]+)"/', $payload)) {
            throw new ShardException("Unable to send [{$class}] to another shard. Use its ID or attributes instead.");
        }

        return $payload;
    }

    /**
     * Unserialize the value from another shard.
     */
    public static function unserialize(string $payload): mixed
    {
        $value = unserialize($payload);

        return $value instanceof SerializableClosure
            ? $value->getClosure()
            : $value;
    }

    /**
     * Ensure the callback can be distinguished from the other closures on its line.
     */
    protected static function ensureDistinct(Closure $callback): void
    {
        $closure = new ReflectionClosure($callback);

        if (! $closure->isAnonymous()) {
            throw new ShardException("Unable to send [{$closure->getName()}] to another shard. Use a closure instead.");
        }

        $line = file($closure->getFileName())[$closure->getStartLine() - 1];
        $parameters = array_column($closure->getParameters(), 'name');

        $matches = array_filter(static::getSignatures($line), fn (array $signature) => $signature === $parameters);

        if (count($matches) > 1 || static::getSignatures($closure->getCode())[0] !== $parameters) {
            throw new ShardException('The callback must be on its own line to be sent to another shard.');
        }
    }

    /**
     * Get the parameter names of the closures in the given code.
     *
     * @return array<int, string[]>
     */
    protected static function getSignatures(string $code): array
    {
        return Str::matchAll('/\b(?:fn|function)\s*&?\s*\(([^)]*)/', $code)
            ->map(fn (string $parameters) => Str::matchAll('/\$(\w+)/', $parameters)->all())
            ->all();
    }
}
