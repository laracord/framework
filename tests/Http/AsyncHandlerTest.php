<?php

namespace Laracord\Tests\Http;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Promise\Promise;
use React\Socket\SocketServer;

use function React\Async\await;
use function React\Promise\all;

class AsyncHandlerTest extends TestCase
{
    /**
     * The server the requests are sent to.
     */
    protected SocketServer $socket;

    /**
     * The URL of the server.
     */
    protected string $url;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->socket = new SocketServer('127.0.0.1:0');
        $this->url = str_replace('tcp://', 'http://', $this->socket->getAddress());

        (new HttpServer(function (ServerRequestInterface $request) {
            $response = Response::json([
                'method' => $request->getMethod(),
                'query' => $request->getQueryParams(),
                'body' => json_decode((string) $request->getBody(), true),
                'token' => $request->getHeaderLine('Authorization'),
            ]);

            if ($request->getUri()->getPath() === '/missing') {
                $response = $response->withStatus(404);
            }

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

    public function test_requests_do_not_block_the_event_loop(): void
    {
        $response = await(Http::timeout(2)->getAsync($this->url, ['name' => 'Alice']));

        $this->assertSame(['name' => 'Alice'], $response->json('query'));
    }

    public function test_requests_are_sent_at_the_same_time(): void
    {
        $start = microtime(true);

        $responses = await(all(array_map(
            fn (int $i) => Http::timeout(2)->getAsync($this->url, ['id' => $i]),
            range(1, 10)
        )));

        $this->assertLessThan(0.9, microtime(true) - $start);
        $this->assertEquals(range(1, 10), array_map(fn ($response) => $response->json('query.id'), $responses));
    }

    public function test_regular_requests_do_not_block_other_handlers(): void
    {
        $bot = $this->boot();
        $ids = [];
        $handlers = [];
        $start = microtime(true);

        foreach (range(1, 10) as $id) {
            $handlers[] = $bot->dispatch(function () use (&$ids, $id) {
                $ids[] = Http::timeout(2)->get($this->url, ['id' => $id])->json('query.id');
            });
        }

        await(all($handlers));

        $this->assertEqualsCanonicalizing(range(1, 10), $ids);
        $this->assertLessThan(0.9, microtime(true) - $start);
    }

    public function test_responses_can_be_streamed(): void
    {
        $server = proc_open([PHP_BINARY, '-r', <<<'PHP'
            $server = stream_socket_server('tcp://127.0.0.1:0');
            echo stream_socket_get_name($server, false).PHP_EOL;
            $client = stream_socket_accept($server, 5);
            fread($client, 1024);
            fwrite($client, "HTTP/1.1 200 OK\r\nConnection: close\r\n\r\nHello");
            sleep(2);
        PHP], [1 => ['pipe', 'w']], $pipes);

        $url = 'http://'.trim(fgets($pipes[1]));
        $start = microtime(true);

        $response = Http::withOptions(['stream' => true])->get($url);

        $this->assertSame('Hello', $response->toPsrResponse()->getBody()->read(5));
        $this->assertLessThan(1, microtime(true) - $start);

        proc_terminate($server);
    }

    public function test_requests_can_be_configured(): void
    {
        $response = await(Http::timeout(2)->withToken('secret')->postAsync($this->url, ['name' => 'Alice']));

        $this->assertSame('POST', $response->json('method'));
        $this->assertSame(['name' => 'Alice'], $response->json('body'));
        $this->assertSame('Bearer secret', $response->json('token'));
    }

    public function test_failed_responses_are_received(): void
    {
        $this->assertTrue(await(Http::timeout(2)->getAsync("{$this->url}/missing"))->notFound());
    }

    public function test_connection_failures_are_rejected(): void
    {
        $this->socket->close();

        $this->expectException(ConnectionException::class);

        await(Http::timeout(2)->getAsync($this->url));
    }

    #[TestWith(['get'])]
    #[TestWith(['post'])]
    #[TestWith(['put'])]
    #[TestWith(['patch'])]
    #[TestWith(['delete'])]
    public function test_every_method_is_supported(string $method): void
    {
        $response = await(Http::timeout(2)->{"{$method}Async"}($this->url));

        $this->assertSame(strtoupper($method), $response->json('method'));
    }

    public function test_requests_can_be_faked(): void
    {
        Http::fake(['*' => Http::response(['name' => 'Alice'])]);

        $this->assertSame('Alice', await(Http::getAsync($this->url))->json('name'));

        Http::assertSent(fn (Request $request) => $request->url() === $this->url);
    }
}
