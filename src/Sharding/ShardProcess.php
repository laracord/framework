<?php

namespace Laracord\Sharding;

use Closure;
use Evenement\EventEmitter;
use React\ChildProcess\Process;
use React\EventLoop\LoopInterface;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;

use function React\Promise\reject;
use function React\Promise\resolve;

class ShardProcess extends EventEmitter
{
    /**
     * The process.
     */
    protected ?Process $process = null;

    /**
     * The channel to the shard.
     */
    protected ?Channel $channel = null;

    /**
     * The calls waiting for a result.
     *
     * @var array<int, Deferred>
     */
    protected array $calls = [];

    /**
     * The deferred that is resolved once the shard is connected.
     */
    protected ?Deferred $connected = null;

    /**
     * The deferred that is resolved once the shard is stopped.
     */
    protected ?Deferred $stopped = null;

    /**
     * Determine if the shard is ready.
     */
    protected bool $ready = false;

    /**
     * The number of unanswered pings.
     */
    protected int $pings = 0;

    /**
     * Create a new shard process instance.
     */
    public function __construct(
        public readonly int $id,
        protected string $command,
        protected array $environment,
        protected LoopInterface $loop,
    ) {
        //
    }

    /**
     * Start the shard and wait for it to connect.
     */
    public function start(): PromiseInterface
    {
        $this->pings = 0;
        $this->stopped = null;
        $this->connected = $connected = new Deferred;

        $this->process = new Process($this->command, env: $this->environment, fds: [
            0 => ['file', '/dev/null', 'r'],
            3 => ['pipe', 'r'],
            4 => ['pipe', 'w'],
        ]);

        $this->process->on('exit', $this->handleExit(...));
        $this->process->start($this->loop);

        $this->channel = (new Channel($this->process->pipes[4], $this->process->pipes[3]))
            ->onMessage($this->receive(...));

        return $this->timeout($connected, 60, fn () => $connected->resolve(null));
    }

    /**
     * Stop the shard and wait for it to exit.
     */
    public function stop(): PromiseInterface
    {
        if (! $this->process) {
            return resolve(null);
        }

        if ($this->stopped) {
            return $this->stopped->promise();
        }

        $this->ready = false;
        $this->stopped = new Deferred;

        $this->send('shutdown');

        return $this->timeout($this->stopped, 5, $this->kill(...));
    }

    /**
     * Kill the shard.
     */
    public function kill(): void
    {
        $this->process?->terminate(9);
        $this->channel?->close();
    }

    /**
     * Call the callback on the shard.
     */
    public function call(string $callback): PromiseInterface
    {
        if (! $this->ready) {
            return reject(new ShardException("Shard {$this->id} is not ready."));
        }

        $this->calls[] = $deferred = new Deferred;

        $id = array_key_last($this->calls);

        $this->send('call', ['id' => $id, 'callback' => $callback]);

        return $this->timeout($deferred, 30, fn () => $deferred->reject(
            new ShardException("Shard {$this->id} took too long to respond.")
        ))->finally(function () use ($id) {
            unset($this->calls[$id]);
        });
    }

    /**
     * Ping the shard and determine if it is still responding.
     */
    public function ping(): bool
    {
        $this->send('ping');

        return $this->pings++ < 4;
    }

    /**
     * Send a message to the shard.
     */
    public function send(string $type, array $data = []): void
    {
        $this->channel?->send($type, $data);
    }

    /**
     * Receive a message from the shard.
     */
    protected function receive(string $type, array $data): void
    {
        $this->pings = 0;

        match ($type) {
            'connected' => $this->connected->resolve(null),
            'pong' => null,
            'ready' => $this->handleReady(),
            'result' => $this->handleResult(...$data),
            default => $this->emit($type, $data),
        };
    }

    /**
     * Handle the shard being ready.
     */
    protected function handleReady(): void
    {
        $this->ready = ! $this->stopped;

        $this->connected->resolve(null);

        $this->emit('ready');
    }

    /**
     * Handle the result of a call.
     */
    protected function handleResult(int $id, ?string $result = null, ?string $error = null): void
    {
        if (! $call = $this->calls[$id] ?? null) {
            return;
        }

        is_null($error)
            ? $call->resolve($result)
            : $call->reject(new ShardException("Shard {$this->id}: {$error}"));
    }

    /**
     * Handle the shard exiting.
     */
    protected function handleExit(): void
    {
        $this->process = null;
        $this->channel = null;
        $this->ready = false;

        $this->connected->resolve(null);

        foreach ($this->calls as $call) {
            $call->reject(new ShardException("Shard {$this->id} stopped before it could respond."));
        }

        $this->stopped
            ? $this->stopped->resolve(null)
            : $this->emit('crash');
    }

    /**
     * Run the callback when the deferred takes too long.
     */
    protected function timeout(Deferred $deferred, int $seconds, Closure $callback): PromiseInterface
    {
        $timer = $this->loop->addTimer($seconds, $callback);

        return $deferred->promise()->finally(fn () => $this->loop->cancelTimer($timer));
    }

    /**
     * Determine if the shard is running.
     */
    public function isRunning(): bool
    {
        return ! is_null($this->process);
    }

    /**
     * Determine if the shard is ready.
     */
    public function isReady(): bool
    {
        return $this->ready;
    }
}
