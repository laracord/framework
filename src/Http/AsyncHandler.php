<?php

namespace Laracord\Http;

use Fiber;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\Handler\StreamHandler;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use React\Promise\Promise as ReactPromise;

use function React\Async\await;

class AsyncHandler
{
    /**
     * The request handler.
     */
    protected CurlMultiHandler $handler;

    /**
     * The timer that processes the pending requests.
     */
    protected ?TimerInterface $timer = null;

    /**
     * The number of pending requests.
     */
    protected int $pending = 0;

    /**
     * Create a new handler that sends requests without blocking the event loop.
     */
    public function __construct(protected LoopInterface $loop)
    {
        $this->handler = new CurlMultiHandler(['select_timeout' => 0]);
    }

    /**
     * Send the request.
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        if (! empty($options['stream'])) {
            return (new StreamHandler)($request, $options);
        }

        $response = ($this->handler)($request, $options);

        $this->pending++;
        $this->timer ??= $this->loop->addPeriodicTimer(0.005, $this->handler->tick(...));

        $promise = new Promise(fn () => $this->wait($response), $response->cancel(...));

        $response->then($promise->resolve(...), $promise->reject(...));
        $response->then($this->settle(...), $this->settle(...));

        return $promise;
    }

    /**
     * Wait for the response and allow the event loop to continue when possible.
     */
    protected function wait(PromiseInterface $response): void
    {
        if (! Fiber::getCurrent()) {
            $response->wait(false);

            return;
        }

        await(new ReactPromise(function (callable $resolve) use ($response) {
            $resume = fn () => $this->loop->futureTick(fn () => $resolve(null));

            $response->then($resume, $resume);
        }));
    }

    /**
     * Stop processing once there are no pending requests.
     */
    protected function settle(): void
    {
        if (--$this->pending) {
            return;
        }

        $this->loop->cancelTimer($this->timer);

        $this->timer = null;
    }
}
