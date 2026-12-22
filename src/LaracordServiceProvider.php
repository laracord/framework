<?php

namespace Laracord;

use Aws\Handler\Guzzle\GuzzleHandler;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\Repository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laracord\Application as LaracordApplication;
use Laracord\Console\Commands;
use Laracord\Console\Console;
use Laracord\Console\Prompts;
use Laracord\Discord\Message;
use Laracord\Foundation\FiberLoop;
use Laracord\Http\AsyncHandler;
use Laracord\Http\Factory;
use Laracord\Sharding\ShardClient;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Stream\CompositeStream;
use React\Stream\ReadableResourceStream;
use React\Stream\ReadableStreamInterface;
use React\Stream\ThroughStream;
use React\Stream\WritableResourceStream;
use React\Stream\WritableStreamInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Throwable;

use function React\Async\await;
use function React\Promise\resolve;

abstract class LaracordServiceProvider extends ServiceProvider
{
    /**
     * Configure the bot instance.
     */
    abstract public function bot(Laracord $bot): Laracord;

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/discord.php', 'discord');
        $this->mergeConfigFrom(__DIR__.'/../config/logging.php', 'logging.channels');

        $this->registerLoop();
        $this->registerConsole();

        $this->app->singleton(Middleware::class, fn () => new Middleware);

        $this->app->singleton(Laracord::class, fn () => tap(Laracord::make($this->app), function (Laracord $bot) {
            $this
                ->registerDefaultComponents($bot)
                ->registerDefaultPrompts($bot);

            $user = config('auth.providers.users.model');

            if (! class_exists($user)) {
                config(['auth.providers.users.model' => $bot->getUserModel()]);
            }

            $this->app->bind(Message::class, fn () => Message::make($bot));

            return $this->bot($bot);
        }));

        $this->app->singleton(AsyncHandler::class);
        $this->app->singleton(HttpFactory::class, Factory::class);
        $this->app->singleton(ShardClient::class);

        $this->app->alias(Laracord::class, 'bot');
        $this->app->alias(Message::class, 'bot.message');
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->commands([
            Commands\AdminCommand::class,
            Commands\BootCommand::class,
            Commands\BuildCommand::class,
            Commands\ConsoleMakeCommand::class,
            Commands\EventMakeCommand::class,
            Commands\MakeCommand::class,
            Commands\MakeCommandMiddlewareCommand::class,
            Commands\MakeMenuCommand::class,
            Commands\MakeSlashCommand::class,
            Commands\PromptMakeCommand::class,
            Commands\TaskMakeCommand::class,
            Commands\TokenMakeCommand::class,
            Commands\UpgradeCommand::class,
        ]);

        if (! RateLimiter::limiter('api')) {
            RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by(
                $request->user()?->id ?: $request->ip()
            ));
        }

        $this->registerMacros();
    }

    /**
     * Register the event loop.
     */
    protected function registerLoop(): void
    {
        $this->app->singleton(LoopInterface::class, fn () => new FiberLoop(Loop::get()));
        $this->app->alias(LoopInterface::class, 'bot.loop');
    }

    /**
     * Register the console.
     */
    protected function registerConsole(): void
    {
        $this->app->singleton(Console::class, function () {
            $loop = $this->app->make(LoopInterface::class);

            $stdout = $this->createOutputStream($loop);

            $console = new Console(
                stdio: stream_isatty(STDIN)
                    ? new CompositeStream($this->createInputStream($loop), $stdout)
                    : $stdout,
                laravel: $this->app,
                output: new ConsoleOutput,
                input: new StringInput(''),
            );

            if ($console->hasColorSupport()) {
                $console->getOutput()->setDecorated(true);
            }

            // foreach ($this->app->make(ConsoleKernel::class)->all() as $command) {
            //     if ($command instanceof Command) {
            //         $console->addCommand($command);
            //     }
            // }

            $this->app->instance('bot.console', $console);

            return $console;
        });
    }

    /**
     * Create an input stream.
     */
    protected function createInputStream(LoopInterface $loop): ReadableStreamInterface
    {
        if (! windows_os()) {
            return new ReadableResourceStream(STDIN, $loop);
        }

        $stream = new ThroughStream;

        $stream->end();

        return $stream;
    }

    /**
     * Create an output stream.
     */
    protected function createOutputStream(LoopInterface $loop): WritableStreamInterface
    {
        if (! windows_os()) {
            return new WritableResourceStream(STDOUT, $loop);
        }

        $stream = new ThroughStream;

        $stream->on('data', function ($data) {
            fwrite(STDOUT, $data);
        });

        return $stream;
    }

    /**
     * Register the default components.
     */
    protected function registerDefaultComponents(Laracord $bot): self
    {
        $this->discoverComponents($bot, in: app_path(), for: 'App');

        if (! $this->app instanceof LaracordApplication) {
            $this->discoverComponents($bot, in: app_path('Discord'), for: 'App\\Discord');
        }

        $bot->discoverTasks(in: app_path('Services'), for: 'App\\Services');

        return $this;
    }

    /**
     * Discover the components in the given directory.
     */
    protected function discoverComponents(Laracord $bot, string $in, string $for): void
    {
        $bot
            ->discoverCommands(in: "{$in}/Commands", for: "{$for}\\Commands")
            ->discoverSlashCommands(in: "{$in}/SlashCommands", for: "{$for}\\SlashCommands")
            ->discoverContextMenus(in: "{$in}/Menus", for: "{$for}\\Menus")
            ->discoverEvents(in: "{$in}/Events", for: "{$for}\\Events")
            ->discoverTasks(in: "{$in}/Tasks", for: "{$for}\\Tasks");
    }

    /**
     * Register the default console prompts.
     */
    protected function registerDefaultPrompts(Laracord $bot): self
    {
        $bot->registerPrompts([
            Prompts\ExitPrompt::class,
            Prompts\HelpPrompt::class,
            Prompts\InvitePrompt::class,
            Prompts\RestartPrompt::class,
            Prompts\StatusPrompt::class,
            Prompts\VersionPrompt::class,
            Prompts\ClearPrompt::class,
        ]);

        return $this;
    }

    /**
     * Register the macros.
     */
    protected function registerMacros(): void
    {
        Repository::macro('getAsync', fn (string $key) => Laracord::handleAsync(fn () => $this->get($key)));
        Repository::macro('putAsync', fn (string $key, mixed $value, int $seconds) => Laracord::handleAsync(fn () => $this->put($key, $value, $seconds)));
        Repository::macro('rememberAsync', fn (string $key, int $seconds, callable $callback) => Laracord::handleAsync(fn () => $this->remember($key, $seconds, fn () => await(resolve($callback())))));
        Repository::macro('rememberForeverAsync', fn (string $key, callable $callback) => Laracord::handleAsync(fn () => $this->rememberForever($key, fn () => await(resolve($callback())))));

        foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
            PendingRequest::macro("{$method}Async", fn (string $url, array|string|null $data = []) => Laracord::handleAsync(function () use ($method, $url, $data) {
                $response = $this->async()->{$method}($url, $data)->wait();

                return $response instanceof Throwable
                    ? throw $response
                    : $response;
            }));
        }

        $this->callAfterResolving('filesystem', fn (FilesystemManager $manager) => $manager->extend(
            's3',
            fn (Application $app, array $config) => $manager->createS3Driver($config + [
                'http_handler' => new GuzzleHandler(new Client([
                    'handler' => HandlerStack::create($app->make(AsyncHandler::class)),
                ])),
            ])
        ));

        File::macro('getAsync', fn (string $path) => Laracord::handleAsync(fn () => File::get($path)));
        File::macro('putAsync', fn (string $path, mixed $contents) => Laracord::handleAsync(fn () => File::put($path, $contents)));

        FilesystemAdapter::macro('getAsync', fn (string $path) => Laracord::handleAsync(fn () => $this->get($path)));
        FilesystemAdapter::macro('putAsync', fn (string $path, mixed $contents) => Laracord::handleAsync(fn () => $this->put($path, $contents)));

        Date::macro('toDiscord', function (string $format = 'R') {
            $format = match ($format) {
                't', 'T', 'd', 'D', 'f', 'F', 'R' => $format,
                default => 'R',
            };

            return "<t:{$this->timestamp}:{$format}>";
        });
    }
}
