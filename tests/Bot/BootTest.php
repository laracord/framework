<?php

namespace Laracord\Tests\Bot;

use Discord\WebSockets\Op;
use Error;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Laracord\Bot\Hook;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Tasks\Counter;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use TypeError;

use function React\Async\await;
use function React\Async\delay;

class BootTest extends TestCase
{
    public function test_the_bot_is_booted_once_discord_is_ready(): void
    {
        $this->assertFalse($this->bot()->isBooted());

        $this->boot();

        $this->assertTrue($this->bot()->isBooted());
    }

    public function test_the_boot_message_does_not_require_any_components(): void
    {
        $this->boot();

        delay(1.1);

        $this->assertLogged("Successfully booted {$this->bot()->getName()}.");
    }

    #[RunInSeparateProcess]
    public function test_a_failure_before_booting_is_thrown(): void
    {
        $this->expectExceptionMessage('Boot exploded');

        $this->boot(fn (Laracord $bot) => $bot->registerHook(
            Hook::BEFORE_BOOT,
            fn () => throw new Error('Boot exploded')
        ));
    }

    public function test_a_failure_while_booting_does_not_prevent_the_remaining_steps(): void
    {
        Exceptions::fake();

        $bot = $this->boot(fn (Laracord $bot) => $bot
            ->registerTask(Counter::class)
            ->registerHook(
                Hook::AFTER_COMMANDS_REGISTERED,
                fn () => throw new Error('Hook exploded')
            )
        );

        Exceptions::assertReported(fn (Error $e) => $e->getMessage() === 'Hook exploded');

        $this->assertTrue($bot->isBooted());
        $this->assertTrue($bot->getTask('Counter')->isBooted());
    }

    public function test_hooks_are_called_while_booting(): void
    {
        config(['discord.http' => ':8080']);

        $hooks = [];

        $this->boot(function (Laracord $bot) use (&$hooks) {
            foreach (Hook::cases() as $hook) {
                $bot->registerHook($hook, function () use (&$hooks, $hook) {
                    $hooks[] = $hook;
                });
            }

            return $bot->withRoutes(fn () => Route::get('/', fn () => 'Hello world!'));
        });

        $this->assertSame([
            Hook::BEFORE_BOOT,
            Hook::AFTER_APPLICATION_COMMANDS_REGISTERED,
            Hook::AFTER_COMMANDS_REGISTERED,
            Hook::AFTER_EVENTS_REGISTERED,
            Hook::AFTER_TASKS_REGISTERED,
            Hook::AFTER_HTTP_SERVER_START,
            Hook::AFTER_INTERACTIONS_REGISTERED,
            Hook::AFTER_BOOT,
        ], $hooks);
    }

    public function test_the_bot_can_be_restarted(): void
    {
        $hooks = [];

        $bot = $this->boot(function (Laracord $bot) use (&$hooks) {
            foreach ([Hook::AFTER_BOOT, Hook::BEFORE_RESTART, Hook::AFTER_RESTART] as $hook) {
                $bot->registerHook($hook, function () use (&$hooks, $hook) {
                    $hooks[] = $hook;
                });
            }

            return $bot;
        });

        $discord = $bot->discord();

        $bot->restart();

        $this->assertNotSame($discord, $bot->discord());
        $this->assertFalse($bot->isBooted());

        $this->tick();

        $this->assertTrue($bot->isBooted());

        $this->assertSame([
            Hook::AFTER_BOOT,
            Hook::BEFORE_RESTART,
            Hook::AFTER_BOOT,
            Hook::AFTER_RESTART,
        ], $hooks);
    }

    public function test_the_bot_stops_when_discord_refuses_the_connection(): void
    {
        $bot = new class($this->app) extends Laracord
        {
            public ?int $exitCode = null;

            public function shutdown(int $code = 0): void
            {
                $this->exitCode = $code;
            }
        };

        $this->app->instance(Laracord::class, $bot);

        $this->boot();

        $bot->discord->emit('disconnected', [Op::CLOSE_ABNORMAL, 'Connection lost.', $bot->discord]);
        $this->assertNull($bot->exitCode);

        $bot->discord->emit('disconnected', [Op::CLOSE_INVALID_TOKEN, 'Authentication failed.', $bot->discord]);
        $this->assertLogged('Discord refused the connection: Authentication failed.');
        $this->assertSame(1, $bot->exitCode);
    }

    public function test_the_voice_client_is_disabled_by_default(): void
    {
        config(['discord.options' => []]);

        $this->assertTrue($this->bot()->getOptions()['disableVoiceClient']);
    }

    public function test_the_voice_client_can_be_enabled(): void
    {
        config(['discord.options' => ['disableVoiceClient' => false]]);

        $this->assertFalse($this->bot()->getOptions()['disableVoiceClient']);
    }

    public function test_an_async_failure_rejects_the_promise(): void
    {
        $this->expectException(TypeError::class);

        await($this->bot()->async(fn () => throw new TypeError));
    }

    public function test_only_the_first_shard_starts_the_http_server(): void
    {
        config(['discord.http' => ':8080']);

        $this->assertTrue($this->bot()->setShard(0, 2)->isHttpEnabled());
        $this->assertFalse($this->bot()->setShard(1, 2)->isHttpEnabled());
    }
}
