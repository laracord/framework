<?php

namespace Laracord\Discord;

use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Message as ChannelMessage;

class EditMessageBuilder extends MessageBuilder
{
    /**
     * The files that were already uploaded with the message.
     */
    protected array $uploads = [];

    /**
     * Set the files that were already uploaded with the message.
     */
    public function setUploads(array $uploads): self
    {
        $this->uploads = $uploads;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function jsonSerialize(): array
    {
        $body = $this->replaceUploads(parent::jsonSerialize());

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

    /**
     * Replace the URLs of the uploaded files with their attachment.
     */
    protected function replaceUploads(array $body): array
    {
        if (! $this->uploads) {
            return $body;
        }

        $body = json_decode(json_encode($body), true);

        array_walk_recursive($body, function (mixed &$value, string|int $key) {
            if (in_array($key, ['url', 'icon_url'], true)) {
                $value = $this->uploads[$value] ?? $value;
            }
        });

        return $body;
    }
}
