<?php

namespace Laracord\Discord\Concerns;

use Discord\Builders\Components\ChannelSelect;
use Discord\Builders\Components\Interactive;
use Discord\Builders\Components\MentionableSelect;
use Discord\Builders\Components\Option;
use Discord\Builders\Components\RoleSelect;
use Discord\Builders\Components\SelectMenu;
use Discord\Builders\Components\StringSelect;
use Discord\Builders\Components\UserSelect;
use Illuminate\Support\Str;
use Throwable;

trait BuildsSelects
{
    /**
     * Build a select menu.
     */
    protected function buildSelect(
        array $items = [],
        ?string $placeholder = null,
        int $minValues = 1,
        int $maxValues = 1,
        ?string $type = null,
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
            ->setMaxValues($maxValues);

        if ($defaults && ! $select instanceof StringSelect) {
            $select->setDefaultValues(array_map(
                fn ($value) => is_array($value)
                    ? $value
                    : ['id' => $value, 'type' => $type],
                array_values($defaults)
            ));
        }

        foreach ($this->parseOptions($items, $defaults) as $option) {
            $select->addOption(
                Option::new($option['label'], $option['value'])
                    ->setDescription($option['description'])
                    ->setEmoji($option['emoji'])
                    ->setDefault($option['default'])
            );
        }

        return $select;
    }

    /**
     * Parse the items into options.
     */
    protected function parseOptions(array $items, ?array $defaults = null): array
    {
        $defaults = array_filter($defaults ?? [], is_scalar(...));
        $defaults = array_map(strval(...), $defaults);

        $options = [];

        foreach ($items as $key => $item) {
            if (! is_array($item)) {
                $item = ['label' => is_int($key) ? $item : $key, 'value' => $item];
            }

            $value = (string) ($item['value'] ?? $key);

            $options[] = [
                'label' => (string) ($item['label'] ?? $key),
                'value' => $value,
                'description' => $item['description'] ?? null,
                'emoji' => $item['emoji'] ?? null,
                'default' => $item['default'] ?? in_array($value, $defaults, true),
            ];
        }

        return $options;
    }

    /**
     * Apply the options to the component.
     */
    protected function applyOptions(Interactive $component, array $options): void
    {
        foreach ($options as $key => $option) {
            $method = Str::of($key)->camel()->ucfirst()->start('set')->toString();

            try {
                $component->{$method}($option);
            } catch (Throwable $e) {
                $type = Str::of($component::class)->classBasename()->headline()->lower();

                app('bot')->getLogger()->error("Invalid {$type} option <fg=red>{$key}</>: {$e->getMessage()}");
            }
        }
    }
}
