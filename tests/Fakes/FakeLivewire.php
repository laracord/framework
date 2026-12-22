<?php

namespace Laracord\Tests\Fakes;

class FakeLivewire
{
    /**
     * The number of times the state was flushed.
     */
    public int $flushed = 0;

    /**
     * The persistent middleware.
     */
    public array $middleware = [];

    /**
     * Add persistent middleware.
     */
    public function addPersistentMiddleware(array $middleware): void
    {
        $this->middleware = [...$this->middleware, ...$middleware];
    }

    /**
     * Flush the state.
     */
    public function flushState(): void
    {
        $this->flushed++;
    }
}
