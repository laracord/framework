<?php

namespace Laracord;

use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Cache\Repository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Console\PackageDiscoverCommand;
use Illuminate\Foundation\PackageManifest as BasePackageManifest;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Log\Context\ContextServiceProvider;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\AggregateServiceProvider;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Laracord\Console\Commands;
use Laracord\Console\Console;
use Laracord\Console\Prompts;
use Laracord\Discord\Message;
use Laracord\Http\Kernel;
use Laracord\Http\Providers\RouteServiceProvider;
use Laravel\Tinker\TinkerServiceProvider;
use LaravelZero\Framework\Components\Database\Provider as DatabaseProvider;
use LaravelZero\Framework\Components\Log\Provider as LogProvider;
use Psr\Log\NullLogger;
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
use Symfony\Component\Finder\Finder;

abstract class LaracordServiceProvider extends AggregateServiceProvider
{
    /**
     * The provider class names.
     *
     * @var array
     */
    protected $providers = [
        EncryptionServiceProvider::class,
        HashServiceProvider::class,
        QueueServiceProvider::class,
        RoutingServiceProvider::class,
        TranslationServiceProvider::class,
        ValidationServiceProvider::class,
        ViewServiceProvider::class,
        CookieServiceProvider::class,
        SessionServiceProvider::class,
        MailServiceProvider::class,
        AuthServiceProvider::class,
        ContextServiceProvider::class,
        RouteServiceProvider::class,
        TinkerServiceProvider::class,
    ];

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
        $this->app->singletonIf('log', NullLogger::class);

        $storage = env('STORAGE_PATH', laracord_path('storage', basePath: false));

        $this->app->useStoragePath($storage);

        $this->mergeConfigs();
        $this->createDirectories();

        $this->app->singleton(BasePackageManifest::class, fn () => new PackageManifest(
            new Filesystem,
            laracord_path(basePath: false),
            laracord_path('cache/bootstrap/packages.php'),
        ));

        parent::register();

        foreach ($this->app->make(BasePackageManifest::class)->providers() as $provider) {
            if (! class_exists($provider)) {
                continue;
            }

            $this->app->register($provider);
        }

        AliasLoader::getInstance(
            $this->app->make(BasePackageManifest::class)->aliases()
        );

        $this->registerDatabase();
        $this->registerLoop();
        $this->registerConsole();
        $this->registerLogger();

        $this->app->singleton(KernelContract::class, Kernel::class);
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
            Commands\ConsoleMakeCommand::class,
            Commands\ControllerMakeCommand::class,
            Commands\EventMakeCommand::class,
            Commands\KeyGenerateCommand::class,
            Commands\MakeCommand::class,
            Commands\MakeCommandMiddlewareCommand::class,
            Commands\MakeMenuCommand::class,
            Commands\MakeSlashCommand::class,
            Commands\ModelMakeCommand::class,
            Commands\PromptMakeCommand::class,
            Commands\TaskMakeCommand::class,
            Commands\TokenMakeCommand::class,
            Commands\UpgradeCommand::class,
            PackageDiscoverCommand::class,
        ]);

        $this->registerMacros();
    }

    /**
     * Register the event loop.
     */
    protected function registerLoop(): void
    {
        $this->app->singleton(LoopInterface::class, fn () => Loop::get());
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
     * Register the logger.
     */
    protected function registerLogger(): void
    {
        $this->app->booting(fn () => $this->app->register(LogProvider::class));
    }

    /**
     * Register the default components.
     */
    protected function registerDefaultComponents(Laracord $bot): self
    {
        $bot
            ->discoverCommands(in: app_path('Commands'), for: 'App\\Commands')
            ->discoverSlashCommands(in: app_path('SlashCommands'), for: 'App\\SlashCommands')
            ->discoverContextMenus(in: app_path('Menus'), for: 'App\\Menus')
            ->discoverEvents(in: app_path('Events'), for: 'App\\Events')
            ->discoverTasks(in: app_path('Tasks'), for: 'App\\Tasks')
            ->discoverTasks(in: app_path('Services'), for: 'App\\Services');

        return $this;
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
            Prompts\ClearPrompt::class,
        ]);

        return $this;
    }

    /**
     * Retrieve configuration files from the specified path.
     */
    protected function getConfigs(string $path): array
    {
        $configs = [];

        foreach (Finder::create()->files()->name('*.php')->in($path) as $file) {
            $configs[basename($file->getPathname(), '.php')] = require $file->getPathname();
        }

        return $configs;
    }

    /**
     * Merge the application configuration.
     */
    protected function mergeConfigs(): void
    {
        $base = $this->getConfigs(__DIR__.'/../config');
        $configs = $this->getConfigs($this->app->configPath());

        foreach ($base as $key => $value) {
            $this->app['config']->set($key, array_merge($value, $configs[$key] ?? []));
        }
    }

    /**
     * Create the application directories.
     */
    protected function createDirectories(): void
    {
        $paths = [
            'bootstrap' => laracord_path('cache/bootstrap'),
            'cache' => $this->app['config']->get('cache.stores.file.path'),
            'sessions' => $this->app['config']->get('session.files'),
            'view' => $this->app['config']->get('view.compiled'),
        ];

        foreach ($paths as $path) {
            if (! is_dir($path)) {
                mkdir($path, 0755, true);
            }
        }
    }

    /**
     * Register the Database service provider if needed.
     */
    protected function registerDatabase(): void
    {
        if (! (new DatabaseProvider($this->app))->isAvailable()) {
            $this->app->booting(fn () => $this->app->register(DatabaseProvider::class));
        }
    }

    /**
     * Register the macros.
     */
    protected function registerMacros(): void
    {
        Repository::macro('getAsync', fn (string $key) => Laracord::handleAsync(fn () => $this->get($key)));
        Repository::macro('putAsync', fn (string $key, mixed $value, int $seconds) => Laracord::handleAsync(fn () => $this->put($key, $value, $seconds)));
        Repository::macro('rememberAsync', fn (string $key, int $seconds, callable $callback) => Laracord::handleAsync(fn () => $this->remember($key, $seconds, $callback)));
        Repository::macro('rememberForeverAsync', fn (string $key, callable $callback) => Laracord::handleAsync(fn () => $this->rememberForever($key, $callback)));

        Http::macro('getAsync', fn (string $url, array|string|null $query = []) => Laracord::handleAsync(fn () => Http::get($url, $query)));
        Http::macro('postAsync', fn (string $url, array $data = []) => Laracord::handleAsync(fn () => Http::post($url, $data)));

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
