<?php

namespace Laracord\Bot\Concerns;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laracord\Bot\Hook;
use Laracord\Http\Controllers\LoginController;
use Laracord\Http\HttpServer;

trait HasHttpServer
{
    /**
     * The HTTP server instance.
     */
    protected ?HttpServer $httpServer = null;

    /**
     * The HTTP server address.
     */
    protected ?string $httpAddress = null;

    /**
     * Determine if the HTTP server is enabled.
     */
    protected bool $httpEnabled = true;

    /**
     * The HTTP routes.
     */
    public function withRoutes(?callable $callback = null): self
    {
        /** @var Router $router */
        $router = $this->app->make('router');

        if (! is_null($callback)) {
            $callback($router);
        }

        return $this;
    }

    /**
     * Get the registered routes.
     */
    public function getRoutes(): Collection
    {
        return collect($this->app->make('router')->getRoutes()->getRoutes())
            ->reject(fn (Route $route) => $route->named('sanctum.*'))
            ->values();
    }

    /**
     * Determine if any routes are registered.
     */
    public function hasRoutes(): bool
    {
        return $this->getRoutes()->isNotEmpty();
    }

    /**
     * Allow users to log in with Discord.
     */
    public function withLogin(string $redirect = '/'): self
    {
        $this->withMiddleware(fn (Middleware $middleware) => $middleware->redirectGuestsTo(fn () => route('login')));

        return $this->withRoutes(fn (Router $router) => $router
            ->middleware(['web', 'throttle:30,1'])
            ->controller(LoginController::class)
            ->group(function (Router $router) use ($redirect) {
                $router->get('login', 'create')->name('login');
                $router->get('login/callback', 'store')->name('login.callback')->defaults('redirect', $redirect);
                $router->post('logout', 'destroy')->name('logout');
            }));
    }

    /**
     * The HTTP middleware.
     */
    public function withMiddleware(?callable $callback = null): self
    {
        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        /** @var Middleware $middleware */
        $middleware = $this->app->make(Middleware::class);

        if (! is_null($callback)) {
            $callback($middleware);
        }

        $kernel->setGlobalMiddleware($middleware->getGlobalMiddleware());
        $kernel->setMiddlewareGroups($middleware->getMiddlewareGroups());
        $kernel->setMiddlewareAliases($middleware->getMiddlewareAliases());

        if ($priorities = $middleware->getMiddlewarePriority()) {
            $kernel->setMiddlewarePriority($priorities);
        }

        return $this;
    }

    /**
     * Boot the HTTP server.
     */
    protected function bootHttpServer(): self
    {
        if ($this->httpServer || ! $this->isHttpEnabled()) {
            return $this;
        }

        rescue(function () {
            $this->app->booted(function () {
                $this->app['router']->getRoutes()->refreshNameLookups();
                $this->app['router']->getRoutes()->refreshActionLookups();
            });

            $this->httpServer = $this->app->make(HttpServer::class, ['bot' => $this])
                ->setAddress($this->getHttpAddress())
                ->boot();

            if ($this->httpServer->isBooted()) {
                $this->logger->info("HTTP server started on <fg=blue>{$this->httpServer->getAddress()}</>.");

                $this->callHook(Hook::AFTER_HTTP_SERVER_START);
            }
        });

        return $this;
    }

    /**
     * Disable the HTTP server.
     */
    public function disableHttpServer(): self
    {
        $this->httpEnabled = false;

        return $this;
    }

    /**
     * Determine if the HTTP server is enabled.
     */
    public function isHttpEnabled(): bool
    {
        return $this->httpEnabled && $this->isFirstShard() && $this->getHttpAddress();
    }

    /**
     * Set the HTTP server address.
     */
    public function setHttpAddress(string $address): self
    {
        $this->httpAddress = $address;

        return $this;
    }

    /**
     * Get the HTTP server address.
     */
    public function getHttpAddress(): ?string
    {
        $this->httpAddress ??= config('discord.http');

        if (! $this->httpAddress) {
            return null;
        }

        if (Str::startsWith($this->httpAddress, ':')) {
            $this->httpAddress = Str::start($this->httpAddress, '0.0.0.0');
        }

        $host = Str::before($this->httpAddress, ':');
        $port = Str::after($this->httpAddress, ':');

        if (! filter_var($host, FILTER_VALIDATE_IP)) {
            $this->getLogger()->error('Invalid HTTP server address');

            return null;
        }

        if ($port > 65535 || $port < 1) {
            $this->getLogger()->error('Invalid HTTP server port');

            return null;
        }

        return $this->httpAddress;
    }

    /**
     * Get the HTTP server instance.
     */
    public function httpServer(): ?HttpServer
    {
        return $this->httpServer;
    }
}
