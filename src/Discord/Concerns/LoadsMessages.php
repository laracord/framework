<?php

namespace Laracord\Discord\Concerns;

use Discord\Builders\Components\Button;
use Discord\Builders\Components\ComponentObject;
use Discord\Parts\Channel\Message as ChannelMessage;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Guild\Emoji;
use Discord\Parts\Interactions\Interaction;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

trait LoadsMessages
{
    /**
     * The message that was loaded.
     */
    protected ?ChannelMessage $loadedMessage = null;

    /**
     * Load an existing message.
     */
    public function from(Interaction|ChannelMessage $message): self
    {
        if ($message instanceof Interaction) {
            $message = $message->message ?? throw new Exception('The interaction does not have a message.');
        }

        $this->loadedMessage = $message;

        $this
            ->body((string) $message->content)
            ->flags($message->flags & (ChannelMessage::FLAG_IS_COMPONENTS_V2 | ChannelMessage::FLAG_SUPPRESS_EMBEDS))
            ->clearPoll()
            ->clearStickers()
            ->stickers($message->sticker_items->toArray());

        $this->loadEmbeds($message);
        $this->loadComponents($message);

        return $this;
    }

    /**
     * Load the embeds of the message.
     */
    protected function loadEmbeds(ChannelMessage $message): void
    {
        $embeds = collect($this->getPayload($message)['embeds'] ?? [])
            ->filter(fn (array $embed) => ($embed['type'] ?? 'rich') === 'rich');

        $embed = $embeds->shift();

        $this->embeds = $embeds->all();
        $this->fields = $embed['fields'] ?? [];
        $this->timestamp = $embed['timestamp'] ?? null;

        $this
            ->title($embed['title'] ?? null)
            ->content($embed['description'] ?? null)
            ->url($embed['url'] ?? null)
            ->imageUrl($embed['image']['url'] ?? null)
            ->thumbnailUrl($embed['thumbnail']['url'] ?? null)
            ->footerText($embed['footer']['text'] ?? null)
            ->footerIcon($embed['footer']['icon_url'] ?? null);

        if (! $embed) {
            return;
        }

        $this->color = $embed['color'] ?? null;

        $this
            ->authorName($embed['author']['name'] ?? null)
            ->authorUrl($embed['author']['url'] ?? null)
            ->authorIcon($embed['author']['icon_url'] ?? null);
    }

    /**
     * Load the components of the message.
     */
    protected function loadComponents(ChannelMessage $message): void
    {
        $this
            ->clearComponents()
            ->clearSelects()
            ->clearButtons();

        foreach ($this->getPayload($message)['components'] ?? [] as $component) {
            if ($message->flags & ChannelMessage::FLAG_IS_COMPONENTS_V2) {
                $this->components[] = $this->loadComponent($component);

                continue;
            }

            if ($component['components'][0]['type'] !== ComponentObject::TYPE_BUTTON) {
                $this->selects[] = $this->loadComponent($component);

                continue;
            }

            foreach ($component['components'] as $button) {
                $this->buttons[] = $this->loadButton($button);
            }
        }
    }

    /**
     * Load a component of the message.
     */
    protected function loadComponent(array $component): ComponentObject
    {
        $part = $this->bot->discord()->getFactory()->part(Component::TYPES[$component['type']], $component, true);

        $builder = 'Discord\\Builders\\Components\\'.class_basename($part);

        return $builder::fromPart($part);
    }

    /**
     * Load a button of the message.
     */
    protected function loadButton(array $attributes): Button
    {
        $button = Button::new($attributes['style'])->setLabel($attributes['label'] ?? '');

        if (isset($attributes['emoji'])) {
            $button->setEmoji($this->bot->discord()->getFactory()->part(Emoji::class, $attributes['emoji'], true));
        }

        $this->applyOptions($button, Arr::only($attributes, ['custom_id', 'url', 'sku_id', 'disabled']), 'button');

        return $button;
    }

    /**
     * Retrieve the files that were uploaded with the message, keyed by their URL.
     */
    protected function getUploads(array $payload): array
    {
        $uploads = collect($payload)
            ->filter(fn (mixed $value) => is_array($value))
            ->flatMap(fn (array $value) => $this->getUploads($value));

        $url = match (true) {
            isset($payload['proxy_icon_url']) => $payload['icon_url'],
            isset($payload['proxy_url']) => $payload['url'],
            default => null,
        };

        if ($url && $this->isUpload($url, $payload)) {
            $uploads->put($url, 'attachment://'.basename(parse_url($url, PHP_URL_PATH)));
        }

        return $uploads->all();
    }

    /**
     * Determine if the media was uploaded with the message.
     */
    protected function isUpload(string $url, array $media): bool
    {
        if (isset($media['attachment_id'])) {
            return true;
        }

        // Discord only adds flags to the media of other messages and websites...
        return ! isset($media['flags'])
            && Str::isMatch('#^https://cdn\.discordapp\.com/(ephemeral-)?attachments/#', $url);
    }

    /**
     * Retrieve the payload of the message.
     */
    protected function getPayload(ChannelMessage $message): array
    {
        return json_decode(json_encode($message->getRawAttributes()), true);
    }
}
