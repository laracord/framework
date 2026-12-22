<?php

namespace Laracord\Testing\Fakes;

use Laracord\Http\HttpServer;

class HttpServerFake extends HttpServer
{
    /**
     * {@inheritdoc}
     */
    public function boot(): self
    {
        if (! $this->getAddress() || ! $this->bot->hasRoutes()) {
            return $this;
        }

        $this->configureMiddleware();

        $this->booted = true;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function shutdown(): void
    {
        $this->booted = false;
    }
}
