<?php

namespace Laracord\Discord;

use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Message as ChannelMessage;

class EditMessageBuilder extends MessageBuilder
{
    /**
     * {@inheritdoc}
     */
    public function jsonSerialize(): array
    {
        $body = parent::jsonSerialize();

        if (! ($this->getFlags() & ChannelMessage::FLAG_IS_COMPONENTS_V2)) {
            return $body;
        }

        return [
            ...$body,
            'content' => null,
            'embeds' => [],
            'poll' => null,
        ];
    }
}
