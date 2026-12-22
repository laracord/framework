<?php

namespace Laracord\Tests\Http;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Laracord\Tests\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Promise\Promise;
use React\Socket\SocketServer;

use function React\Async\await;
use function React\Promise\all;

class StorageTest extends TestCase
{
    /**
     * The server the files are stored on.
     */
    protected SocketServer $socket;

    /**
     * The stored files.
     *
     * @var array<string, string>
     */
    protected array $files = [];

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->socket = new SocketServer('127.0.0.1:0');

        (new HttpServer(function (ServerRequestInterface $request) {
            $path = $request->getUri()->getPath();

            if ($request->getMethod() === 'PUT') {
                $this->files[$path] = (string) $request->getBody();
            }

            $response = isset($this->files[$path])
                ? new Response(body: $request->getMethod() === 'PUT' ? '' : $this->files[$path])
                : new Response(Response::STATUS_NOT_FOUND);

            return new Promise(fn (callable $resolve) => Loop::addTimer(0.1, fn () => $resolve($response)));
        }))->listen($this->socket);
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        $this->socket->close();

        parent::tearDown();
    }

    /**
     * Create a disk that stores its files on the server.
     */
    protected function disk(): Filesystem
    {
        return Storage::build([
            'driver' => 's3',
            'key' => 'key',
            'secret' => 'secret',
            'region' => 'us-east-1',
            'bucket' => 'bucket',
            'endpoint' => str_replace('tcp://', 'http://', $this->socket->getAddress()),
            'use_path_style_endpoint' => true,
            'http' => ['timeout' => 2],
            'retries' => 0,
            'throw' => true,
        ]);
    }

    public function test_remote_files_do_not_block_the_event_loop(): void
    {
        $disk = $this->disk();

        $this->assertTrue(await($disk->putAsync('hello.txt', 'Hello world')));
        $this->assertSame('Hello world', await($disk->getAsync('hello.txt')));
    }

    public function test_remote_files_are_stored_at_the_same_time(): void
    {
        $disk = $this->disk();
        $start = microtime(true);

        await(all(array_map(fn (int $i) => $disk->putAsync("{$i}.txt", 'Hello world'), range(1, 10))));

        $this->assertLessThan(0.9, microtime(true) - $start);
        $this->assertCount(10, $this->files);
    }

    public function test_handlers_can_store_remote_files(): void
    {
        $disk = $this->disk();
        $bot = $this->boot();

        $this->perform(fn () => $bot->dispatch(fn () => $disk->put('hello.txt', 'Hello world')));

        $this->assertSame(['/bucket/hello.txt' => 'Hello world'], $this->files);
    }
}
