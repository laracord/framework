<?php

namespace Laracord\Facades;

use Illuminate\Support\Facades\Facade;
use Laracord\Sharding\ShardClient;

/**
 * @see ShardClient
 *
 * @method static int id() Get the ID of the current shard
 * @method static int count() Get the number of shards
 * @method static int idFor(\Discord\Parts\Guild\Guild|string $guild) Get the ID of the shard that handles the guild
 * @method static \Illuminate\Support\Collection run(\Closure $callback) Run the callback on every shard
 * @method static \Laracord\Sharding\PendingShard on(int $shard) Use the given shard
 * @method static \Laracord\Sharding\PendingShard forGuild(\Discord\Parts\Guild\Guild|string $guild) Use the shard that handles the guild
 * @method static void broadcast(object $event) Dispatch the event on every shard
 */
class Shard extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return ShardClient::class;
    }
}
