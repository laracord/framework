<?php

namespace Laracord\Console\Commands;

use Illuminate\Support\Arr;
use Laracord\Laracord;
use Laracord\Sharding\ShardException;
use Throwable;

class BootCommand extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'bot:boot
                            {--token= : The Discord bot token (insecure)}
                            {--shards= : The number of shards to run or "auto" to let Discord decide}
                            {--shard-id= : The Discord bot shard ID}
                            {--shard-count= : The Discord bot shard count}
                            {--no-migrate : Boot without running database migrations}';

    /**
     * The description of the command.
     *
     * @var string
     */
    protected $description = 'Boot the Discord bot';

    /**
     * Execute the console command.
     */
    public function handle(Laracord $bot): int
    {
        if (! $this->option('no-migrate')) {
            $this->callSilent('migrate', ['--force' => true]);
        }

        if (filled($this->option('shard-id')) && filled($this->option('shard-count'))) {
            $bot->setShard(
                id: $this->option('shard-id'),
                count: $this->option('shard-count')
            );
        } elseif ($shards = $this->option('shards') ?? config('discord.shards')) {
            $bot->withShards($shards, Arr::only($this->options(), ['ansi', 'env', 'no-ansi', 'token']));
        }

        if ($this->option('token')) {
            if (! $bot->isShard()) {
                $this->components->alert('Using --token is insecure. Consider using --env instead.');
            }

            $bot->setToken($this->option('token'));
        }

        try {
            $bot->boot();
        } catch (ShardException $e) {
            $bot->getLogger()->error($e->getMessage());

            return static::FAILURE;
        } catch (Throwable $e) {
            if (! $bot->console()) {
                throw $e;
            }

            report($e);

            return static::FAILURE;
        }

        return static::SUCCESS;
    }
}
