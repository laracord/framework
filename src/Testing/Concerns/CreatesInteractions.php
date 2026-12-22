<?php

namespace Laracord\Testing\Concerns;

use Discord\Builders\Components\ComponentObject;
use Discord\Parts\Interactions\Command\Command;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Discord\WebSockets\Event;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laracord\Testing\Fakes\DriverFake;

trait CreatesInteractions
{
    /**
     * The options and components referring to other Discord parts.
     */
    protected static array $references = [
        'options' => [
            Option::USER => 'users',
            Option::CHANNEL => 'channels',
            Option::ROLE => 'roles',
            Option::MENTIONABLE => 'users',
            Option::ATTACHMENT => 'attachments',
        ],
        'components' => [
            ComponentObject::TYPE_USER_SELECT => 'users',
            ComponentObject::TYPE_ROLE_SELECT => 'roles',
            ComponentObject::TYPE_MENTIONABLE_SELECT => 'users',
            ComponentObject::TYPE_CHANNEL_SELECT => 'channels',
            ComponentObject::TYPE_FILE_UPLOAD => 'attachments',
        ],
    ];

    /**
     * Use a slash command.
     */
    protected function slash(string $command, array $options = []): static
    {
        return $this->interact(Interaction::TYPE_APPLICATION_COMMAND, $this->createCommand($command, $options));
    }

    /**
     * Autocomplete the last given option of a slash command.
     */
    protected function autocomplete(string $command, array $options): static
    {
        return $this->interact(
            Interaction::TYPE_APPLICATION_COMMAND_AUTOCOMPLETE,
            $this->createCommand($command, $options, focused: array_key_last($options))
        );
    }

    /**
     * Use a context menu.
     */
    protected function menu(string $name, string|array $target = []): static
    {
        $menu = $this->boot()->getContextMenu($name);

        if (! $menu) {
            $this->fail("The [{$name}] context menu is not registered.");
        }

        [$type, $target] = $menu->getType() === Command::USER
            ? ['users', $this->createUser($target)]
            : ['messages', $this->createMessage($target)];

        return $this->interact(Interaction::TYPE_APPLICATION_COMMAND, [
            'id' => DriverFake::snowflake(),
            'name' => $menu->getName(),
            'type' => $menu->getType(),
            'target_id' => $target['id'],
            'resolved' => [$type => [$target['id'] => $target]],
        ]);
    }

    /**
     * Click a button by its label or route.
     */
    protected function click(string $button): static
    {
        [$component, $message] = $this->findComponent($button);

        return $this->interact(Interaction::TYPE_MESSAGE_COMPONENT, [
            'custom_id' => $component['custom_id'],
            'component_type' => ComponentObject::TYPE_BUTTON,
        ], $message);
    }

    /**
     * Select the values of a select menu by its placeholder or route.
     */
    protected function select(string $select, string|array $values): static
    {
        [$component, $message] = $this->findComponent($select);

        $type = $component['type'] ?? ComponentObject::TYPE_STRING_SELECT;

        [$values, $resolved] = $this->resolveReferences(
            static::$references['components'][$type] ?? null,
            Arr::wrap($values)
        );

        return $this->interact(Interaction::TYPE_MESSAGE_COMPONENT, [
            'custom_id' => $component['custom_id'],
            'component_type' => $type,
            'values' => $values,
            'resolved' => $resolved,
        ], $message);
    }

    /**
     * Submit the last modal that was shown.
     */
    protected function submit(array $values = []): static
    {
        $modal = $this->getModals()->last();

        if (! $modal) {
            $this->fail('A modal was not shown.');
        }

        $inputs = collect($this->flattenComponents($modal['components']))
            ->whereNotNull('custom_id')
            ->keyBy('custom_id');

        if ($unknown = array_diff_key($values, $inputs->all())) {
            $this->fail('The ['.array_key_first($unknown)."] input does not exist on the [{$modal['title']}] modal.");
        }

        $values = array_replace($inputs->map($this->getDefaultValue(...))->all(), $values);
        $resolved = [];

        $components = $inputs->map(function (array $input, string $id) use ($values, &$resolved) {
            [$value, $references] = $this->resolveReferences(
                static::$references['components'][$input['type']] ?? null,
                $values[$id]
            );

            $resolved = array_replace_recursive($resolved, $references);

            return [
                'type' => ComponentObject::TYPE_LABEL,
                'component' => [
                    'type' => $input['type'],
                    'custom_id' => $id,
                    is_array($value) ? 'values' : 'value' => $value,
                ],
            ];
        });

        return $this->interact(Interaction::TYPE_MODAL_SUBMIT, [
            'custom_id' => $modal['custom_id'],
            'components' => $components->values()->all(),
            'resolved' => $resolved,
        ]);
    }

    /**
     * Create an interaction as the current Discord user.
     */
    protected function interact(int $type, array $data, ?array $message = null): static
    {
        $token = Str::random();

        if ($message) {
            $this->driver()->setOriginal($token, $message['id']);
        }

        return $this->receive(Event::INTERACTION_CREATE, [
            'id' => DriverFake::snowflake(),
            'application_id' => '1',
            'type' => $type,
            'token' => $token,
            'version' => 1,
            'locale' => 'en-US',
            'data' => array_filter($data, fn (mixed $value) => $value !== []),
            ...$this->discordGuild
                ? ['member' => [...$this->createMember($this->discordMember), 'user' => $this->discordUser], 'user' => null]
                : [],
            ...$message ? ['message' => $message] : [],
        ]);
    }

    /**
     * Create the data of a slash command.
     */
    protected function createCommand(string $signature, array $options, ?string $focused = null): array
    {
        $path = explode(' ', $signature);
        $name = array_shift($path);

        $command = $this->boot()->getSlashCommand($name);

        if (! $command) {
            $this->fail("The [{$name}] slash command is not registered.");
        }

        $definitions = collect($command->getRegisteredOptions());
        $parents = [];

        foreach ($path as $subcommand) {
            $parents[] = $parent = $definitions->firstWhere('name', $subcommand)
                ?? $this->fail("The [{$signature}] slash command does not exist.");

            $definitions = collect($parent->options);
        }

        if ($definitions->contains(fn (Option $option) => $option->type <= Option::SUB_COMMAND_GROUP)) {
            $this->fail("The [{$signature}] slash command requires a subcommand.");
        }

        $definitions = $definitions->keyBy('name');

        if ($unknown = array_diff_key($options, $definitions->all())) {
            $this->fail('The ['.array_key_first($unknown)."] option does not exist on the [{$signature}] slash command.");
        }

        $missing = $definitions->where('required', true)->diffKeys($options);

        if (! $focused && $missing->isNotEmpty()) {
            $this->fail("The [{$missing->keys()->first()}] option is required by the [{$signature}] slash command.");
        }

        $resolved = [];

        $options = collect($options)->map(function (mixed $value, string $name) use ($definitions, $focused, &$resolved) {
            $type = $definitions[$name]->type;

            [$value, $references] = $this->resolveReferences(static::$references['options'][$type] ?? null, $value);

            $resolved = array_replace_recursive($resolved, $references);

            return array_filter([
                'name' => $name,
                'type' => $type,
                'value' => $value,
                'focused' => $name === $focused,
            ], fn (mixed $value) => $value !== false || $type === Option::BOOLEAN);
        })->values()->all();

        foreach (array_reverse($parents) as $parent) {
            $options = [['name' => $parent->name, 'type' => $parent->type, 'options' => $options]];
        }

        return [
            'id' => DriverFake::snowflake(),
            'name' => $name,
            'type' => Command::CHAT_INPUT,
            'options' => $options,
            'resolved' => $resolved,
        ];
    }

    /**
     * Find a component by its label, placeholder, or route.
     */
    protected function findComponent(string $name): array
    {
        foreach ($this->driver()->messages()->reverse() as $message) {
            foreach ($this->flattenComponents($message['components'] ?? []) as $component) {
                if (! isset($component['custom_id'])) {
                    continue;
                }

                if (! in_array($name, Arr::only($component, ['custom_id', 'label', 'placeholder']), true)) {
                    continue;
                }

                if ($component['disabled'] ?? false) {
                    $this->fail("The [{$name}] component is disabled.");
                }

                return [$component, $this->createMessage($message)];
            }
        }

        if (! Str::contains($name, '@')) {
            $this->fail("The [{$name}] component was not sent.");
        }

        return [['custom_id' => $name], $this->createMessage()];
    }

    /**
     * Flatten the nested components.
     */
    protected function flattenComponents(array $components): array
    {
        return collect($components)
            ->filter(fn (mixed $component) => is_array($component))
            ->flatMap(fn (array $component) => [$component, ...$this->flattenComponents($component)])
            ->all();
    }

    /**
     * Resolve the Discord parts referenced by a value.
     */
    protected function resolveReferences(?string $type, mixed $value): array
    {
        if (! $type) {
            return [$value, []];
        }

        $parts = collect(is_array($value) && array_is_list($value) ? $value : [$value])
            ->map(fn (string|array $part) => $type === 'users' ? $this->createUser($part) : $this->createPart($part))
            ->keyBy('id');

        $ids = $parts->pluck('id')->all();

        return [
            is_array($value) && array_is_list($value) ? $ids : Arr::first($ids),
            array_filter([
                $type => $parts->all(),
                'members' => $type === 'users' && $this->discordGuild
                    ? $parts->map(fn () => $this->createMember())->all()
                    : [],
            ]),
        ];
    }

    /**
     * Retrieve the default value of a modal input.
     */
    protected function getDefaultValue(array $input): mixed
    {
        $defaults = collect($input['options'] ?? [])
            ->where('default', true)
            ->pluck('value')
            ->merge(array_column($input['default_values'] ?? [], 'id'))
            ->all();

        return match ($input['type']) {
            ComponentObject::TYPE_TEXT_INPUT => $input['value'] ?? '',
            ComponentObject::TYPE_CHECKBOX => $input['default'] ?? false,
            ComponentObject::TYPE_COLOR_PICKER => $input['default'] ?? null,
            ComponentObject::TYPE_RADIO_GROUP => Arr::first($defaults),
            default => $defaults,
        };
    }
}
