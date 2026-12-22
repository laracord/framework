<?php

namespace Laracord\Testing\Concerns;

use Closure;
use Discord\Discord;
use Discord\Parts\Channel\Channel;
use Discord\WebSockets\Event;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Laracord\Console\Console;
use Laracord\Discord\Message;
use Laracord\Http\HttpServer;
use Laracord\Http\Middleware\FlushState;
use Laracord\Laracord;
use Laracord\Testing\Fakes\DiscordFake;
use Laracord\Testing\Fakes\DriverFake;
use Laracord\Testing\Fakes\HttpServerFake;
use Laracord\Testing\Fakes\LoopFake;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Promise\Promise;
use React\Stream\ThroughStream;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Throwable;

use function React\Async\await;
use function React\Async\delay;
use function React\Promise\set_rejection_handler;

trait InteractsWithDiscord
{
    use CreatesInteractions, MakesDiscordAssertions;

    /**
     * The current Discord user.
     */
    protected array $discordUser = ['id' => '2', 'username' => 'user'];

    /**
     * The guild member of the current Discord user.
     */
    protected array $discordMember = [];

    /**
     * The current Discord guild.
     */
    protected ?array $discordGuild = ['id' => '100', 'name' => 'Laracord'];

    /**
     * The current Discord channel.
     */
    protected array $discordChannel = ['id' => '200', 'name' => 'general'];

    /**
     * The exceptions reported by the bot.
     *
     * @var Throwable[]
     */
    protected array $reported = [];

    /**
     * Set up the Discord fakes.
     */
    protected function setUpInteractsWithDiscord(): void
    {
        $this->stopLoopOnShutdown();

        config(['discord.token' => 'token']);

        $this->app->instance(LoopInterface::class, new LoopFake(Loop::get()));
        $this->app->singleton(DriverFake::class);
        $this->app->bind(Discord::class, DiscordFake::class);
        $this->app->bind(HttpServer::class, HttpServerFake::class);

        $this->app->singleton(Console::class, fn () => new Console(
            stdio: new ThroughStream,
            laravel: $this->app,
            output: new ConsoleOutput(ConsoleOutput::VERBOSITY_QUIET),
            input: new StringInput(''),
        ));

        $this->app->resolving(Discord::class, fn (DiscordFake $discord) => $this->joinGuild($discord));

        $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) {
            $this->reported[] = $e;
        });

        $this->withoutMiddleware(FlushState::class);
    }

    /**
     * Tear down the Discord fakes.
     */
    protected function tearDownInteractsWithDiscord(): void
    {
        $this->app->make(LoopInterface::class)->cancelTimers();

        Message::flushWebhooks();

        set_rejection_handler(null);
    }

    /**
     * Stop the event loop once the tests are finished.
     */
    protected function stopLoopOnShutdown(): void
    {
        static $registered = false;

        if (! $registered) {
            register_shutdown_function(fn () => Loop::stop());

            $registered = true;
        }
    }

    /**
     * Boot the bot.
     */
    protected function boot(): Laracord
    {
        $bot = $this->bot();

        if (! $bot->isBooted()) {
            $this->perform(fn () => $bot->boot());
        }

        return $bot;
    }

    /**
     * Retrieve the bot instance.
     */
    protected function bot(): Laracord
    {
        return $this->app->make(Laracord::class);
    }

    /**
     * Retrieve the Discord instance.
     */
    protected function discord(): Discord
    {
        return $this->boot()->discord();
    }

    /**
     * Perform an action and throw the exceptions it reports.
     */
    protected function perform(Closure $action): static
    {
        $this->reported = [];

        $action();

        $this->tick();

        for ($i = 0; $i < 100 && $this->bot()->hasRunningHandlers(); $i++) {
            $this->tick(0.01);
        }

        if ($this->reported) {
            throw $this->reported[0];
        }

        return $this;
    }

    /**
     * Run the event loop for the given amount of seconds.
     */
    protected function tick(float $seconds = 0.001): static
    {
        await(new Promise(fn (callable $resolve) => Loop::futureTick(fn () => $resolve(null))));

        delay($seconds);

        return $this;
    }

    /**
     * Set the current Discord user.
     */
    protected function asUser(string|array $user, array $member = []): static
    {
        $this->discordUser = $this->createUser($user);
        $this->discordMember = $member;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if ($user->discord_id) {
            $this->asUser(array_filter([
                'id' => $user->discord_id,
                'username' => $user->username,
            ]));
        }

        return parent::actingAs($user, $guard);
    }

    /**
     * Set the current Discord guild.
     */
    protected function inGuild(string|array $guild): static
    {
        $this->discordGuild = $this->createPart($guild);

        return $this;
    }

    /**
     * Set the current Discord channel.
     */
    protected function inChannel(string|array $channel): static
    {
        $this->discordChannel = $this->createPart($channel);

        return $this;
    }

    /**
     * Leave the current Discord guild for direct messages.
     */
    protected function inDirectMessages(): static
    {
        $this->discordGuild = null;

        return $this->inChannel(['id' => '201', 'type' => Channel::TYPE_DM]);
    }

    /**
     * Join the current Discord guild and channel.
     */
    protected function joinGuild(DiscordFake $discord): void
    {
        if (! $this->discordGuild) {
            return;
        }

        $id = $this->discordGuild['id'];

        if (! $discord->guilds->get('id', $id)) {
            $discord->receive(Event::GUILD_CREATE, [
                ...array_fill_keys([
                    'emojis',
                    'guild_scheduled_events',
                    'presences',
                    'soundboard_sounds',
                    'stage_instances',
                    'stickers',
                    'threads',
                    'voice_states',
                ], []),
                'owner_id' => $discord->id,
                'large' => false,
                'member_count' => 1,
                'members' => [['user' => ['id' => $discord->id, 'username' => $discord->username, 'bot' => true], 'roles' => []]],
                'roles' => [['id' => $id, 'name' => '@everyone', 'permissions' => '3072']],
                'channels' => [],
                ...$this->discordGuild,
            ]);
        }

        if (! $discord->getChannel($this->discordChannel['id'])) {
            $discord->receive(Event::CHANNEL_CREATE, [
                'guild_id' => $id,
                'type' => Channel::TYPE_GUILD_TEXT,
                ...$this->discordChannel,
            ]);
        }
    }

    /**
     * Send a message to the bot as the current Discord user.
     */
    protected function say(string $content, array $attributes = []): static
    {
        preg_match_all('/<@!?(\d+)>/', $content, $mentions);

        $mentions = array_map(fn (string $id) => [
            ...$this->createUser($id),
            ...$this->discordGuild ? ['member' => $this->createMember()] : [],
        ], $mentions[1]);

        return $this->receive(Event::MESSAGE_CREATE, [
            ...$this->createMessage($content),
            'author' => $this->discordUser,
            'mentions' => $mentions,
            ...$this->discordGuild ? ['member' => $this->createMember($this->discordMember)] : [],
            ...$attributes,
        ]);
    }

    /**
     * Receive an event from Discord.
     */
    protected function receive(string $event, array $data = []): static
    {
        $discord = $this->discord();

        return $this->perform(function () use ($discord, $event, $data) {
            $this->joinGuild($discord);

            $discord->receive($event, [
                'guild_id' => $this->discordGuild['id'] ?? null,
                'channel_id' => $this->discordChannel['id'],
                'user_id' => $this->discordUser['id'],
                'user' => $this->discordUser,
                ...$data,
            ]);
        });
    }

    /**
     * Run a registered task.
     */
    protected function runTask(string $task): static
    {
        $instance = $this->boot()->getTask($task);

        if (! $instance) {
            $this->fail("The [{$task}] task is not registered.");
        }

        return $this->perform(fn () => $this->bot()->dispatch(fn () => $this->app->call([$instance, 'handle'])));
    }

    /**
     * Fake the response of the matching Discord requests.
     */
    protected function fakeResponse(string $request, array $response = [], int $status = 200): static
    {
        $this->driver()->fake($request, $response, $status);

        return $this;
    }

    /**
     * Retrieve the fake Discord driver.
     */
    protected function driver(): DriverFake
    {
        return $this->app->make(DriverFake::class);
    }

    /**
     * {@inheritdoc}
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->boot();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * Create the attributes of a Discord part.
     */
    protected function createPart(string|array $part): array
    {
        return is_array($part)
            ? ['id' => DriverFake::snowflake(), ...$part]
            : ['id' => $part, 'name' => $part];
    }

    /**
     * Create the attributes of a Discord user.
     */
    protected function createUser(string|array $user): array
    {
        $user = $this->createPart($user);

        return [
            'username' => "user-{$user['id']}",
            'discriminator' => '0',
            'avatar' => null,
            ...$user,
        ];
    }

    /**
     * Create the attributes of a guild member.
     */
    protected function createMember(array $member = []): array
    {
        return [
            'roles' => [],
            'joined_at' => now()->toIso8601String(),
            'permissions' => '0',
            ...$member,
        ];
    }

    /**
     * Create the attributes of a Discord message.
     */
    protected function createMessage(string|array $message = ''): array
    {
        return [
            'id' => DriverFake::snowflake(),
            'type' => 0,
            'channel_id' => $this->discordChannel['id'],
            'guild_id' => $this->discordGuild['id'] ?? null,
            'timestamp' => now()->toIso8601String(),
            'author' => ['id' => '1', 'username' => 'Laracord', 'bot' => true],
            ...is_array($message) ? $message : ['content' => $message],
        ];
    }
}
