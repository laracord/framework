<?php

namespace Laracord\Discord\Concerns;

use Discord\Builders\Components\Button;
use Discord\Builders\Components\ChannelSelect;
use Discord\Builders\Components\Interactive;
use Discord\Builders\Components\MentionableSelect;
use Discord\Builders\Components\Option;
use Discord\Builders\Components\RoleSelect;
use Discord\Builders\Components\SelectMenu;
use Discord\Builders\Components\StringSelect;
use Discord\Builders\Components\UserSelect;
use Exception;
use Illuminate\Support\Str;
use Throwable;

trait BuildsComponents
{
    /**
     * The default embed colors.
     */
    protected array $colors = [
        'default' => 3066993,
        'success' => 3066993,
        'error' => 15158332,
        'warning' => 15105570,
        'info' => 3447003,
    ];

    /**
     * The interaction route prefix.
     */
    protected ?string $routePrefix = null;

    /**
     * Set the interaction route prefix.
     */
    public function routePrefix(?string $routePrefix): self
    {
        $this->routePrefix = $routePrefix;

        return $this;
    }

    /**
     * Retrieve the interaction route prefix.
     */
    public function getRoutePrefix(): ?string
    {
        return $this->routePrefix;
    }

    /**
     * Parse a color value into its integer representation.
     */
    protected function parseColor(int|string $color): int
    {
        $color = $this->colors[$color] ?? $color;

        if (is_string($color) && str_starts_with($color, '#')) {
            return (int) hexdec(substr($color, 1, 6));
        }

        return (int) $color;
    }

    /**
     * Create a button component.
     */
    protected function createButton(
        string $label,
        mixed $value = null,
        mixed $emoji = null,
        string|int|null $style = null,
        bool $disabled = false,
        ?string $id = null,
        ?string $route = null,
        array $options = []
    ): Button {
        if (! $value && ! $route && ! $id) {
            throw new Exception('Message buttons must contain a valid `value`, `route`, or `id`.');
        }

        $style = (int) match ($style) {
            'link' => Button::STYLE_LINK,
            'primary' => Button::STYLE_PRIMARY,
            'secondary' => Button::STYLE_SECONDARY,
            'success' => Button::STYLE_SUCCESS,
            'danger' => Button::STYLE_DANGER,
            null => is_string($value) ? Button::STYLE_LINK : Button::STYLE_PRIMARY,
            default => $style,
        };

        if ($style === Button::STYLE_LINK && ! is_string($value)) {
            throw new Exception('Link buttons must contain a valid URL.');
        }

        $button = Button::new($style)
            ->setLabel($label)
            ->setEmoji($emoji)
            ->setDisabled($disabled);

        $this->applyCustomId($button, $id, $route);
        $this->applyOptions($button, $options, 'button');

        if ($style === Button::STYLE_LINK) {
            return $button->setUrl($value);
        }

        return $value
            ? $button->setListener($value, $this->bot->discord())
            : $button;
    }

    /**
     * Create a select menu component.
     */
    protected function createSelect(
        array $items = [],
        ?callable $listener = null,
        ?string $placeholder = null,
        ?string $id = null,
        bool $disabled = false,
        int $minValues = 1,
        int $maxValues = 1,
        ?string $type = null,
        ?string $route = null,
        ?array $options = [],
        ?array $defaults = null
    ): SelectMenu {
        $select = match ($type) {
            'channel' => ChannelSelect::new(),
            'mentionable' => MentionableSelect::new(),
            'role' => RoleSelect::new(),
            'user' => UserSelect::new(),
            default => StringSelect::new(),
        };

        $select
            ->setPlaceholder($placeholder)
            ->setMinValues($minValues)
            ->setMaxValues($maxValues)
            ->setDisabled($disabled);

        if ($defaults && ! $select instanceof StringSelect) {
            $select->setDefaultValues(array_map(
                fn ($value) => is_array($value)
                    ? $value
                    : ['id' => $value, 'type' => $type],
                array_values($defaults)
            ));
        }

        $this->applyCustomId($select, $id, $route);

        if ($listener) {
            $select->setListener($listener, $this->bot->discord());
        }

        $this->applyOptions($select, $options ?? [], 'select menu');

        $defaults = $select instanceof StringSelect
            ? array_map(strval(...), $defaults ?? [])
            : [];

        foreach ($items as $key => $item) {
            if (! is_array($item)) {
                $item = ['label' => is_int($key) ? $item : $key, 'value' => $item];
            }

            $value = (string) ($item['value'] ?? $key);

            $select->addOption(
                Option::new($item['label'] ?? $key, $value)
                    ->setDescription($item['description'] ?? null)
                    ->setEmoji($item['emoji'] ?? null)
                    ->setDefault($item['default'] ?? in_array($value, $defaults, true))
            );
        }

        return $select;
    }

    /**
     * Apply the custom ID or route to the component.
     */
    protected function applyCustomId(Interactive $component, ?string $id, ?string $route): void
    {
        if ($id) {
            $component->setCustomId($id);
        }

        if ($route) {
            $route = $this->getRoutePrefix()
                ? "{$this->getRoutePrefix()}@{$route}"
                : $route;

            $component->setCustomId($route);
        }
    }

    /**
     * Apply the options to the component.
     */
    protected function applyOptions(Interactive $component, array $options, string $type): void
    {
        foreach ($options as $key => $option) {
            $method = Str::of($key)->camel()->ucfirst()->start('set')->toString();

            try {
                $component->{$method}($option);
            } catch (Throwable $e) {
                $this->bot->getLogger()->error("Invalid {$type} option <fg=red>{$key}</>: {$e->getMessage()}");
            }
        }
    }
}
