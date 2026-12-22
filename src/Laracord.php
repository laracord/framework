<?php

namespace Laracord;

use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laracord\Bot\Concerns;
use Laracord\Bot\Hook;
use Laracord\Discord\Message;
use Throwable;

use function React\Promise\set_rejection_handler;

class Laracord
{
    use Concerns\HasApplicationCommands,
        Concerns\HasAsync,
        Concerns\HasCommandMiddleware,
        Concerns\HasCommands,
        Concerns\HasComponents,
        Concerns\HasConsole,
        Concerns\HasContextMenus,
        Concerns\HasDiscord,
        Concerns\HasEvents,
        Concerns\HasHooks,
        Concerns\HasHttpServer,
        Concerns\HasInteractions,
        Concerns\HasLogger,
        Concerns\HasLoop,
        Concerns\HasPlugins,
        Concerns\HasSlashCommands,
        Concerns\HasTasks,
        Concerns\HasUserModel;

    /**
     * The boot state.
     */
    protected bool $booted = false;

    /**
     * Initialize the Laracord instance.
     */
    public function __construct(public Application $app)
    {
        set_rejection_handler(fn (Throwable $e) => report($e));
    }

    /**
     * Make a new Laracord instance.
     */
    public static function make(Application $app): self
    {
        return new static($app);
    }

    /**
     * Boot the bot.
     */
    public function boot(): void
    {
        if ($this->isBooted()) {
            return;
        }

        $this->registerConsole();
        $this->registerLogger();
        $this->registerSignalHandlers();

        try {
            $this->handleBoot();

            $this->discord->run();
        } catch (Throwable $e) {
            $this->stopLoop();

            throw $e;
        }
    }

    /**
     * Handle the boot process.
     */
    protected function handleBoot(): void
    {
        $this->registerDiscord();

        $this->callHook(Hook::BEFORE_BOOT);

        $this->discord->on('init', function () {
            rescue(fn () => $this->bootApplicationCommands());
            rescue(fn () => $this->bootCommands());
            rescue(fn () => $this->bootEvents());
            rescue(fn () => $this->bootTasks());
            rescue(fn () => $this->bootHttpServer());
            rescue(fn () => $this->handleInteractions());

            $this->booted = true;

            rescue(fn () => $this->callHook(Hook::AFTER_BOOT));

            $this->getLoop()->addTimer(1, fn () => rescue(function () {
                $status = $this
                    ->getStatus()
                    ->map(fn ($count, $type) => "<fg=blue>{$count}</> {$type}")
                    ->implode(', ');

                $status = Str::of($status)
                    ->replaceLast(', ', ', and ')
                    ->whenNotEmpty(fn ($status) => $status->prepend(' with '));

                $name = "<fg=blue>{$this->getName()}</>";

                if ($this->isShard()) {
                    $name .= " <fg=gray>(Shard {$this->getShardId()})</>";
                }

                $this->logger->info("Successfully booted {$name}{$status}.");

                $this
                    ->showCommands()
                    ->showInvite();

                $this->console->newLine()->showPrompt();
            }));
        });
    }

    /**
     * Shutdown the bot.
     */
    public function shutdown(int $code = 0): void
    {
        rescue(fn () => $this->callHook(Hook::BEFORE_SHUTDOWN));
        rescue(fn () => $this->httpServer?->shutdown());
        rescue(fn () => $this->discord?->close(closeLoop: false));

        $this->getLogger()->info("<fg=blue>{$this->getName()}</> is shutting down.");

        $this->stopLoop();

        exit($code);
    }

    /**
     * Restart the bot.
     */
    public function restart(): void
    {
        $this->logger->info("<fg=blue>{$this->getName()}</> is restarting.");

        $this->callHook(Hook::BEFORE_RESTART);

        foreach ($this->tasks as $task) {
            $task->stop();
        }

        $this->discord?->close(closeLoop: false);
        $this->discord = null;

        $this->booted = false;

        Message::flushWebhooks();

        $this->handleBoot();

        $this->discord->once('init', fn () => rescue(fn () => $this->callHook(Hook::AFTER_RESTART)));
    }

    /**
     * Retrieve the bot status collection.
     */
    public function getStatus(): Collection
    {
        return collect([
            'command' => count($this->commands),
            'slash command' => count($this->slashCommands),
            'menu' => count($this->contextMenus),
            'event' => count($this->events),
            'task' => count($this->tasks),
            'interaction' => count($this->interactions),
            'route' => $this->getRoutes()->count(),
        ])->filter()->mapWithKeys(fn ($count, $type) => [Str::plural($type, $count) => $count]);
    }

    /**
     * Retrieve the bot uptime.
     */
    public function getUptime(): Carbon
    {
        return now()->createFromTimestamp(
            defined('LARAVEL_START') ? LARAVEL_START : $_SERVER['REQUEST_TIME_FLOAT']
        );
    }

    /**
     * Determine if the bot is booted.
     */
    public function isBooted(): bool
    {
        return $this->booted;
    }
}
