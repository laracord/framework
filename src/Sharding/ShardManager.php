<?php

namespace Laracord\Sharding;

use Composer\InstalledVersions;
use Discord\Http\Http as DiscordHttp;
use Dotenv\Dotenv;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laracord\Laracord;
use React\EventLoop\LoopInterface;
use React\Promise\Promise;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Promise\all;
use function React\Promise\resolve;

class ShardManager
{
    /**
     * The shards.
     *
     * @var array<int, ShardProcess>
     */
    protected array $shards = [];

    /**
     * The queues used to start the shards.
     *
     * @var array<int, PromiseInterface>
     */
    protected array $queues = [];

    /**
     * The number of shards that can connect at the same time.
     */
    protected int $concurrency = 1;

    /**
     * The seconds between connections allowed by Discord.
     */
    protected float $interval = 5;

    /**
     * The recent crashes of each shard.
     *
     * @var array<int, Collection<int, Carbon>>
     */
    protected array $crashes = [];

    /**
     * Determine if a shard has been ready.
     */
    protected bool $started = false;

    /**
     * Determine if the shards are stopping.
     */
    protected bool $stopping = false;

    /**
     * Create a new shard manager instance.
     */
    public function __construct(
        protected Laracord $bot,
        protected LoopInterface $loop,
        protected int|string $count = 'auto',
        protected array $options = [],
    ) {
        //
    }

    /**
     * Start the shards and wait for them to stop.
     */
    public function boot(): void
    {
        $gateway = $this->getGateway();
        $limit = $gateway['session_start_limit'];

        $count = $this->count === 'auto'
            ? $gateway['shards']
            : (int) $this->count;

        if ($count < 1) {
            throw new ShardException('The number of shards must be "auto" or greater than 0.');
        }

        if ($limit['remaining'] < $count) {
            $reset = now()->addMilliseconds($limit['reset_after'])->diffForHumans();

            throw new ShardException("Discord allows {$limit['remaining']} more connections but {$count} are required. The limit resets {$reset}.");
        }

        $this->concurrency = $limit['max_concurrency'];

        $shards = Str::plural('shard', $count);

        $this->bot->logger->info("Starting <fg=blue>{$this->bot->getName()}</> using <fg=blue>{$count}</> {$shards}.");
        $this->bot->console->fallback($this->forward(...));

        foreach ($this->createShards($count) as $shard) {
            $this->start($shard);
        }

        $this->loop->addPeriodicTimer(30, $this->ping(...));
        $this->loop->run();
    }

    /**
     * Get the gateway information from Discord.
     */
    protected function getGateway(): array
    {
        $version = InstalledVersions::getPrettyVersion('laracord/framework');

        $response = Http::withToken($this->bot->getToken(), 'Bot')
            ->withUserAgent("DiscordBot (https://laracord.com, {$version})")
            ->get(DiscordHttp::BASE_URL.'/gateway/bot');

        if ($response->unauthorized()) {
            throw new ShardException('The Discord bot token is invalid.');
        }

        return $response->throw()->json();
    }

    /**
     * Create the shards.
     *
     * @return ShardProcess[]
     */
    protected function createShards(int $count): array
    {
        $environment = $this->getEnvironment();

        foreach (range(0, $count - 1) as $id) {
            $shard = $this->bot->app->make(ShardProcess::class, [
                'id' => $id,
                'command' => $this->getCommand($id, $count),
                'environment' => $environment,
            ]);

            $shard->on('broadcast', fn (string $event) => $this->broadcast($event));
            $shard->on('call', fn (int $id, string $callback, ?int $to) => $this->call($shard, $id, $callback, $to));
            $shard->on('crash', fn () => $this->handleCrash($shard));
            $shard->on('ready', fn () => $this->handleReady());
            $shard->on('refused', fn (string $reason) => $this->handleRefusal($shard, $reason));
            $shard->on('restart', fn () => $this->restart());
            $shard->on('shutdown', fn (int $code) => $this->shutdown($code));

            $this->shards[$id] = $shard;
        }

        return $this->shards;
    }

    /**
     * Get the command used to start a shard.
     */
    protected function getCommand(int $id, int $count): string
    {
        $options = collect($this->options)
            ->filter()
            ->map(fn (mixed $value, string $name) => is_string($value) ? "--{$name}={$value}" : "--{$name}");

        return collect([PHP_BINARY, $_SERVER['SCRIPT_FILENAME'], 'bot:boot'])
            ->push("--shard-id={$id}", "--shard-count={$count}", '--no-migrate', ...$options)
            ->map(escapeshellarg(...))
            ->prepend('exec')
            ->implode(' ');
    }

    /**
     * Get the environment of the shards without the variables from the environment file.
     */
    protected function getEnvironment(): array
    {
        $path = $this->bot->app->environmentFilePath();

        $variables = File::exists($path)
            ? Dotenv::parse(File::get($path))
            : [];

        return [...array_diff_assoc(getenv(), $variables), 'LARACORD_SHARD' => 'true'];
    }

    /**
     * Start the shard once Discord allows it to connect.
     */
    protected function start(ShardProcess $shard, bool $restart = false): void
    {
        $key = $shard->id % $this->concurrency;

        $this->queues[$key] = ($this->queues[$key] ?? resolve(null))
            ->then(fn () => $restart ? $shard->stop() : null)
            ->then(fn () => $this->stopping || $shard->isRunning() ? null : $shard->start())
            ->catch(function (Throwable $e) use ($shard) {
                report($e);

                $this->handleCrash($shard);
            })
            ->then(fn () => new Promise(fn (callable $resolve) => $this->loop->addTimer(
                $this->interval,
                fn () => $resolve(null)
            )));
    }

    /**
     * Restart the shards as Discord allows them to connect.
     */
    public function restart(): void
    {
        $this->bot->logger->info("<fg=blue>{$this->bot->getName()}</> is restarting.");

        foreach ($this->shards as $shard) {
            $this->start($shard, restart: true);
        }
    }

    /**
     * Stop the shards and exit.
     */
    public function shutdown(int $code = 0): void
    {
        if ($this->stopping) {
            return;
        }

        $this->stopping = true;

        all(array_map(fn (ShardProcess $shard) => $shard->stop(), $this->shards))->then(function () use ($code) {
            $this->loop->stop();

            exit($code);
        });
    }

    /**
     * Ping the shards and kill the ones that stopped responding.
     */
    protected function ping(): void
    {
        foreach ($this->shards as $shard) {
            if (! $shard->isRunning() || $shard->ping()) {
                continue;
            }

            $this->bot->logger->error("Shard {$shard->id} stopped responding.");

            $shard->kill();
        }
    }

    /**
     * Forward the console input to the first shard.
     */
    protected function forward(string $input): void
    {
        if (! $this->shards[0]->isReady()) {
            $this->bot->logger->warning('Shard 0 is not ready.');

            return;
        }

        $this->shards[0]->send('input', ['input' => $input]);
    }

    /**
     * Dispatch the event on every shard that is ready.
     */
    protected function broadcast(string $event): void
    {
        foreach ($this->shards as $shard) {
            if ($shard->isReady()) {
                $shard->send('broadcast', ['event' => $event]);
            }
        }
    }

    /**
     * Call the callback on the given shard or every shard and send back the results.
     */
    protected function call(ShardProcess $origin, int $id, string $callback, ?int $to): void
    {
        $shards = is_null($to)
            ? $this->shards
            : [$to => $this->shards[$to]];

        $unavailable = Arr::first($shards, fn (ShardProcess $shard) => ! $shard->isReady());

        if ($unavailable) {
            $origin->send('result', ['id' => $id, 'error' => "Shard {$unavailable->id} is not ready."]);

            return;
        }

        all(array_map(fn (ShardProcess $shard) => $shard->call($callback), $shards))->then(
            fn (array $results) => $origin->send('result', ['id' => $id, 'results' => $results]),
            fn (Throwable $e) => $origin->send('result', ['id' => $id, 'error' => $e->getMessage()]),
        );
    }

    /**
     * Handle a shard being ready.
     */
    protected function handleReady(): void
    {
        $this->started = true;

        if (Arr::every($this->shards, fn (ShardProcess $shard) => $shard->isReady())) {
            $this->bot->logger->info('All of the shards are ready.');
        }
    }

    /**
     * Handle a shard that stopped unexpectedly.
     */
    protected function handleCrash(ShardProcess $shard): void
    {
        if ($this->stopping) {
            return;
        }

        if (! $this->started) {
            $this->bot->logger->error("Shard {$shard->id} failed to start.");

            $this->shutdown(1);

            return;
        }

        $this->crashes[$shard->id] = collect($this->crashes[$shard->id] ?? [])
            ->filter(fn (Carbon $time) => $time->isAfter(now()->subMinutes(10)))
            ->push(now());

        $delay = min(5 * 2 ** ($this->crashes[$shard->id]->count() - 1), 300);

        $this->bot->logger->error("Shard {$shard->id} stopped unexpectedly. Restarting in {$delay} seconds.");

        $this->loop->addTimer($delay, fn () => $this->start($shard));
    }

    /**
     * Handle Discord refusing the connection of a shard.
     */
    protected function handleRefusal(ShardProcess $shard, string $reason): void
    {
        $this->bot->logger->error("Discord refused the connection of shard {$shard->id}: {$reason}");

        $this->shutdown(1);
    }
}
