<?php

namespace Laracord\Bot\Concerns;

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;

trait HasLoop
{
    /**
     * The event loop.
     */
    protected ?LoopInterface $loop = null;

    /**
     * Register signal handlers for graceful shutdown.
     */
    protected function registerSignalHandlers(): void
    {
        if (windows_os()) {
            return;
        }

        if (! extension_loaded('pcntl')) {
            $this->getLogger()->warning('The pcntl extension is not loaded. Signal handling is disabled.');

            return;
        }

        $loop = $this->getLoop();

        foreach (['SIGINT' => SIGINT, 'SIGTERM' => SIGTERM] as $name => $signal) {
            $loop->addSignal($signal, function () use ($name) {
                if (! $this->shards()->isManaged()) {
                    $this->getLogger()->info("Received shutdown signal ({$name}).");
                }

                $this->shutdown();
            });
        }
    }

    /**
     * Get the event loop.
     */
    public function getLoop(): LoopInterface
    {
        return $this->app->make(LoopInterface::class);
    }

    /**
     * Stop the event loop.
     */
    protected function stopLoop(): void
    {
        $this->getLoop()->stop();

        Loop::stop();
    }
}
