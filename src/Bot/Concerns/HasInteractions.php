<?php

namespace Laracord\Bot\Concerns;

use Discord\Parts\Interactions\Interaction;
use Discord\WebSockets\Event;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laracord\Bot\Hook;
use Laracord\Commands\Middleware\Context;
use Laracord\Commands\Middleware\Middleware;

trait HasInteractions
{
    /**
     * The registered interaction routes.
     */
    protected array $interactions = [];

    /**
     * The interaction middleware.
     */
    protected array $interactionMiddleware = [];

    /**
     * Register the interaction routes.
     */
    public function registerInteractions(string $name, array $routes = []): void
    {
        $routes = collect($routes)
            ->mapWithKeys(fn ($value, $route) => ["{$name}@{$route}" => $value])
            ->all();

        if (! $routes) {
            return;
        }

        $this->interactions = [
            ...$this->interactions,
            ...$routes,
        ];
    }

    /**
     * Get the registered interactions.
     */
    public function getInteractions(): array
    {
        return $this->interactions;
    }

    /**
     * Register an interaction middleware.
     */
    public function registerInteractionMiddleware(string|Middleware $middleware): self
    {
        if (is_string($middleware)) {
            if (! class_exists($middleware)) {
                throw new InvalidArgumentException("Middleware class [{$middleware}] does not exist.");
            }

            if (! is_subclass_of($middleware, Middleware::class)) {
                throw new InvalidArgumentException("Middleware class [{$middleware}] must implement the Middleware interface.");
            }
        }

        $this->interactionMiddleware[] = $middleware;

        return $this;
    }

    /**
     * Register multiple interaction middleware.
     */
    public function registerInteractionMiddlewares(array $middlewares): self
    {
        foreach ($middlewares as $middleware) {
            $this->registerInteractionMiddleware($middleware);
        }

        return $this;
    }

    /**
     * Get the interaction middleware.
     */
    public function getInteractionMiddleware(): array
    {
        return $this->resolveCommandMiddleware($this->interactionMiddleware);
    }

    /**
     * Process the interaction through its middleware stack.
     */
    protected function processInteractionMiddleware(Interaction $interaction, callable $handler): mixed
    {
        $context = new Context(source: $interaction);

        return (new Pipeline($this->app))
            ->send($context)
            ->through($this->getInteractionMiddleware())
            ->then(fn (Context $context) => $handler($context->source));
    }

    /**
     * Retrieve the interaction route path without its parameters.
     */
    protected function getInteractionPath(string $route): string
    {
        return Str::before($route, ':{');
    }

    /**
     * Handle the interaction routes.
     */
    protected function handleInteractions(): self
    {
        $this->discord->on(Event::INTERACTION_CREATE, function (Interaction $interaction) {
            $id = $interaction->data?->custom_id;

            if (blank($id)) {
                return;
            }

            [$dynamic, $static] = collect($this->getInteractions())
                ->partition(fn ($route, $name) => Str::contains($name, '{'));

            if ($route = $static->get($id)) {
                return $this->dispatch(fn () => $this->processInteractionMiddleware($interaction, fn ($interaction) => $route($interaction)));
            }

            $routeName = $dynamic
                ->keys()
                ->filter(fn ($name) => Str::startsWith("{$id}:", "{$this->getInteractionPath($name)}:"))
                ->sortByDesc(fn ($name) => strlen($this->getInteractionPath($name)))
                ->first();

            if (! $routeName) {
                return;
            }

            $route = $dynamic->get($routeName);
            $path = $this->getInteractionPath($routeName);

            $parameters = $id === $path
                ? []
                : explode(':', Str::after($id, "{$path}:"));

            preg_match_all('/\{(.*?)\}/', $routeName, $matches);

            foreach ($matches[1] as $index => $param) {
                if (! Str::endsWith($param, '?') && (! isset($parameters[$index]) || $parameters[$index] === '')) {
                    $this->logger->error("Missing required parameter `{$param}` for interaction route `{$routeName}`.");

                    return;
                }
            }

            $this->dispatch(fn () => $this->processInteractionMiddleware(
                $interaction,
                fn ($interaction) => $route($interaction, ...$parameters)
            ));
        });

        $this->callHook(Hook::AFTER_INTERACTIONS_REGISTERED);

        return $this;
    }
}
