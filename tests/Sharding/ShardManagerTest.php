<?php

namespace Laracord\Tests\Sharding;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laracord\Sharding\ShardException;
use Laracord\Sharding\ShardManager;
use Laracord\Sharding\ShardProcess;
use Laracord\Testing\Fakes\LoopFake;
use Laracord\Tests\Fakes\ShardManagerFake;
use Laracord\Tests\Fakes\ShardProcessFake;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;

class ShardManagerTest extends TestCase
{
    /**
     * The shard manager.
     */
    protected ShardManagerFake $manager;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        ShardProcessFake::$actions = [];

        $this->app->bind(ShardProcess::class, ShardProcessFake::class);

        $this->app->bind(ShardManager::class, function ($app, array $parameters) {
            return $this->manager = $app->make(ShardManagerFake::class, $parameters);
        });

        $this->app->instance(LoopInterface::class, new class(Loop::get()) extends LoopFake
        {
            /**
             * {@inheritdoc}
             */
            public function run(): void
            {
                //
            }
        });
    }

    /**
     * Start the shards.
     */
    protected function start(int|string $count = 'auto', array $limit = [], array $options = []): void
    {
        Http::fake(['*/gateway/bot' => Http::response([
            'shards' => 3,
            'session_start_limit' => [
                'remaining' => 1000,
                'reset_after' => 0,
                'max_concurrency' => 16,
                ...$limit,
            ],
        ])]);

        $bot = $this->bot()->withShards($count, $options);

        $this->perform(fn () => $bot->boot());
    }

    /**
     * Start the shards and make them ready.
     */
    protected function startReady(int|string $count = 'auto'): void
    {
        $this->start($count);

        foreach (range(0, $count === 'auto' ? 2 : $count - 1) as $id) {
            $this->manager->shard($id)->ready();
        }
    }

    public function test_the_recommended_amount_of_shards_is_started(): void
    {
        $this->start();

        $this->assertSame(['start 0', 'start 1', 'start 2'], ShardProcessFake::$actions);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bot token'));
    }

    public function test_the_given_amount_of_shards_is_started(): void
    {
        $this->start('2');

        $this->assertSame(['start 0', 'start 1'], ShardProcessFake::$actions);
    }

    public function test_the_shards_wait_for_discord_to_allow_them_to_connect(): void
    {
        $this->start(limit: ['max_concurrency' => 2]);

        $this->assertSame(['start 0', 'start 1'], ShardProcessFake::$actions);

        $this->tick(0.04);

        $this->assertSame(['start 0', 'start 1', 'start 2'], ShardProcessFake::$actions);
    }

    public function test_the_options_are_passed_to_the_shards(): void
    {
        $this->start(2, options: ['env' => 'testing', 'ansi' => true, 'token' => null]);

        $command = $this->manager->shard(1)->getCommand();

        $this->assertStringContainsString("'--shard-id=1' '--shard-count=2' '--no-migrate' '--env=testing' '--ansi'", $command);
        $this->assertStringNotContainsString('--token', $command);
    }

    public function test_the_environment_file_is_not_passed_to_the_shards(): void
    {
        putenv('LARACORD_FILE=file');
        putenv('LARACORD_SYSTEM=system');

        File::put($this->app->environmentFilePath(), "LARACORD_FILE=file\nLARACORD_SYSTEM=file");

        $this->start();

        $environment = $this->manager->shard(0)->getEnvironment();

        $this->assertArrayNotHasKey('LARACORD_FILE', $environment);
        $this->assertSame('system', $environment['LARACORD_SYSTEM']);

        putenv('LARACORD_FILE');
        putenv('LARACORD_SYSTEM');
    }

    #[DataProvider('failures')]
    #[RunInSeparateProcess]
    public function test_the_shards_cannot_be_started(int|string $count, array $limit, string $message): void
    {
        $this->expectException(ShardException::class);
        $this->expectExceptionMessage($message);

        $this->start($count, $limit);
    }

    /**
     * The reasons the shards cannot be started.
     */
    public static function failures(): array
    {
        return [
            'invalid count' => ['many', [], 'The number of shards must be "auto" or greater than 0.'],
            'connection limit' => ['auto', ['remaining' => 2], 'Discord allows 2 more connections but 3 are required.'],
        ];
    }

    #[RunInSeparateProcess]
    public function test_an_invalid_token_is_refused(): void
    {
        Http::fake(['*/gateway/bot' => Http::response(status: 401)]);

        $this->expectExceptionObject(new ShardException('The Discord bot token is invalid.'));

        $this->bot()->withShards()->boot();
    }

    public function test_the_shards_can_be_restarted(): void
    {
        $this->start(2, ['max_concurrency' => 1]);
        $this->tick(0.06);

        ShardProcessFake::$actions = [];

        $this->bot()->restart();
        $this->tick(0.06);

        $this->assertSame(['stop 0', 'start 0', 'stop 1', 'start 1'], ShardProcessFake::$actions);
    }

    public function test_crashed_shards_are_restarted(): void
    {
        $this->startReady();

        $this->manager->shard(1)->crash();
        $this->assertLogged('Shard 1 stopped unexpectedly. Restarting in 5 seconds.');

        $this->manager->shard(1)->crash();
        $this->assertLogged('Shard 1 stopped unexpectedly. Restarting in 10 seconds.');

        $this->travel(11)->minutes();

        $this->manager->shard(1)->crash();
        $this->assertLogged('Shard 1 stopped unexpectedly. Restarting in 5 seconds.');

        $this->assertNull($this->manager->exitCode);
    }

    public function test_the_bot_stops_when_the_shards_fail_to_start(): void
    {
        $this->start();

        $this->manager->shard(0)->crash();

        $this->assertLogged('Shard 0 failed to start.');
        $this->assertSame(1, $this->manager->exitCode);
    }

    public function test_the_bot_stops_when_discord_refuses_the_connection(): void
    {
        $this->startReady();

        $this->manager->shard(0)->emit('refused', ['reason' => 'Disallowed intent(s)']);

        $this->assertLogged('Discord refused the connection of shard 0: Disallowed intent(s).');
        $this->assertSame(1, $this->manager->exitCode);
    }

    public function test_unresponsive_shards_are_killed(): void
    {
        $this->startReady();

        ShardProcessFake::$actions = [];

        $this->manager->shard(2)->responsive = false;
        $this->manager->ping();

        $this->assertLogged('Shard 2 stopped responding.');
        $this->assertSame(['kill 2'], ShardProcessFake::$actions);
    }

    public function test_the_results_of_every_shard_are_sent_back(): void
    {
        $this->startReady();

        foreach (range(0, 2) as $id) {
            $this->manager->shard($id)->response = "result {$id}";
        }

        $origin = $this->manager->shard(1);

        $origin->emit('call', ['id' => 5, 'callback' => 'callback', 'to' => null]);
        $origin->emit('call', ['id' => 6, 'callback' => 'callback', 'to' => 2]);

        $this->assertSame([
            ['result', ['id' => 5, 'results' => ['result 0', 'result 1', 'result 2']]],
            ['result', ['id' => 6, 'results' => [2 => 'result 2']]],
        ], $origin->messages);
    }

    public function test_the_error_of_a_shard_is_sent_back(): void
    {
        $this->startReady();

        $this->manager->shard(2)->response = new ShardException('Shard 2: Exploded');

        $this->manager->shard(0)->emit('call', ['id' => 1, 'callback' => 'callback', 'to' => null]);

        $this->assertSame([['result', ['id' => 1, 'error' => 'Shard 2: Exploded']]], $this->manager->shard(0)->messages);
    }

    public function test_the_callback_is_not_called_until_every_shard_is_ready(): void
    {
        $this->startReady();

        $this->manager->shard(2)->crash();
        $this->manager->shard(0)->emit('call', ['id' => 1, 'callback' => 'callback', 'to' => null]);

        $this->assertSame([['result', ['id' => 1, 'error' => 'Shard 2 is not ready.']]], $this->manager->shard(0)->messages);
    }

    public function test_events_are_sent_to_the_shards_that_are_ready(): void
    {
        $this->startReady();

        $this->manager->shard(2)->crash();
        $this->manager->shard(0)->emit('broadcast', ['event' => 'event']);

        $this->assertSame([['broadcast', ['event' => 'event']]], $this->manager->shard(0)->messages);
        $this->assertSame([['broadcast', ['event' => 'event']]], $this->manager->shard(1)->messages);
        $this->assertSame([], $this->manager->shard(2)->messages);
    }

    public function test_the_console_input_is_forwarded_to_the_first_shard(): void
    {
        $this->startReady();

        $this->bot()->console()->handle('status --verbose');

        $this->assertSame([['input', ['input' => 'status --verbose']]], $this->manager->shard(0)->messages);

        $this->manager->shard(0)->crash();
        $this->bot()->console()->handle('status');

        $this->assertLogged('Shard 0 is not ready.');
    }

    public function test_the_shards_can_be_stopped_from_the_console(): void
    {
        $this->start();

        $this->bot()->console()->handle('exit');

        $this->assertSame(0, $this->manager->exitCode);
    }
}
