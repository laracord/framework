<?php

namespace Laracord\Bot\Concerns;

use React\EventLoop\LoopInterface;
use React\Promise\Promise;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Async\async;

trait HasAsync
{
    /**
     * The number of handlers that are running.
     */
    protected int $running = 0;

    /**
     * Perform an asynchronous operation.
     */
    public static function handleAsync(callable $callback): PromiseInterface
    {
        return new Promise(fn (callable $resolve, callable $reject) => app(LoopInterface::class)->futureTick(function () use ($callback, $resolve, $reject) {
            try {
                $resolve($callback());
            } catch (Throwable $e) {
                $reject($e);
            }
        }));
    }

    /**
     * Perform an asynchronous operation.
     */
    public function async(callable $callback): PromiseInterface
    {
        return static::handleAsync($callback);
    }

    /**
     * Run a handler and allow others to run while it is waiting.
     */
    public function dispatch(callable $handler): PromiseInterface
    {
        $this->running++;

        return async(fn () => rescue($handler))()->finally(fn () => $this->running--);
    }

    /**
     * Determine if any handlers are running.
     */
    public function hasRunningHandlers(): bool
    {
        return $this->running > 0;
    }
}
