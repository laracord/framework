<?php

namespace Laracord\Tests\Http;

use Error;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Exceptions;
use Laracord\Tests\Concerns\InteractsWithHttpServer;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use React\Socket\Connector;

use function React\Async\await;
use function React\Promise\all;
use function React\Promise\Stream\first;

class HttpServerTest extends TestCase
{
    use InteractsWithHttpServer;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->createPublicFiles([
            'hello world.txt' => 'Hello world',
            'index.php' => '<?php // secret',
            '.env' => 'SECRET=secret',
            '.git/config' => 'secret',
            'docs/.env' => 'SECRET=secret',
            '.well-known/discord' => 'dh=hash',
        ]);

        $this->serve(fn () => require __DIR__.'/../Fixtures/routes.php');
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        $this->bot()->httpServer()->shutdown();

        parent::tearDown();
    }

    /**
     * Set the request timeout.
     */
    protected function setTimeout(int $seconds): void
    {
        (fn () => $this->timeout = $seconds)->call($this->bot()->httpServer());
    }

    /**
     * Upload files with the given names.
     */
    protected function upload(array $files): array
    {
        $body = '';

        foreach ($files as $field => $name) {
            $body .= implode("\r\n", [
                '--boundary',
                "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$name}\"",
                'Content-Type: text/plain',
                '',
                $name ? 'Hello' : '',
                '',
            ]);
        }

        return $this->requestJson('POST', 'upload', ['Content-Type' => 'multipart/form-data; boundary=boundary'], "{$body}--boundary--\r\n");
    }

    public function test_requests_contain_their_query_and_headers(): void
    {
        $request = $this->requestJson('GET', 'request?a=1&b[]=2', ['X-Laracord' => 'Hello']);

        $this->assertSame('GET', $request['method']);
        $this->assertSame(['a' => '1', 'b' => ['2']], $request['query']);
        $this->assertSame('Hello', $request['header']);
    }

    #[DataProvider('bodies')]
    public function test_requests_contain_their_body(string $type, string $body): void
    {
        $request = $this->requestJson('POST', 'request?a=1', ['Content-Type' => $type], $body);

        $this->assertSame('POST', $request['method']);
        $this->assertSame(['a' => '1'], $request['query']);
        $this->assertSame(['name' => 'Laracord'], $request['input']);
    }

    /**
     * The HTTP request bodies.
     */
    public static function bodies(): array
    {
        return [
            'form' => ['application/x-www-form-urlencoded', 'name=Laracord'],
            'json' => ['application/json', '{"name":"Laracord"}'],
        ];
    }

    public function test_requests_can_contain_large_bodies(): void
    {
        $name = str_repeat('a', 1024 * 1024);

        $request = $this->requestJson('POST', 'request', ['Content-Type' => 'application/json'], json_encode(['name' => $name]));

        $this->assertSame(['name' => $name], $request['input']);
    }

    public function test_requests_that_are_too_large_are_rejected(): void
    {
        $size = ini_parse_quantity(ini_get('post_max_size'));

        $response = $this->request('POST', 'request', [], str_repeat('a', $size + 1));

        $this->assertSame(413, $response->getStatusCode());
    }

    public function test_requests_can_contain_uploads(): void
    {
        $uploads = $this->upload([
            'file' => 'hello.txt',
            'files[]' => 'world.txt',
        ]);

        $this->assertSame(['hello.txt', 'world.txt'], array_column($uploads, 'name'));

        foreach ($uploads as $upload) {
            $this->assertSame('Hello', $upload['contents']);
            $this->assertTrue($upload['valid']);
            $this->assertFileDoesNotExist($upload['path']);
        }
    }

    public function test_empty_uploads_are_ignored(): void
    {
        $this->assertSame([], $this->upload(['file' => '']));
    }

    #[DataProvider('responses')]
    public function test_responses_contain_their_content(string $path, string $content): void
    {
        $this->expectOutputString('');

        $response = $this->request('GET', $path);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($content, (string) $response->getBody());
    }

    /**
     * The HTTP responses.
     */
    public static function responses(): array
    {
        return [
            'falsy' => ['zero', '0'],
            'stream' => ['stream', 'Hello world'],
            'download' => ['download', 'Hello world'],
            'static file' => ['hello%20world.txt', 'Hello world'],
            'well-known file' => ['.well-known/discord', 'dh=hash'],
        ];
    }

    #[DataProvider('sensitive')]
    public function test_sensitive_files_are_not_served(string $path): void
    {
        $response = $this->request('GET', $path);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringNotContainsString('secret', (string) $response->getBody());
    }

    /**
     * The sensitive files.
     */
    public static function sensitive(): array
    {
        return [
            'php file' => ['index.php'],
            'uppercase php file' => ['INDEX.PHP'],
            'dotfile' => ['.env'],
            'encoded dotfile' => ['%2eenv'],
            'nested dotfile' => ['docs/.env'],
            'dot directory' => ['.git/config'],
            'null byte' => ['hello%20world.txt%00'],
            'directory traversal' => ['%2e%2e%2fcomposer.json'],
        ];
    }

    public function test_requests_can_be_aborted(): void
    {
        $this->assertSame(403, $this->request('GET', 'abort/403')->getStatusCode());
        $this->assertSame(404, $this->request('GET', 'abort/404')->getStatusCode());
        $this->assertSame([], $this->reported);
    }

    public function test_a_failing_route_is_reported(): void
    {
        Exceptions::fake();

        $response = $this->request('GET', 'error');

        $this->assertSame(500, $response->getStatusCode());

        Exceptions::assertReported(fn (Error $e) => $e->getMessage() === 'Route exploded');
    }

    public function test_static_files_can_only_be_read(): void
    {
        $this->assertSame(200, $this->request('HEAD', 'hello%20world.txt')->getStatusCode());
        $this->assertSame(404, $this->request('POST', 'hello%20world.txt')->getStatusCode());
    }

    public function test_requests_do_not_overlap(): void
    {
        $responses = await(all([
            $this->requestAsync('GET', 'slow?name=first'),
            $this->requestAsync('GET', 'slow?name=second'),
        ]));

        $this->assertSame(['first', 'second'], array_map(
            fn (ResponseInterface $response) => (string) $response->getBody(),
            $responses
        ));
    }

    public function test_requests_can_time_out(): void
    {
        $this->setTimeout(1);

        $this->assertSame(200, $this->request('GET', 'zero')->getStatusCode());
        $this->assertSame(503, $this->request('GET', 'never')->getStatusCode());
        $this->assertSame(200, $this->request('GET', 'zero')->getStatusCode());

        $log = $this->output->fetch();

        $this->assertStringContainsString('The request to /never timed out.', $log);
        $this->assertStringNotContainsString('/zero', $log);
    }

    public function test_unfinished_requests_time_out(): void
    {
        $this->setTimeout(1);

        $connection = await((new Connector)->connect($this->address));

        $connection->write("POST /request HTTP/1.1\r\nHost: laracord\r\nContent-Length: 10\r\n\r\n");

        $response = await(first($connection, 'data'));

        $this->assertStringStartsWith('HTTP/1.1 503', $response);
    }

    public function test_middleware_is_not_duplicated_between_requests(): void
    {
        $middleware = clone $this->app->make(Middleware::class);

        $this->request('GET', 'zero');

        $this->assertEquals($middleware, $this->app->make(Middleware::class));
    }
}
