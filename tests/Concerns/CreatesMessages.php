<?php

namespace Laracord\Tests\Concerns;

use Discord\Parts\Channel\Message as ChannelMessage;
use Discord\Parts\Interactions\Interaction;
use Laracord\Discord\Message;

trait CreatesMessages
{
    /**
     * Create a message.
     */
    protected function message(string $content = ''): Message
    {
        return Message::make($this->boot())->content($content);
    }

    /**
     * Retrieve the payload of the message.
     */
    protected function payload(Message $message): array
    {
        return json_decode(json_encode($message->build()), true);
    }

    /**
     * Create a Discord part.
     */
    protected function part(string $class, array $attributes = []): mixed
    {
        return $this->discord()->getFactory()->part($class, $attributes, true);
    }

    /**
     * Create a channel message.
     */
    protected function channelMessage(array $attributes = []): ChannelMessage
    {
        return $this->part(ChannelMessage::class, $this->createMessage([
            'id' => '300',
            'content' => '',
            'author' => (object) $this->discordUser,
            ...$attributes,
        ]));
    }

    /**
     * Create an interaction.
     */
    protected function interaction(int $type): Interaction
    {
        return $this->part(Interaction::TYPES[$type], [
            'id' => '400',
            'type' => $type,
            'token' => 'token',
            'application_id' => '1',
            'data' => (object) [],
            'user' => (object) $this->discordUser,
        ]);
    }
}
