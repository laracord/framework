<?php

namespace Laracord\Tests\Concerns;

use Illuminate\Support\Sleep;
use Symfony\Component\Process\Process;

trait InteractsWithShards
{
    /**
     * The address of the HTTP server.
     */
    protected string $address;

    /**
     * The shard manager process.
     */
    protected ?Process $process = null;

    /**
     * Start the shards using the application at the given path.
     */
    protected function startShards(string $path, int $count): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');

        $this->address = stream_socket_get_name($server, false);

        fclose($server);

        $this->process = new Process([PHP_BINARY, 'laracord', 'bot:boot', "--shards={$count}"], $path, [
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'DISCORD_TOKEN' => 'token',
            'FAKE_DISCORD' => '1',
            'HTTP_SERVER' => $this->address,
        ]);

        $this->process->start();

        $this->waitForOutput('All of the shards are ready.');
    }

    /**
     * Retrieve a page from the first shard.
     */
    protected function get(string $path): mixed
    {
        $content = file_get_contents("http://{$this->address}/{$path}", context: stream_context_create([
            'http' => ['ignore_errors' => true, 'timeout' => 20],
        ]));

        return json_decode($content, true) ?? $content;
    }

    /**
     * Wait for the output of the shards.
     */
    protected function waitForOutput(string $output): void
    {
        $this->assertTrue(
            $this->waitFor(fn () => str_contains($this->process->getIncrementalOutput(), $output)),
            "The shards did not output [{$output}]:\n{$this->process->getOutput()}{$this->process->getErrorOutput()}"
        );
    }

    /**
     * Wait for the condition to be true.
     */
    protected function waitFor(callable $condition): bool
    {
        for ($i = 0; $i < 200; $i++) {
            if ($condition()) {
                return true;
            }

            Sleep::for(100)->milliseconds();
        }

        return false;
    }

    /**
     * Determine if any of the processes are running.
     */
    protected function isRunning(array $processes): bool
    {
        return array_any($processes, fn (int $id) => posix_kill($id, 0));
    }
}
