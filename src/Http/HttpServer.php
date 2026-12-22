<?php

namespace Laracord\Http;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laracord\Bot\Hook;
use Laracord\Http\Handlers\StaticFileHandler;
use Laracord\Http\Middleware\AuthorizeAdmin;
use Laracord\Http\Middleware\AuthorizeToken;
use Laracord\Http\Middleware\FlushState;
use Laracord\Laracord;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use React\Http\HttpServer as Server;
use React\Http\Message\Response;
use React\Http\Middleware\LimitConcurrentRequestsMiddleware;
use React\Http\Middleware\RequestBodyBufferMiddleware;
use React\Http\Middleware\RequestBodyParserMiddleware;
use React\Http\Middleware\StreamingRequestMiddleware;
use React\Promise\Promise;
use React\Promise\PromiseInterface;
use React\Socket\SocketServer;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

use function React\Async\async;
use function React\Promise\resolve;

class HttpServer
{
    /**
     * The HTTP server instance.
     */
    protected ?Server $server = null;

    /**
     * The socket server instance.
     */
    protected SocketServer $socket;

    /**
     * The server address.
     */
    protected string $address = '';

    /**
     * Determine if the server is booted.
     */
    protected bool $booted = false;

    /**
     * The maximum duration of a request in seconds.
     */
    protected int $timeout = 60;

    /**
     * The static file handler instance.
     */
    protected ?StaticFileHandler $staticFileHandler = null;

    /**
     * Create a new server instance.
     */
    public function __construct(protected Laracord $bot)
    {
        //
    }

    /**
     * Make a new server instance.
     */
    public static function make(Laracord $bot): self
    {
        return new static($bot);
    }

    /**
     * Boot the HTTP server.
     */
    public function boot(): self
    {
        if (! $this->getAddress() || ! Route::getRoutes()->getRoutes()) {
            return $this;
        }

        $this->configureMiddleware();

        $this->socket = new SocketServer($this->getAddress(), [], $this->bot->getLoop());

        $this->getServer()->listen($this->socket);

        $this->booted = true;

        return $this;
    }

    /**
     * Shutdown the HTTP server.
     */
    public function shutdown(): void
    {
        if (! $this->isBooted()) {
            return;
        }

        $this->bot->callHook(Hook::BEFORE_HTTP_SERVER_STOP);

        $this->getServer()->removeAllListeners();
        $this->getSocket()->close();

        $this->booted = false;

        $this->bot->logger->info('The HTTP server has been shutdown');
    }

    /**
     * Retrieve the HTTP server instance.
     */
    public function getServer(): Server
    {
        if ($this->server) {
            return $this->server;
        }

        return $this->server = new Server(
            $this->bot->getLoop(),
            new StreamingRequestMiddleware,
            new LimitConcurrentRequestsMiddleware($this->getConcurrency()),
            $this->limitDuration(...),
            new RequestBodyBufferMiddleware,
            new RequestBodyParserMiddleware,
            $this->handleRequest(...),
            new LimitConcurrentRequestsMiddleware(1),
            $this->limitDuration(...),
            async($this->handleLaravelRequest(...)),
        );
    }

    /**
     * Limit the duration of a request.
     */
    protected function limitDuration(ServerRequestInterface $request, callable $next): PromiseInterface
    {
        $promise = new Promise(function (callable $resolve, callable $reject) use ($request, $next) {
            $response = resolve($next($request));

            $timer = $this->bot->getLoop()->addTimer($this->timeout, function () use ($request, $response, $resolve) {
                $this->bot->logger->warning("The request to <fg=yellow>{$request->getUri()->getPath()}</> timed out.");

                $resolve(new Response(Response::STATUS_SERVICE_UNAVAILABLE));

                $response->cancel();
            });

            $response
                ->then($resolve, $reject)
                ->finally(fn () => $this->bot->getLoop()->cancelTimer($timer));
        });

        return $promise->catch(fn (Throwable $e) => $this->handleError($e));
    }

    /**
     * Handle a request.
     */
    protected function handleRequest(ServerRequestInterface $request, callable $next): PromiseInterface
    {
        return $this->handleStaticFile($request)
            ->then(fn (?Response $response) => $response ?? $next($request));
    }

    /**
     * Retrieve the number of requests that fit in memory.
     */
    protected function getConcurrency(): int
    {
        $memory = ini_parse_quantity(ini_get('memory_limit'));
        $size = ini_parse_quantity(ini_get('post_max_size'));

        return $memory > 0 && $size > 0
            ? max(1, intdiv($memory, $size * 2))
            : 100;
    }

    /**
     * Handle a Laravel request through the kernel.
     */
    protected function handleLaravelRequest(ServerRequestInterface $request): Response
    {
        $files = $this->createUploadedFiles($request->getUploadedFiles());

        $request = Request::createFromBase(
            (new HttpFoundationFactory)->createRequest($request->withUploadedFiles([]))
        );

        $request->files->replace($files);
        $request->server->set('CONTENT_LENGTH', $request->headers->get('Content-Length'));

        $this->bot->app->instance('request', $request);

        /** @var \Laracord\Http\Kernel $kernel */
        $kernel = $this->bot->app->make(Kernel::class);

        try {
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return new Response(
                $response->getStatusCode(),
                $response->headers->allPreserveCase(),
                $this->getResponseContent($response)
            );
        } catch (Throwable $e) {
            return $this->handleError($e);
        } finally {
            $this->deleteUploadedFiles($request);
        }
    }

    /**
     * Create the uploaded files for the request.
     */
    protected function createUploadedFiles(array $files): array
    {
        return collect($files)
            ->reject(fn ($file) => $file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_NO_FILE)
            ->map(function ($file) {
                if (is_array($file)) {
                    return $this->createUploadedFiles($file);
                }

                $path = tempnam(sys_get_temp_dir(), 'laracord');

                if ($file->getError() === UPLOAD_ERR_OK) {
                    File::put($path, (string) $file->getStream());
                }

                return new UploadedFile(
                    $path,
                    $file->getClientFilename() ?? '',
                    $file->getClientMediaType(),
                    $file->getError(),
                    test: true,
                );
            })
            ->all();
    }

    /**
     * Delete the uploaded files for the request.
     */
    protected function deleteUploadedFiles(Request $request): void
    {
        foreach (Arr::flatten($request->allFiles()) as $file) {
            File::delete($file->getPathname());
        }
    }

    /**
     * Configure the Laravel middleware.
     */
    protected function configureMiddleware(): void
    {
        $this->bot->withMiddleware(function (Middleware $middleware) {
            $middleware
                ->remove([PreventRequestsDuringMaintenance::class])
                ->append([FlushState::class])
                ->api([
                    AuthorizeToken::class,
                ])
                ->alias([
                    'auth.token' => AuthorizeToken::class,
                    'admin' => AuthorizeAdmin::class,
                ]);
        });

        if ($this->bot->app->bound('livewire')) {
            $this->bot->app->make('livewire')->addPersistentMiddleware([
                AuthorizeAdmin::class,
                AuthorizeToken::class,
            ]);
        }
    }

    /**
     * Get the response content from a Laravel response.
     */
    protected function getResponseContent(SymfonyResponse $response): string
    {
        $content = $response->getContent();

        if ($content !== false) {
            return $content;
        }

        $content = '';

        ob_start(function (string $buffer) use (&$content) {
            $content .= $buffer;

            return '';
        });

        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
        }

        return $content;
    }

    /**
     * Handle a static file request.
     */
    protected function handleStaticFile(ServerRequestInterface $request): PromiseInterface
    {
        if (! $this->staticFileHandler) {
            $this->staticFileHandler = new StaticFileHandler;
        }

        return $this->staticFileHandler->handle($request);
    }

    /**
     * Handle an error response.
     */
    protected function handleError(Throwable $e): Response
    {
        $message = 'Internal Server Error';

        if (! app()->isProduction()) {
            $message = Str::finish($message, ": {$e->getMessage()}");
        }

        report($e);

        return new Response(
            500,
            ['Content-Type' => 'application/json'],
            json_encode(['code' => 500, 'message' => $message])
        );
    }

    /**
     * Retrieve the socket server instance.
     */
    public function getSocket(): SocketServer
    {
        return $this->socket;
    }

    /**
     * Set the server address.
     */
    public function setAddress(string $address): self
    {
        $this->address = $address;

        return $this;
    }

    /**
     * Retrieve the server address.
     */
    public function getAddress(): ?string
    {
        return $this->address;
    }

    /**
     * Determine if the server is booted.
     */
    public function isBooted(): bool
    {
        return $this->booted;
    }
}
