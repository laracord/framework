<?php

namespace Laracord\Tests\Testing;

use Closure;
use Discord\Parts\Interactions\Interaction;
use Laracord\Discord\Components;
use Laracord\Discord\Modal;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;

class MakesDiscordAssertionsTest extends TestCase
{
    /**
     * Assert that the assertion fails with the given message.
     */
    protected function assertFails(string $message, Closure $assertion): void
    {
        try {
            $assertion();
        } catch (ExpectationFailedException $e) {
            $this->assertStringStartsWith($message, $e->getMessage());

            return;
        }

        $this->fail('The assertion did not fail.');
    }

    #[DataProvider('messages')]
    public function test_messages_can_be_found_by_their_text(string $text): void
    {
        $this->message('Description')
            ->body('Body')
            ->title('Title')
            ->field('Name', 'Value')
            ->footerText('Footer')
            ->button('Button', id: 'button', emoji: '👋')
            ->send('200');

        $this->message()
            ->withComponents(fn (Components $components) => $components->section()->text('Text')->button('Accessory', id: 'accessory'))
            ->send('200');

        $this->assertMessageSent($text);
    }

    /**
     * The text of a message.
     */
    public static function messages(): array
    {
        return array_map(fn (string $text) => [$text], [
            'Body',
            'Title',
            'Description',
            'Name',
            'Value',
            'Footer',
            'Button',
            'Text',
            'Accessory',
        ]);
    }

    public function test_sent_messages_can_be_asserted(): void
    {
        $this->assertNothingSent();

        $this->message('Hello')->send('200');

        $this
            ->assertMessageSent()
            ->assertMessageSent('Hello', ephemeral: false)
            ->assertMessageSent(fn (array $message) => $message['channel_id'] === '200')
            ->assertMessageNotSent('Goodbye')
            ->assertMessageCount(1);

        $this->assertFails(
            "The [Goodbye] message was not sent.\nThe following messages were sent:\n- Hello",
            fn () => $this->assertMessageSent('Goodbye')
        );

        $this->assertFails('The [Hello] message was not sent.', fn () => $this->assertMessageSent('Hello', ephemeral: true));
        $this->assertFails('The [Hello] message was sent.', fn () => $this->assertMessageNotSent('Hello'));
        $this->assertFails('A matching message was not edited.', fn () => $this->assertMessageEdited());
        $this->assertFails('A matching message was sent.', fn () => $this->assertNothingSent());
    }

    public function test_deferred_messages_are_sent(): void
    {
        $interaction = $this->interaction(Interaction::TYPE_APPLICATION_COMMAND);

        $interaction->acknowledgeWithResponse();

        $this->assertNothingSent();

        $interaction->updateOriginalResponse($this->message('First')->build());
        $interaction->updateOriginalResponse($this->message('Second')->build());

        $this->assertMessageSent('First', ephemeral: false)->assertMessageCount(1)->assertMessageEdited('Second');
    }

    public function test_deferred_messages_can_be_ephemeral(): void
    {
        $interaction = $this->interaction(Interaction::TYPE_APPLICATION_COMMAND);

        $interaction->acknowledgeWithResponse(ephemeral: true);
        $interaction->updateOriginalResponse($this->message('Hello')->build());

        $this->assertMessageSent('Hello', ephemeral: true);
    }

    public function test_modals_can_be_asserted(): void
    {
        $this->assertFails('The expected modal was not shown.', fn () => $this->assertModalShown());

        Modal::make('Feedback', $this->interaction(Interaction::TYPE_APPLICATION_COMMAND))->text('Name')->show();

        $this
            ->assertModalShown()
            ->assertModalShown('Feedback')
            ->assertModalShown(fn (array $modal) => $modal['components'][0]['label'] === 'Name');

        $this->assertFails('The expected modal was not shown.', fn () => $this->assertModalShown('Settings'));
        $this->assertFails('A modal was shown.', fn () => $this->assertNothingSent());
    }

    public function test_requests_can_be_asserted(): void
    {
        $this->discord()->getHttpClient()->put('guilds/100/bans/5', ['delete_message_seconds' => 60]);

        $this
            ->assertRequestSent('PUT guilds/*/bans/5')
            ->assertRequestSent('PUT guilds/*', fn (array $data) => $data['delete_message_seconds'] === 60)
            ->assertRequestNotSent('DELETE *');

        $this->assertFails(
            'The expected [PUT guilds/*] request was not sent.',
            fn () => $this->assertRequestSent('PUT guilds/*', fn () => false)
        );

        $this->assertFails(
            'The unexpected [PUT *] request was sent.',
            fn () => $this->assertRequestNotSent('PUT *')
        );
    }
}
