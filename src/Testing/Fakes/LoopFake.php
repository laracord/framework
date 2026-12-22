<?php

namespace Laracord\Testing\Fakes;

use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;

use function React\Async\async;
use function React\Async\delay;

class LoopFake implements LoopInterface
{
    /**
     * The active timers.
     *
     * @var array<int, TimerInterface>
     */
    protected array $timers = [];

    /**
     * Create a new loop fake instance.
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
        $this->loop->addReadStream($stream, $listener);
    }

    /**
     * {@inheritdoc}
     */
    public function addWriteStream($stream, $listener)
    {
        $this->loop->addWriteStream($stream, $listener);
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
        $timer = $this->loop->addTimer($interval, $this->async(function (TimerInterface $timer) use ($callback) {
            unset($this->timers[spl_object_id($timer)]);

            $callback($timer);
        }));

        return $this->timers[spl_object_id($timer)] = $timer;
    }

    /**
     * {@inheritdoc}
     */
    public function addPeriodicTimer($interval, $callback)
    {
        $timer = $this->loop->addPeriodicTimer($interval, $this->async($callback));

        return $this->timers[spl_object_id($timer)] = $timer;
    }

    /**
     * {@inheritdoc}
     */
    public function cancelTimer(TimerInterface $timer)
    {
        unset($this->timers[spl_object_id($timer)]);

        $this->loop->cancelTimer($timer);
    }

    /**
     * Cancel the active timers.
     */
    public function cancelTimers(): void
    {
        array_map($this->cancelTimer(...), $this->timers);
    }

    /**
     * {@inheritdoc}
     */
    public function futureTick($listener)
    {
        $this->loop->futureTick($this->async($listener));
    }

    /**
     * {@inheritdoc}
     */
    public function addSignal($signal, $listener)
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function removeSignal($signal, $listener)
    {
        //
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
     * Allow the callback to await while a test is waiting for it.
     */
    protected function async(callable $callback): callable
    {
        return async(function (mixed ...$arguments) use ($callback) {
            try {
                $callback(...$arguments);
            } finally {
                delay(0);
            }
        });
    }
}
