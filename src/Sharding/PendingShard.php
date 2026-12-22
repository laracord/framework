<?php

namespace Laracord\Sharding;

use Closure;

class PendingShard
{
    /**
     * Create a new pending shard instance.
     */
    public function __construct(protected ShardClient $client, public readonly int $id)
    {
        //
    }

    /**
     * Run the callback on the shard.
     */
    public function run(Closure $callback): mixed
    {
        return $this->client->call($callback, $this->id)->first();
    }
}
