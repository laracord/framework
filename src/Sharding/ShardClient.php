<?php

namespace Laracord\Sharding;

use Closure;
use Discord\Parts\Guild\Guild;
use Discord\WebSockets\Op;
use Illuminate\Support\Collection;
use Laracord\Laracord;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use SensitiveParameter;
use Throwable;

use function React\Async\await;

class ShardClient
{
    /**
     * The channel to the shard manager.
     */
    protected ?Channel $channel = null;

    /**
     * The calls waiting for a result.
     *
     * @var array<int, Deferred>
     */
    protected array $calls = [];

    /**
     * Create a new shard client instance.
     */
    public function __construct(protected Laracord $bot)
    {
        //
    }

    /**
     * Get the ID of the current shard.
     */
    public function id(): int
    {
        return $this->bot->getShardId() ?? 0;
    }

    /**
     * Get the number of shards.
     */
    public function count(): int
    {
        return $this->bot->getShardCount() ?? 1;
    }

    /**
     * Get the ID of the shard that handles the guild.
     */
    public function idFor(Guild|string $guild): int
    {
        $id = $guild instanceof Guild
            ? $guild->id
            : $guild;

        return ((int) $id >> 22) % $this->count();
    }

    /**
     * Run the callback on every shard.
     */
    public function run(Closure $callback): Collection
    {
        return $this->call($callback);
    }

    /**
     * Use the given shard.
     */
    public function on(int $shard): PendingShard
    {
        if ($shard < 0 || $shard >= $this->count()) {
            throw new ShardException("Shard {$shard} does not exist.");
        }

        return new PendingShard($this, $shard);
    }

    /**
     * Use the shard that handles the guild.
     */
    public function forGuild(Guild|string $guild): PendingShard
    {
        return $this->on($this->idFor($guild));
    }

    /**
     * Dispatch the event on every shard.
     */
    public function broadcast(object $event): void
    {
        $this->ensureReachable();

        $event = Payload::serialize($event);

        $this->channel
            ? $this->channel->send('broadcast', ['event' => $event])
            : $this->dispatch($event);
    }

    /**
     * Call the callback on the given shard or every shard.
     */
    public function call(Closure $callback, ?int $shard = null): Collection
    {
        $this->ensureReachable();

        $callback = Payload::serialize($callback);

        $results = $this->channel
            ? $this->request($callback, $shard)
            : [$this->execute($callback)];

        return collect($results)->map(fn (string $result) => Payload::unserialize($result));
    }

    /**
     * Request the results of the callback from the shard manager.
     */
    protected function request(#[SensitiveParameter] string $callback, ?int $shard): array
    {
        $this->calls[] = $deferred = new Deferred;

        $id = array_key_last($this->calls);

        $this->channel->send('call', ['id' => $id, 'callback' => $callback, 'to' => $shard]);

        [$results, $error] = await($deferred->promise());

        if ($error) {
            throw new ShardException($error);
        }

        return $results;
    }

    /**
     * Execute the callback and retrieve its result.
     */
    protected function execute(string $callback): string
    {
        $result = $this->bot->app->call(Payload::unserialize($callback));

        return Payload::serialize($result instanceof PromiseInterface ? await($result) : $result);
    }

    /**
     * Dispatch the event on the current shard.
     */
    protected function dispatch(string $event): void
    {
        event(Payload::unserialize($event));
    }

    /**
     * Ensure the other shards can be reached.
     */
    protected function ensureReachable(): void
    {
        if ($this->bot->isShard() && ! $this->isManaged()) {
            throw new ShardException('The shards can only reach each other when they are started using the --shards option.');
        }
    }

    /**
     * Determine if the shard is managed by the shard manager.
     */
    public function isManaged(): bool
    {
        return ! is_null($this->channel);
    }

    /**
     * Connect to the shard manager.
     */
    public function connect(): void
    {
        if ($this->channel || ! getenv('LARACORD_SHARD')) {
            return;
        }

        $this->channel = Channel::connect($this->bot->getLoop())
            ->onMessage(fn (string $type, array $data) => $this->receive($type, $data))
            ->onClose(fn () => $this->disconnect());

        $this->bot->discord
            ->on('trace', fn () => $this->channel?->send('connected'))
            ->on('disconnected', fn (int $code, string $reason) => in_array($code, Op::getCriticalCloseCodes())
                ? $this->channel?->send('refused', ['reason' => $reason])
                : null
            );
    }

    /**
     * Disconnect from the shard manager and shut down.
     */
    protected function disconnect(): void
    {
        if (! $this->channel) {
            return;
        }

        $this->channel = null;

        $this->bot->shutdown();
    }

    /**
     * Let the shard manager know that the shard is ready.
     */
    public function ready(): void
    {
        $this->channel?->send('ready');
    }

    /**
     * Restart every shard.
     */
    public function restart(): void
    {
        $this->channel?->send('restart');
    }

    /**
     * Shut down every shard.
     */
    public function shutdown(int $code = 0): void
    {
        $this->channel?->send('shutdown', ['code' => $code]);
    }

    /**
     * Receive a message from the shard manager.
     */
    protected function receive(string $type, array $data): void
    {
        match ($type) {
            'broadcast' => $this->dispatch($data['event']),
            'call' => $this->respond($data['id'], $data['callback']),
            'input' => $this->bot->console()->handle($data['input']),
            'ping' => $this->channel?->send('pong'),
            'result' => $this->resolve($data['id'], $data['results'] ?? [], $data['error'] ?? null),
            'shutdown' => $this->disconnect(),
        };
    }

    /**
     * Respond to a call from another shard.
     */
    protected function respond(int $id, string $callback): void
    {
        try {
            $data = ['result' => $this->execute($callback)];
        } catch (Throwable $e) {
            $data = ['error' => $e->getMessage()];
        }

        $this->channel?->send('result', ['id' => $id, ...$data]);
    }

    /**
     * Resolve a call using the results from the other shards.
     */
    protected function resolve(int $id, array $results, ?string $error): void
    {
        $this->calls[$id]->resolve([$results, $error]);

        unset($this->calls[$id]);
    }
}
