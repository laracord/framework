<?php

namespace Laracord\Commands;

use Discord\Builders\CommandBuilder;
use Discord\Helpers\Collection;
use Discord\Parts\Interactions\Command\Choice;
use Discord\Parts\Interactions\Command\Command as DiscordCommand;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Fiber;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laracord\Commands\Contracts\SlashCommand as SlashCommandContract;
use Laracord\Commands\Middleware\Context;
use WeakMap;

abstract class SlashCommand extends ApplicationCommand implements SlashCommandContract
{
    /**
     * The command options.
     *
     * @var array
     */
    protected $options = [];

    /**
     * The parsed options of each running handler.
     */
    protected ?WeakMap $parsedOptions = null;

    /**
     * Create a Discord command instance.
     */
    public function create(): DiscordCommand
    {
        $command = CommandBuilder::new()
            ->setName($this->getName())
            ->setDescription($this->getDescription())
            ->setType($this->getType())
            ->setDmPermission($this->canDirectMessage())
            ->setNsfw($this->isNsfw());

        if ($permissions = $this->getPermissions()) {
            $command = $command->setDefaultMemberPermissions($permissions);
        }

        if ($options = $this->getRegisteredOptions()) {
            foreach ($options as $option) {
                $command = $command->addOption($option);
            }
        }

        $command = collect($command->toArray())
            ->put('guild_id', $this->getGuild())
            ->reject(fn ($value) => blank($value))
            ->all();

        return new DiscordCommand($this->discord(), $command);
    }

    /**
     * Process the command through its middleware stack.
     */
    protected function processMiddleware(Interaction $interaction): mixed
    {
        $context = new Context(
            source: $interaction,
            options: $this->getOptions(),
            command: $this,
        );

        return (new Pipeline($this->bot()->app))
            ->send($context)
            ->through($this->getMiddleware())
            ->then(fn (Context $context) => $this->resolveHandler([
                'interaction' => $context->source,
            ]));
    }

    /**
     * Maybe handle the slash command.
     */
    public function maybeHandle(Interaction $interaction): void
    {
        if (! $this->isAdminCommand()) {
            $this->parseOptions($interaction);

            $this->processMiddleware($interaction);

            $this->clearOptions();

            return;
        }

        if ($this->isAdminCommand() && ! $this->isAdmin($interaction->user)) {
            $this->handleDenied($interaction);

            return;
        }

        $this->parseOptions($interaction);

        $this->processMiddleware($interaction);

        $this->clearOptions();
    }

    /**
     * Maybe handle the slash command's autocomplete.
     */
    public function maybeHandleAutocomplete(Interaction $interaction): array
    {
        if (! $this->autocomplete()) {
            return [];
        }

        return $this->handleAutocomplete($interaction->data->options, $interaction);
    }

    /**
     * Handle the slash command's autocomplete.
     */
    protected function handleAutocomplete(Collection $options, Interaction $interaction, string $parent = ''): array
    {
        foreach ($options as $option) {
            $path = $parent
                ? rtrim("{$parent}.{$option->name}", '.')
                : $option->name;

            $value = Arr::get($this->autocomplete(), $path);

            if ($option->focused && $value) {
                $choices = collect(is_callable($value)
                    ? $value($interaction, $option->value)
                    : $value
                );

                return $choices->map(function ($choice, $key) use ($choices) {
                    if ($choice instanceof Choice) {
                        return $choice;
                    }

                    if (Arr::isList($choices->all())) {
                        $key = $choice;
                    }

                    return Choice::new($this->discord(), $key, $choice);
                })->values()->take(25)->all();
            }

            if ($option->type === Option::SUB_COMMAND || $option->type === Option::SUB_COMMAND_GROUP) {
                return $this->handleAutocomplete($option->options, $interaction, $path);
            }
        }

        return [];
    }

    /**
     * Parse the options inside of the interaction.
     *
     * We serialize the options and then decode them back to an array
     * to get rid of excess data.
     */
    protected function parseOptions(Interaction $interaction): void
    {
        $this->parsedOptions ??= new WeakMap;

        $this->parsedOptions[Fiber::getCurrent() ?? $this] = json_decode($interaction->data->options->serialize(), true);
    }

    /**
     * Get the parsed options.
     */
    protected function getOptions(): array
    {
        return $this->parsedOptions[Fiber::getCurrent() ?? $this] ?? [];
    }

    /**
     * Clear the parsed options.
     */
    protected function clearOptions(): void
    {
        unset($this->parsedOptions[Fiber::getCurrent() ?? $this]);
    }

    /**
     * Retrieve the parsed command options.
     */
    protected function option(?string $key = null, mixed $default = null): mixed
    {
        if (is_null($key) || ! $this->getOptions()) {
            return $this->getOptions();
        }

        return Arr::get($this->getOptions(), $key, $default);
    }

    /**
     * Retrieve the option value.
     */
    protected function value(?string $option = null, mixed $default = null): mixed
    {
        $options = $this->flattenOptions($this->getOptions());

        if (is_null($option)) {
            return $options;
        }

        return $options[$option] ?? $default;
    }

    /**
     * Set the command options.
     */
    public function options(): array
    {
        return [];
    }

    /**
     * Set the autocomplete choices.
     */
    public function autocomplete(): array
    {
        return [];
    }

    /**
     * Retrieve the command signature.
     */
    public function getSignature(): string
    {
        return Str::start($this->getName(), '/');
    }

    /**
     * Retrieve the slash command options.
     */
    public function getRegisteredOptions(): ?array
    {
        $options = collect($this->options())->merge($this->options);

        if ($options->isEmpty()) {
            return null;
        }

        return $options
            ->map(fn ($option) => $option instanceof Option
                ? $option
                : new Option($this->discord(), $option)
            )
            ->map(fn ($option) => $option->setName(Str::slug($option->name)))
            ->map(fn ($option) => $this->enableAutocomplete($option))
            ->all();
    }

    /**
     * Enable autocomplete on the options that have autocomplete choices.
     */
    protected function enableAutocomplete(Option $option, ?string $parent = null): Option
    {
        $path = $parent
            ? "{$parent}.{$option->name}"
            : $option->name;

        foreach ($option->options ?? [] as $child) {
            $this->enableAutocomplete($child, $path);
        }

        if (in_array($option->type, [Option::SUB_COMMAND, Option::SUB_COMMAND_GROUP], true)) {
            return $option;
        }

        return Arr::has($this->autocomplete(), $path)
            ? $option->setAutoComplete(true)
            : $option;
    }

    /**
     * Flatten the options into dot notated keys.
     */
    protected function flattenOptions(array $options, ?string $parent = null): array
    {
        return collect($options)->flatMap(function ($option) use ($parent) {
            $key = $parent ? "{$parent}.{$option['name']}" : $option['name'];

            if (is_array($option) && isset($option['options'])) {
                $options = $this->flattenOptions($option['options'], $key);

                if (array_key_exists('value', $option)) {
                    return [
                        ...[$key => $option['value']],
                        ...$options,
                    ];
                }

                return $options;
            }

            return isset($option['value'])
                ? [$key => $option['value']]
                : [];
        })->all();
    }
}
