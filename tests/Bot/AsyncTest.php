<?php

namespace Laracord\Tests\Bot;

use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Facades\Cache;
use Laracord\Commands\SlashCommand;
use Laracord\Foundation\FiberLoop;
use Laracord\Laracord;
use Laracord\Tests\TestCase;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Promise\Promise;
use RuntimeException;

use function React\Async\async;
use function React\Async\await;
use function React\Async\delay;
use function React\Promise\all;

class AsyncTest extends TestCase
{
    /**
     * Create a command that waits before it reads its options.
     */
    protected function waitingCommand(): SlashCommand
    {
        return new class extends SlashCommand
        {
            protected $name = 'greet';

            protected $description = 'Greet someone.';

            protected $options = [
                ['name' => 'who', 'description' => 'Who to greet.', 'type' => Option::STRING],
            ];

            public array $handled = [];

            public function handle(Interaction $interaction): void
            {
                delay($this->value('who') === 'Alice' ? 0.1 : 0.01);

                $this->handled[] = $this->value('who');
            }

            public function autocomplete(): array
            {
                return ['who' => function () {
                    delay(0.01);

                    return ['Alice', 'Bob'];
                }];
            }
        };
    }

    public function test_handlers_can_wait_at_the_same_time(): void
    {
        $bot = $this->boot();
        $finished = [];

        await(all([
            $bot->dispatch(function () use (&$finished) {
                delay(0.05);

                $finished[] = 'slow';
            }),
            $bot->dispatch(function () use (&$finished) {
                delay(0.01);

                $finished[] = 'fast';
            }),
        ]));

        $this->assertSame(['fast', 'slow'], $finished);
        $this->assertFalse($bot->hasRunningHandlers());
    }

    public function test_callbacks_can_wait_at_the_same_time(): void
    {
        $bot = $this->boot();
        $finished = [];

        $loop = $this->app->make(LoopInterface::class);

        $this->app->instance(LoopInterface::class, new FiberLoop(Loop::get()));

        try {
            await(all([
                $bot->async(function () use (&$finished) {
                    delay(0.05);

                    $finished[] = 'slow';
                }),
                $bot->async(function () use (&$finished) {
                    delay(0.01);

                    $finished[] = 'fast';
                }),
            ]));
        } finally {
            $this->app->instance(LoopInterface::class, $loop);
        }

        $this->assertSame(['fast', 'slow'], $finished);
    }

    public function test_promise_callbacks_can_wait_at_the_same_time(): void
    {
        $loop = $this->boot()->getLoop();
        $finished = [];
        $promises = [];

        foreach ([0.05, 0.01] as $seconds) {
            $promises[] = (new Promise(fn (callable $resolve) => $loop->addTimer(0.01, fn () => $resolve(null))))
                ->then(function () use (&$finished, $seconds) {
                    delay($seconds);

                    $finished[] = $seconds;
                });
        }

        await(all($promises));

        $this->assertSame([0.01, 0.05], $finished);
    }

    public function test_failed_handlers_are_reported(): void
    {
        $bot = $this->boot();

        $this->expectExceptionMessage('Something went wrong.');

        $this->perform(fn () => $bot->dispatch(function () {
            delay(0.01);

            throw new RuntimeException('Something went wrong.');
        }));
    }

    public function test_commands_keep_their_options_while_waiting(): void
    {
        $command = $this->waitingCommand();

        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand($command));

        await(all([
            async(fn () => $this->slash('greet', ['who' => 'Alice']))(),
            async(fn () => $this->slash('greet', ['who' => 'Bob']))(),
        ]));

        $this->assertSame(['Bob', 'Alice'], $command->handled);
    }

    public function test_autocomplete_can_wait(): void
    {
        $this->boot(fn (Laracord $bot) => $bot->registerSlashCommand($this->waitingCommand()));

        $this->autocomplete('greet', ['who' => ''])->assertSuggested(['Alice', 'Bob']);
    }

    public function test_the_result_of_a_promise_can_be_cached(): void
    {
        $this->boot();

        $callback = async(function () {
            delay(0.01);

            return 'Hello';
        });

        $this->assertSame('Hello', await(Cache::rememberAsync('remember', 60, $callback)));
        $this->assertSame('Hello', await(Cache::rememberForeverAsync('forever', $callback)));

        $this->assertSame('Hello', Cache::get('remember'));
        $this->assertSame('Hello', Cache::get('forever'));
    }
}
