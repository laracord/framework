<?php

namespace Laracord\Tests\Fakes;

use Laracord\Sharding\ShardException;
use Laracord\Sharding\ShardProcess;
use React\Promise\PromiseInterface;

use function React\Promise\reject;
use function React\Promise\resolve;

class ShardProcessFake extends ShardProcess
{
    /**
     * The actions performed on the shards.
     */
    public static array $actions = [];

    /**
     * The messages sent to the shard.
     */
    public array $messages = [];

    /**
     * The response to the calls.
     */
    public string|ShardException $response = '';

    /**
     * Determine if the shard responds to pings.
     */
    public bool $responsive = true;

    /**
     * Determine if the shard is running.
     */
    public bool $running = false;

    /**
     * {@inheritdoc}
     */
    public function start(): PromiseInterface
    {
        static::$actions[] = "start {$this->id}";

        $this->running = true;

        return resolve(null);
    }

    /**
     * {@inheritdoc}
     */
    public function stop(): PromiseInterface
    {
        static::$actions[] = "stop {$this->id}";

        $this->running = false;
        $this->ready = false;

        return resolve(null);
    }

    /**
     * {@inheritdoc}
     */
    public function kill(): void
    {
        static::$actions[] = "kill {$this->id}";
    }

    /**
     * {@inheritdoc}
     */
    public function call(string $callback): PromiseInterface
    {
        return $this->response instanceof ShardException
            ? reject($this->response)
            : resolve($this->response);
    }

    /**
     * {@inheritdoc}
     */
    public function ping(): bool
    {
        return $this->responsive;
    }

    /**
     * {@inheritdoc}
     */
    public function send(string $type, array $data = []): void
    {
        $this->messages[] = [$type, $data];
    }

    /**
     * {@inheritdoc}
     */
    public function isRunning(): bool
    {
        return $this->running;
    }

    /**
     * Get the command used to start the shard.
     */
    public function getCommand(): string
    {
        return $this->command;
    }

    /**
     * Get the environment of the shard.
     */
    public function getEnvironment(): array
    {
        return $this->environment;
    }

    /**
     * Make the shard ready.
     */
    public function ready(): static
    {
        $this->handleReady();

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    protected function handleReady(): void
    {
        $this->ready = true;

        $this->emit('ready');
    }

    /**
     * Crash the shard.
     */
    public function crash(): static
    {
        $this->running = false;
        $this->ready = false;

        $this->emit('crash');

        return $this;
    }
}
