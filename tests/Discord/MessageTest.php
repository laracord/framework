<?php

namespace Laracord\Tests\Discord;

use Discord\Builders\Components\Button;
use Discord\Parts\Channel\Message as ChannelMessage;
use Discord\Parts\Channel\Thread\Thread;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Arr;
use Laracord\Discord\Components;
use Laracord\Discord\Facades\Message as MessageFacade;
use Laracord\Discord\Message;
use Laracord\Tests\TestCase;

class MessageTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot();

        $this->output->fetch();
    }

    /**
     * Create a message containing v2 components.
     */
    protected function componentsMessage(): Message
    {
        return $this->message()->withComponents(
            fn (Components $components) => $components->text('Hello')
        );
    }

    /**
     * Create a channel thread.
     */
    protected function createThread(): void
    {
        $this->discord()->getChannel('200')->threads->pushItem($this->part(Thread::class, [
            'id' => '600',
            'guild_id' => '100',
            'parent_id' => '200',
            'type' => 11,
            'name' => 'thread',
        ]));
    }

    /**
     * Create a channel webhook.
     */
    protected function createWebhook(): void
    {
        $this->fakeResponse('GET channels/200/webhooks', [[
            'id' => '700',
            'type' => 1,
            'name' => 'Laracord',
            'token' => 'token',
            'channel_id' => '200',
            'url' => 'https://discord.com/api/webhooks/700/token',
        ]]);
    }

    public function test_messages_are_sent_as_an_embed(): void
    {
        $message = $this->message('Hello')
            ->title('Title')
            ->url('https://laracord.com')
            ->color('#ff0000')
            ->footerText('Footer')
            ->fields(['One' => 1, 'Two' => 2])
            ->codeField('Code', 'echo 1;');

        [$embed] = $this->payload($message)['embeds'];

        $this->assertSame('Title', $embed['title']);
        $this->assertSame('Hello', $embed['description']);
        $this->assertSame('https://laracord.com', $embed['url']);
        $this->assertSame('Footer', $embed['footer']['text']);
        $this->assertEquals(0xFF0000, $embed['color']);
        $this->assertSame(['One', 'Two', 'Code'], array_column($embed['fields'], 'name'));
        $this->assertSame(['1', '2', "```php\necho 1;\n```"], array_column($embed['fields'], 'value'));
    }

    public function test_fields_can_be_hidden(): void
    {
        $message = $this->message()
            ->field('One', 1)
            ->field('Two', 2, hidden: true)
            ->codeField('Three', '3', hidden: true);

        $this->assertSame(['One'], array_column($this->payload($message)['embeds'][0]['fields'], 'name'));
    }

    public function test_messages_do_not_share_state(): void
    {
        MessageFacade::content('One')->title('Title')->button('Button', id: 'button');

        $payload = $this->payload(MessageFacade::content('Two'));

        $this->assertArrayNotHasKey('title', $payload['embeds'][0]);
        $this->assertArrayNotHasKey('components', $payload);
    }

    public function test_the_username_and_avatar_can_be_cleared(): void
    {
        $payload = $this->payload(
            $this->message('Hello')->username(null)->avatar(null)
        );

        $this->assertArrayNotHasKey('username', $payload);
        $this->assertArrayNotHasKey('avatar_url', $payload);
    }

    public function test_images_reference_attachments(): void
    {
        $message = $this->message('Hello')->file('contents', 'one.png');

        $message->build();

        $payload = $this->payload(
            $message->file('contents', 'two.png')->image('two.png')
        );

        $this->assertSame('attachment://two.png', $payload['embeds'][0]['image']['url']);
    }

    public function test_polls_can_be_added(): void
    {
        $payload = $this->payload($this->message()->poll('Question', ['One', 'Two']));

        $this->assertSame('Question', $payload['poll']['question']['text']);
        $this->assertCount(2, $payload['poll']['answers']);
    }

    public function test_buttons_wrap_into_a_new_row(): void
    {
        $message = $this->message('Hello');

        foreach (range(1, 6) as $i) {
            $message->button((string) $i, id: "button-{$i}");
        }

        [$first, $second] = $this->payload($message)['components'];

        $this->assertCount(5, $first['components']);
        $this->assertCount(1, $second['components']);
    }

    public function test_buttons_can_be_links(): void
    {
        $payload = $this->payload(
            $this->message('Hello')
                ->button('Implicit', 'https://laracord.com')
                ->button('Explicit', 'https://laracord.com', style: Button::STYLE_LINK)
        );

        foreach ($payload['components'][0]['components'] as $button) {
            $this->assertSame(Button::STYLE_LINK, $button['style']);
            $this->assertSame('https://laracord.com', $button['url']);
        }
    }

    public function test_a_link_button_requires_a_url(): void
    {
        $this->expectExceptionMessage('Link buttons must contain a valid URL.');

        $this->message('Hello')->button('Link', id: 'link', style: 'link');
    }

    public function test_an_invalid_button_option_is_logged(): void
    {
        $this->message('Hello')->button('Button', id: 'button', options: ['unknown' => true]);

        $this->assertLogged('Invalid button option unknown');
    }

    public function test_select_menus_can_have_defaults(): void
    {
        $payload = $this->payload(
            $this->message('Hello')->select(['One' => 1, 'Two' => 2], id: 'select', defaults: [2])
        );

        [$one, $two] = $payload['components'][0]['components'][0]['options'];

        $this->assertSame(['One', '1'], [$one['label'], $one['value']]);
        $this->assertSame(['Two', '2'], [$two['label'], $two['value']]);
        $this->assertTrue($two['default']);
    }

    public function test_v2_components_can_be_sent(): void
    {
        $payload = $this->payload($this->componentsMessage());

        $this->assertSame(ChannelMessage::FLAG_IS_COMPONENTS_V2, $payload['flags']);
        $this->assertArrayNotHasKey('content', $payload);
        $this->assertArrayNotHasKey('embeds', $payload);
        $this->assertEmpty($this->output->fetch());
    }

    public function test_v2_components_can_be_ephemeral(): void
    {
        $this->componentsMessage()->reply(
            $this->interaction(Interaction::TYPE_APPLICATION_COMMAND),
            ephemeral: true
        );

        $this->assertMessageSent(fn (array $message) => $message['flags'] === (
            ChannelMessage::FLAG_IS_COMPONENTS_V2 | ChannelMessage::FLAG_EPHEMERAL
        ));
    }

    public function test_content_unsupported_by_v2_components_is_logged(): void
    {
        $this->componentsMessage()
            ->content('Content')
            ->body('Body')
            ->build();

        $this->assertLogged('The following will not be sent: body, embeds');
    }

    public function test_messages_can_be_edited(): void
    {
        $this->message('Hello')->edit($this->channelMessage());

        $this->assertRequestSent(
            'PATCH channels/200/messages/300',
            fn (array $data) => $data['embeds'][0]['description'] === 'Hello' && ! array_key_exists('poll', $data)
        );
    }

    public function test_messages_can_be_edited_to_use_v2_components(): void
    {
        $this->componentsMessage()->edit($this->channelMessage());
        $this->componentsMessage()->edit($this->interaction(Interaction::TYPE_MESSAGE_COMPONENT));

        $messages = $this->driver()->messages()->where('edited', true);

        $this->assertCount(2, $messages);

        foreach ($messages as $message) {
            $this->assertSame([
                'content' => null,
                'embeds' => [],
                'poll' => null,
            ], Arr::only($message, ['content', 'embeds', 'poll', 'sticker_ids']));
        }
    }

    public function test_only_messages_sent_by_the_bot_are_edited(): void
    {
        $this->message('Reply')->editOrReply($this->channelMessage());
        $this->message('Edit')->editOrReply($this->channelMessage(['author' => (object) ['id' => '1']]));

        $this->assertMessageSent('Reply')->assertMessageCount(1);
        $this->assertMessageEdited('Edit');
    }

    public function test_messages_can_be_sent_to_threads(): void
    {
        $this->createThread();

        $this->message('Hello')->send('600');
        $this->message('Hello')->send($this->channelMessage(['channel_id' => '600']));

        $this->assertCount(2, $this->driver()->requests('POST channels/600/messages'));
    }

    public function test_a_valid_channel_is_required(): void
    {
        $this->expectExceptionMessage('You must provide a valid Discord channel.');

        $this->message('Hello')->send('404');
    }

    public function test_an_unknown_user_is_logged(): void
    {
        $this->message('Hello')->sendTo('404');

        $this->assertLogged('Could not find user 404');
    }

    public function test_messages_can_be_sent_to_the_channels_and_users_of_other_shards(): void
    {
        $this->bot()->setShard(0, 2);
        $this->fakeResponse('POST users/@me/channels', ['id' => '800', 'type' => 1]);

        $this->message('Hello')->send('404');
        $this->message('Hello')->sendTo('505');

        $this->assertRequestSent('POST channels/404/messages')->assertRequestSent('POST channels/800/messages');
    }

    public function test_messages_can_be_sent_using_a_webhook(): void
    {
        $this->createWebhook();

        $this->message('Hello')->webhook()->send('200');

        $this->assertCount(1, $this->driver()->requests('POST webhooks/700/token'));
    }

    public function test_webhooks_can_send_v2_components(): void
    {
        $this->createWebhook();

        $this->componentsMessage()->webhook()->send('200');

        $this->assertSame('webhooks/700/token?with_components=1', $this->driver()->requests('POST webhooks/700/token')->value('url'));
    }

    public function test_webhooks_can_send_to_threads(): void
    {
        $this->createWebhook();
        $this->createThread();

        $this->message('Hello')->webhook()->send('600');

        $this->assertSame('webhooks/700/token?thread_id=600', $this->driver()->requests('POST webhooks/700/token')->value('url'));
    }

    public function test_webhooks_can_have_a_username_and_avatar(): void
    {
        $this->createWebhook();

        $this->message('Hello')
            ->username('Alice')
            ->avatar('https://laracord.com/avatar.png')
            ->webhook()
            ->send('200');

        $this->assertMessageSent(
            fn (array $message) => $message['username'] === 'Alice'
                && $message['avatar_url'] === 'https://laracord.com/avatar.png'
        );
    }

    public function test_webhooks_are_cached_until_restarting(): void
    {
        $this->createWebhook();

        $this->message('Hello')->webhook()->send('200');
        $this->message('Hello')->webhook()->send('200');

        $this->assertCount(1, $this->driver()->requests('GET channels/200/webhooks'));

        $this->bot()->restart();

        $this->tick()->message('Hello')->webhook()->send('200');

        $this->assertCount(2, $this->driver()->requests('GET channels/200/webhooks'));
    }

    public function test_webhooks_are_created_when_missing(): void
    {
        $this->fakeResponse('POST channels/200/webhooks', [
            'id' => '700',
            'name' => 'Laracord',
            'token' => 'token',
        ]);

        $this->message('Hello')->webhook()->send('200');

        $this->assertCount(1, $this->driver()->requests('POST channels/200/webhooks'));
        $this->assertCount(1, $this->driver()->requests('POST webhooks/700/token'));
    }

    public function test_webhooks_without_a_token_are_ignored(): void
    {
        $this->fakeResponse('GET channels/200/webhooks', [
            ['id' => '800', 'name' => 'Laracord'],
        ]);

        $this->message('Hello')->webhook()->send('200');

        $this->assertCount(1, $this->driver()->requests('POST channels/200/webhooks'));
        $this->assertRequestNotSent('POST webhooks/800/*');
    }

    public function test_an_uncreatable_webhook_is_logged(): void
    {
        $this->fakeResponse('POST channels/200/webhooks', ['message' => 'Maximum number of webhooks reached'], 400);

        $this->message('Hello')->webhook()->send('200');

        $this->assertLogged('Failed to create message webhook: Bad Request');
    }
}
