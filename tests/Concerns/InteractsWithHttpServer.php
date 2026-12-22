<?php

namespace Laracord\Tests\Concerns;

use Closure;
use Illuminate\Support\Facades\File;
use Laracord\Http\HttpServer;
use Laracord\Http\Middleware\FlushState;
use Laracord\Laracord;
use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Promise\PromiseInterface;

use function React\Async\await;

trait InteractsWithHttpServer
{
    /**
     * The HTTP server address.
     */
    protected string $address;

    /**
     * The cookies of the visitors.
     */
    protected array $cookies = [];

    /**
     * Serve the given routes.
     */
    protected function serve(Closure $routes, ?Closure $configure = null): void
    {
        $this->address = $this->availableAddress();

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'discord.http' => $this->address,
        ]);

        $this->app->offsetUnset(HttpServer::class);
        $this->app->offsetUnset(FlushState::class);

        $this->boot(fn (Laracord $bot) => tap($bot->withRoutes($routes), $configure ?? fn () => null));
    }

    /**
     * Retrieve an available address.
     */
    protected function availableAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);

        fclose($socket);

        return $address;
    }

    /**
     * Create the public files.
     */
    protected function createPublicFiles(array $files): void
    {
        $this->app->usePublicPath("{$this->basePath}/public");

        foreach ($files as $name => $contents) {
            File::ensureDirectoryExists(dirname(public_path($name)));
            File::put(public_path($name), $contents);
        }
    }

    /**
     * Send a request to the HTTP server without waiting for the response.
     */
    protected function requestAsync(string $method, string $path, array $headers = [], string $body = ''): PromiseInterface
    {
        return (new Browser)
            ->withRejectErrorResponse(false)
            ->withFollowRedirects(false)
            ->withTimeout(5)
            ->request($method, "http://{$this->address}/{$path}", $headers, $body);
    }

    /**
     * Send a request to the HTTP server.
     */
    protected function request(string $method, string $path, array $headers = [], string $body = ''): ResponseInterface
    {
        return await($this->requestAsync($method, $path, $headers, $body));
    }

    /**
     * Send a request and decode the response.
     */
    protected function requestJson(string $method, string $path, array $headers = [], string $body = ''): array
    {
        return json_decode((string) $this->request($method, $path, $headers, $body)->getBody(), true);
    }

    /**
     * Send a request to the HTTP server as the given visitor.
     */
    protected function visit(string $path, string $visitor = 'first', string $method = 'GET', array $headers = []): ResponseInterface
    {
        $response = $this->request($method, $path, [
            'Cookie' => implode('; ', $this->cookies[$visitor] ?? []),
            ...$headers,
        ]);

        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            $cookie = strtok($cookie, ';');

            $this->cookies[$visitor][strtok($cookie, '=')] = $cookie;
        }

        return $response;
    }
}
