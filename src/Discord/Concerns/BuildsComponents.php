<?php

namespace Laracord\Discord\Concerns;

use Closure;
use Discord\Builders\Components\Button;
use Discord\Builders\Components\Interactive;
use Discord\Builders\Components\SelectMenu;
use Exception;
use Illuminate\Support\Str;
use Throwable;

trait BuildsComponents
{
    use BuildsSelects;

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
            ? $button->setListener($this->createListener($value), $this->bot->discord())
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
        $select = $this
            ->buildSelect($items, $placeholder, $minValues, $maxValues, $type, $defaults)
            ->setDisabled($disabled);

        $this->applyCustomId($select, $id, $route);

        if ($listener) {
            $select->setListener($this->createListener($listener), $this->bot->discord());
        }

        $this->applyOptions($select, $options ?? [], 'select menu');

        return $select;
    }

    /**
     * Create a listener that may wait without blocking the bot.
     */
    protected function createListener(callable $listener): Closure
    {
        return fn (mixed ...$arguments) => $this->bot->dispatch(fn () => $listener(...$arguments));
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
