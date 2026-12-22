<?php

namespace Laracord\Tests\Fakes;

use Laracord\Sharding\ShardManager;

class ShardManagerFake extends ShardManager
{
    /**
     * {@inheritdoc}
     */
    protected float $interval = 0.02;

    /**
     * The exit code.
     */
    public ?int $exitCode = null;

    /**
     * {@inheritdoc}
     */
    public function shutdown(int $code = 0): void
    {
        $this->exitCode = $code;
    }

    /**
     * {@inheritdoc}
     */
    public function ping(): void
    {
        parent::ping();
    }

    /**
     * Get the shard with the given ID.
     */
    public function shard(int $id): ShardProcessFake
    {
        return $this->shards[$id];
    }
}
