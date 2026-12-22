<?php

namespace Laracord\Testing\Fakes;

use Laracord\Foundation\FiberLoop;
use React\EventLoop\TimerInterface;

class LoopFake extends FiberLoop
{
    /**
     * The active timers.
     *
     * @var array<int, TimerInterface>
     */
    protected array $timers = [];

    /**
     * {@inheritdoc}
     */
    public function addTimer($interval, $callback)
    {
        $timer = parent::addTimer($interval, function (TimerInterface $timer) use ($callback) {
            unset($this->timers[spl_object_id($timer)]);

            $callback($timer);
        });

        return $this->timers[spl_object_id($timer)] = $timer;
    }

    /**
     * {@inheritdoc}
     */
    public function addPeriodicTimer($interval, $callback)
    {
        $timer = parent::addPeriodicTimer($interval, $callback);

        return $this->timers[spl_object_id($timer)] = $timer;
    }

    /**
     * {@inheritdoc}
     */
    public function cancelTimer(TimerInterface $timer)
    {
        unset($this->timers[spl_object_id($timer)]);

        parent::cancelTimer($timer);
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
}
