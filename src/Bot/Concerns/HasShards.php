<?php

namespace Laracord\Bot\Concerns;

use Laracord\Sharding\ShardClient;
use Laracord\Sharding\ShardException;
use Laracord\Sharding\ShardManager;

trait HasShards
{
    /**
     * The Discord shard ID.
     */
    protected ?int $shardId = null;

    /**
     * The Discord shard count.
     */
    protected ?int $shardCount = null;

    /**
     * The shard manager.
     */
    protected ?ShardManager $shardManager = null;

    /**
     * Run the bot using multiple shards.
     */
    public function withShards(int|string $count = 'auto', array $options = []): self
    {
        if (windows_os()) {
            throw new ShardException('The shard manager is not supported on Windows.');
        }

        $this->shardManager = $this->app->make(ShardManager::class, [
            'bot' => $this,
            'count' => $count,
            'options' => $options,
        ]);

        return $this;
    }

    /**
     * Set the bot shard ID.
     */
    public function setShard(int $id, int $count): self
    {
        $this->shardId = $id;
        $this->shardCount = $count;

        $this->getLogger()->shareContext(['shard' => $id]);

        return $this;
    }

    /**
     * Determine if the bot is a shard.
     */
    public function isShard(): bool
    {
        return filled($this->shardId) && filled($this->shardCount);
    }

    /**
     * Determine if the bot is the first shard or is not a shard.
     */
    public function isFirstShard(): bool
    {
        return ! $this->shardId;
    }

    /**
     * Get the current shard ID.
     */
    public function getShardId(): ?int
    {
        return $this->shardId;
    }

    /**
     * Get the shard count.
     */
    public function getShardCount(): ?int
    {
        return $this->shardCount;
    }

    /**
     * Get the shard client.
     */
    public function shards(): ShardClient
    {
        return $this->app->make(ShardClient::class);
    }
}
