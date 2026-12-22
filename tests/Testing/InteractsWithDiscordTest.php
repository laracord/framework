<?php

namespace Laracord\Tests\Testing;

use Discord\Parts\Channel\Message;
use Discord\Parts\User\Member;
use Discord\WebSockets\Event;
use Error;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Laracord\Laracord;
use Laracord\Tests\Concerns\InteractsWithDatabase;
use Laracord\Tests\Fixtures\Models\User;
use Laracord\Tests\Fixtures\Tasks\Counter;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\AssertionFailedError;

use function React\Async\await;
use function React\Async\delay;

class InteractsWithDiscordTest extends TestCase
{
    use InteractsWithDatabase;

    /**
     * The messages received by the bot.
     *
     * @var Message[]
     */
    protected array $messages = [];

    /**
     * Listen for the messages received by the bot.
     */
    protected function listen(): void
    {
        $this->discord()->on(Event::MESSAGE_CREATE, function (Message $message) {
            $this->messages[] = $message;
        });
    }

    public function test_the_bot_is_booted_when_needed(): void
    {
        $this->assertFalse($this->bot()->isBooted());

        $this->say('Hello');

        $this->assertTrue($this->bot()->isBooted());
    }

    public function test_the_bot_can_be_booted_without_an_application(): void
    {
        rmdir("{$this->basePath}/app");
        unlink("{$this->basePath}/composer.json");

        $this->assertTrue($this->boot()->isBooted());
        $this->assertSame('App\\', $this->app->getNamespace());
    }

    public function test_requests_are_never_sent_to_discord(): void
    {
        $this->discord();

        $this->assertRequestSent('GET applications/@me');
        $this->assertSame('token', $this->bot()->getToken());
    }

    public function test_the_presence_can_be_updated(): void
    {
        $this->discord()->updatePresence(status: 'idle');

        $this->assertNothingSent();
    }

    public function test_messages_are_received(): void
    {
        $this->listen();

        $this->say('Hello <@5>');

        [$message] = $this->messages;

        $this->assertSame('Hello <@5>', $message->content);
        $this->assertSame('2', $message->author->id);
        $this->assertSame('2', $message->member->id);
        $this->assertSame('100', $message->guild->id);
        $this->assertSame('general', $message->channel->name);
        $this->assertSame('5', $message->mentions->first()->id);
        $this->assertSame('5', $message->guild->members->get('id', '5')->id);
        $this->assertTrue($message->timestamp->isCurrentMinute());
    }

    public function test_messages_can_be_received_from_another_member(): void
    {
        $this->listen();

        $this->inGuild(['id' => '101', 'name' => 'Staff', 'roles' => [
            ['id' => '101', 'name' => '@everyone', 'permissions' => '0'],
            ['id' => '500', 'name' => 'Moderator', 'permissions' => '2'],
        ]]);

        $this->inChannel('201')->asUser(['id' => '5', 'username' => 'alice'], ['roles' => ['500']])->say('Hello');

        [$message] = $this->messages;

        $this->assertSame('alice', $message->author->username);
        $this->assertSame('Staff', $message->guild->name);
        $this->assertSame('201', $message->channel->id);
        $this->assertTrue($message->member->getPermissions()->kick_members);
        $this->assertFalse($message->member->getPermissions()->ban_members);
    }

    public function test_direct_messages_can_be_received(): void
    {
        $this->listen();

        $this->inDirectMessages()->say('Hello');

        [$message] = $this->messages;

        $this->assertNull($message->guild);
        $this->assertTrue($message->channel->is_private);
    }

    public function test_events_can_be_received(): void
    {
        $member = null;

        $this->discord()->on(Event::GUILD_MEMBER_ADD, function (Member $joined) use (&$member) {
            $member = $joined;
        });

        $this->asUser('5')->receive(Event::GUILD_MEMBER_ADD);

        $this->assertSame('5', $member->id);
        $this->assertSame('Laracord', $member->guild->name);
    }

    public function test_exceptions_are_thrown(): void
    {
        $this->discord()->on(Event::MESSAGE_CREATE, fn () => rescue(fn () => throw new Error('Event exploded')));

        $this->expectExceptionMessage('Event exploded');

        $this->say('Hello');
    }

    public function test_exceptions_can_be_faked(): void
    {
        Exceptions::fake();

        $this->discord()->on(Event::MESSAGE_CREATE, fn () => rescue(fn () => throw new Error('Event exploded')));

        $this->say('Hello');

        Exceptions::assertReported(Error::class);
    }

    public function test_tasks_can_be_run(): void
    {
        $this->boot(fn (Laracord $bot) => $bot->registerTask($task = new Counter));

        $this->runTask(Counter::class)->runTask('Counter');

        $this->assertCount(2, $this->bot()->getTask('Counter')->handled);
    }

    public function test_tasks_must_be_registered(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('The [Missing] task is not registered.');

        $this->runTask('Missing');
    }

    public function test_responses_can_be_faked(): void
    {
        $this->fakeResponse('GET users/*', ['id' => '5', 'username' => 'alice']);
        $this->fakeResponse('GET users/6', ['message' => 'Unknown User'], status: 404);

        $users = $this->discord()->users;

        $this->assertSame('alice', await($users->fetch('5'))->username);

        $this->expectExceptionMessage('Unknown User');

        await($users->fetch('6'));
    }

    public function test_sent_messages_can_be_used(): void
    {
        $message = await($this->message('Hello')->button('Wave', id: 'wave')->send('200'));

        $this->assertSame('Hello', $message->embeds->first()->description);

        $message->edit($this->message('Goodbye')->build());

        $this->assertRequestSent("PATCH channels/200/messages/{$message->id}");
        $this->assertMessageEdited('Goodbye');
    }

    public function test_callbacks_can_be_awaited(): void
    {
        $bot = $this->boot();

        $this->assertSame('Hello', await($bot->async(function () {
            delay(0.001);

            return 'Hello';
        })));
    }

    public function test_pages_can_be_visited(): void
    {
        $this->createDatabase();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'discord.http' => ':8080']);

        $this->boot(fn (Laracord $bot) => $bot->withUserModel(User::class)->withLogin()->withRoutes(function () {
            Route::middleware('api')->get('token', fn () => 'Hello');
            Route::middleware(['web', 'auth'])->get('user', fn (Request $request) => $request->user()->username);
        }));

        $this->get('user')->assertRedirect('login');
        $this->get('token')->assertUnauthorized();

        $this->actingAs(User::create(['discord_id' => '5', 'username' => 'alice']));

        $this->get('user')->assertOk()->assertSee('alice');

        $this->listen();

        $this->say('Hello');

        $this->assertSame('5', $this->messages[0]->author->id);
    }
}
