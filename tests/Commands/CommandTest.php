<?php

namespace Laracord\Tests\Commands;

use Discord\Parts\Channel\Message;
use Error;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Exceptions;
use Laracord\Commands\Middleware\ThrottleCommands;
use Laracord\Laracord;
use Laracord\Tests\Concerns\InteractsWithDatabase;
use Laracord\Tests\Fixtures\BlockMiddleware;
use Laracord\Tests\Fixtures\Commands\EchoCommand;
use Laracord\Tests\Fixtures\Commands\ExplodingCommand;
use Laracord\Tests\Fixtures\Models\User;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CommandTest extends TestCase
{
    use InteractsWithDatabase;

    /**
     * Boot the bot with the command.
     */
    protected function register(array $properties = []): EchoCommand
    {
        $command = EchoCommand::with($properties);

        $this->boot(fn (Laracord $bot) => $bot->registerCommand($command));

        return $command;
    }

    public function test_commands_receive_their_arguments(): void
    {
        $command = $this->register();

        $this->say('!echo hello world');

        $this->assertSame([['hello', 'world']], $command->handled);
    }

    public function test_commands_can_be_called_by_an_alias(): void
    {
        $command = $this->register();

        $this->say('!say hello');

        $this->assertSame([['hello']], $command->handled);
    }

    public function test_commands_can_have_multiple_prefixes(): void
    {
        config(['discord.prefix' => ['!', '?']]);

        $command = $this->register();

        $this->say('!echo one');
        $this->say('?echo two');

        $this->assertSame([['one'], ['two']], $command->handled);
    }

    public function test_a_mention_can_be_a_prefix(): void
    {
        config(['discord.prefix' => ['!', '@mention']]);

        $command = new EchoCommand;

        $this->boot(function (Laracord $bot) use ($command) {
            $this->assertSame('!', $bot->getPrefix());

            return $bot->registerCommand($command);
        });

        $this->say("{$this->discord()->user} echo one");

        $this->assertSame([['one']], $command->handled);
    }

    public function test_a_valid_prefix_is_required(): void
    {
        config(['discord.prefix' => '/']);

        $this->expectExceptionMessage('You must provide a valid command prefix.');

        $this->bot()->getPrefixes();
    }

    #[DataProvider('ignored')]
    public function test_other_messages_are_ignored(string $content, string $user = '2'): void
    {
        $command = $this->register();

        $this->asUser($user)->say($content);

        $this->assertSame([], $command->handled);
    }

    /**
     * The ignored messages.
     */
    public static function ignored(): array
    {
        return [
            'missing prefix' => ['echo hello'],
            'space after prefix' => ['! echo hello'],
            'unknown command' => ['!unknown'],
            'own message' => ['!echo hello', 'user' => '1'],
        ];
    }

    public function test_direct_messages_are_ignored(): void
    {
        $command = $this->register();

        $this->inDirectMessages()->say('!echo hello');

        $this->assertSame([], $command->handled);
    }

    public function test_direct_messages_can_be_enabled(): void
    {
        $command = $this->register(['directMessage' => true]);

        $this->inDirectMessages()->say('!echo hello');

        $this->assertSame([['hello']], $command->handled);
    }

    public function test_commands_can_be_limited_to_a_guild(): void
    {
        $command = $this->register(['guild' => '101']);

        $this->say('!echo one');
        $this->inGuild('101')->inChannel('201')->say('!echo two');

        $this->assertSame([['two']], $command->handled);
    }

    public function test_commands_can_be_limited_to_admins(): void
    {
        config(['discord.admins' => ['5']]);

        $command = $this->register(['admin' => true]);

        $this->say('!echo user');
        $this->asUser('5')->say('!echo admin');

        $this->assertSame([['admin']], $command->handled);
    }

    public function test_commands_can_authorize_their_users(): void
    {
        $command = new class extends EchoCommand
        {
            public function authorize(Message $message, array $args): bool
            {
                return $message->author->id === '5' && $args === ['hello'];
            }
        };

        $this->boot(fn (Laracord $bot) => $bot->registerCommand($command));

        $this->say('!echo hello');
        $this->asUser('5')->say('!echo hello')->say('!echo goodbye');

        $this->assertSame([['hello']], $command->handled);
    }

    public function test_commands_can_explain_why_a_user_is_denied(): void
    {
        $command = new class extends EchoCommand
        {
            public function authorize(): Response
            {
                return Response::deny('You need the Moderator role.');
            }
        };

        $this->boot(fn (Laracord $bot) => $bot->registerCommand($command));

        $this->say('!echo hello')->assertMessageSent('You need the Moderator role.');

        $this->assertSame([], $command->handled);
    }

    public function test_admins_can_be_found_by_id(): void
    {
        config(['discord.admins' => ['5']]);

        $command = $this->register();

        $this->assertTrue($command->isAdmin('5'));
        $this->assertFalse($command->isAdmin('2'));
    }

    public function test_admins_can_be_found_in_the_database(): void
    {
        $this->createDatabase();

        User::insert([
            ['discord_id' => '2', 'is_admin' => false],
            ['discord_id' => '5', 'is_admin' => true],
        ]);

        $command = $this->register();

        $this->bot()->withUserModel(User::class);

        $this->assertTrue($command->isAdmin('5'));
        $this->assertFalse($command->isAdmin('2'));
        $this->assertFalse($command->isAdmin('9'));
    }

    public function test_commands_can_be_disabled(): void
    {
        $command = $this->register(['enabled' => false]);

        $this->say('!echo');

        $this->assertSame([], $command->handled);
        $this->assertSame([], $this->bot()->getCommands());
    }

    public function test_commands_respect_their_cooldown(): void
    {
        $command = $this->register(['cooldown' => 60]);

        $this->say('!echo one');
        $this->say('!echo two');
        $this->asUser('3')->say('!echo three');

        $this->assertSame([['one'], ['three']], $command->handled);

        $this->travel(60)->seconds();
        $this->say('!echo four');

        $this->assertSame(['four'], last($command->handled));
    }

    public function test_commands_can_be_stopped_by_middleware(): void
    {
        $command = $this->register(['middleware' => [BlockMiddleware::class.':3']]);

        $this->say('!echo allowed');
        $this->asUser('3')->say('!echo blocked');

        $this->assertSame([['allowed']], $command->handled);
    }

    public function test_commands_can_be_throttled(): void
    {
        config([
            'cache.default' => 'array',
            'cache.stores.array' => ['driver' => 'array'],
        ]);

        $command = $this->register(['middleware' => [ThrottleCommands::class.':1']]);

        $this->say('!echo one');
        $this->say('!echo two');

        $this->assertSame([['one']], $command->handled);
        $this->assertMessageSent('You are being rate limited.');
    }

    public function test_commands_may_be_used_again_once_the_limit_resets(): void
    {
        config([
            'cache.default' => 'array',
            'cache.stores.array' => ['driver' => 'array'],
        ]);

        $command = $this->register(['middleware' => [ThrottleCommands::class.':2']]);

        $this->say('!echo one');

        $this->travel(40)->seconds();
        $this->say('!echo two');

        $this->travel(40)->seconds();
        $this->say('!echo three');

        $this->assertSame([['one'], ['two'], ['three']], $command->handled);
    }

    public function test_a_failing_command_is_reported(): void
    {
        Exceptions::fake();

        $this->boot(fn (Laracord $bot) => $bot->registerCommand(ExplodingCommand::class));

        $this->say('!explode');

        Exceptions::assertReported(fn (Error $e) => $e->getMessage() === 'Command exploded');
    }

    public function test_the_syntax_includes_the_usage(): void
    {
        $command = $this->register();

        $this->assertSame('!echo', $command->getSignature());
        $this->assertSame('!echo `<message>`', $command->getSyntax());
    }
}
