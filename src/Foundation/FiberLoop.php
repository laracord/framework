<?php

namespace Laracord\Foundation;

use Closure;
use Fiber;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use React\Promise\Promise;

use function React\Async\await;

class FiberLoop implements LoopInterface
{
    /**
     * Create a new loop that allows its callbacks to wait.
     */
    public function __construct(protected LoopInterface $loop)
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function addReadStream($stream, $listener)
    {
        $this->loop->addReadStream($stream, $this->wrap($listener));
    }

    /**
     * {@inheritdoc}
     */
    public function addWriteStream($stream, $listener)
    {
        $this->loop->addWriteStream($stream, $this->wrap($listener));
    }

    /**
     * {@inheritdoc}
     */
    public function removeReadStream($stream)
    {
        $this->loop->removeReadStream($stream);
    }

    /**
     * {@inheritdoc}
     */
    public function removeWriteStream($stream)
    {
        $this->loop->removeWriteStream($stream);
    }

    /**
     * {@inheritdoc}
     */
    public function addTimer($interval, $callback)
    {
        return $this->loop->addTimer($interval, $this->wrap($callback));
    }

    /**
     * {@inheritdoc}
     */
    public function addPeriodicTimer($interval, $callback)
    {
        return $this->loop->addPeriodicTimer($interval, $this->wrap($callback));
    }

    /**
     * {@inheritdoc}
     */
    public function cancelTimer(TimerInterface $timer)
    {
        $this->loop->cancelTimer($timer);
    }

    /**
     * {@inheritdoc}
     */
    public function futureTick($listener)
    {
        $this->loop->futureTick($this->wrap($listener));
    }

    /**
     * {@inheritdoc}
     */
    public function addSignal($signal, $listener)
    {
        $this->loop->addSignal($signal, $listener);
    }

    /**
     * {@inheritdoc}
     */
    public function removeSignal($signal, $listener)
    {
        $this->loop->removeSignal($signal, $listener);
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $this->loop->run();
    }

    /**
     * {@inheritdoc}
     */
    public function stop()
    {
        $this->loop->stop();
    }

    /**
     * Run the callback in a fiber.
     */
    protected function wrap(callable $callback): Closure
    {
        return function (mixed ...$arguments) use ($callback) {
            $callback = Fiber::getCurrent()
                ? $this->resumeAfter($callback)
                : $callback;

            (new Fiber($callback))->start(...$arguments);
        };
    }

    /**
     * Resume the code that is waiting outside of a fiber after the callback.
     */
    protected function resumeAfter(callable $callback): Closure
    {
        return function (mixed ...$arguments) use ($callback) {
            try {
                $callback(...$arguments);
            } finally {
                await(new Promise(fn (callable $resolve) => $this->loop->futureTick(fn () => $resolve(null))));
            }
        };
    }
}
