<?php

namespace Laracord\Bot\Concerns;

use Discord\Parts\Interactions\Command\Option;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Laracord\Bot\Hook;
use Laracord\Commands\ApplicationCommand;
use Laracord\Commands\ContextMenu;
use Laracord\Commands\SlashCommand;
use Throwable;

use function React\Async\await;
use function React\Promise\all;

trait HasApplicationCommands
{
    /**
     * The registered slash commands.
     */
    protected array $slashCommands = [];

    /**
     * The registered context menus.
     */
    protected array $contextMenus = [];

    /**
     * Register the bot application commands.
     */
    protected function bootApplicationCommands(): self
    {
        $registered = collect($this->slashCommands)
            ->merge($this->contextMenus)
            ->filter(fn ($command) => $command->isEnabled())
            ->mapWithKeys(function ($command) {
                $attributes = $command->create()->getCreatableAttributes();

                $attributes = collect($attributes)
                    ->merge([
                        'guild_id' => $command->getGuild() ?? null,
                        'dm_permission' => ! $command->getGuild() ? $command->canDirectMessage() : null,
                        'nsfw' => $command->isNsfw(),
                    ])
                    ->sortKeys()
                    ->all();

                return [$command->getName() => [
                    'state' => $command,
                    'attributes' => $attributes,
                ]];
            });

        $registered->each(function ($command, $name) {
            $this->registerCommandInteractions($command['state']);

            if ($command['state'] instanceof ContextMenu) {
                $menu = $command['state'];

                $this->discord->listenCommand(
                    $name,
                    fn ($interaction) => $this->dispatch(fn () => $menu->maybeHandle($interaction))
                );

                $this->contextMenus[$menu::class] = $menu;

                return;
            }

            $command = $command['state'];

            $subcommands = collect($command->getRegisteredOptions())
                ->filter(fn (Option $option) => $option->type === Option::SUB_COMMAND)
                ->map(fn (Option $subcommand) => [$name, $subcommand->name]);

            $subcommandGroups = collect($command->getRegisteredOptions())
                ->filter(fn (Option $option) => $option->type === Option::SUB_COMMAND_GROUP)
                ->flatMap(fn (Option $group) => collect($group->options)
                    ->filter(fn (Option $subcommand) => $subcommand->type === Option::SUB_COMMAND)
                    ->map(fn (Option $subcommand) => [$name, $group->name, $subcommand->name])
                );

            $subcommands = $subcommands->merge($subcommandGroups);

            if ($subcommands->isNotEmpty()) {
                $subcommands->each(fn ($names) => $this->discord->listenCommand(
                    $names,
                    fn ($interaction) => $this->dispatch(fn () => $command->maybeHandle($interaction)),
                    fn ($interaction) => $this->dispatch(fn () => $interaction->autoCompleteResult(
                        $command->maybeHandleAutocomplete($interaction)
                    ))
                ));

                return;
            }

            $this->discord->listenCommand(
                $name,
                fn ($interaction) => $this->dispatch(fn () => $command->maybeHandle($interaction)),
                fn ($interaction) => $this->dispatch(fn () => $interaction->autoCompleteResult(
                    $command->maybeHandleAutocomplete($interaction)
                ))
            );

            $this->slashCommands[$command::class] = $command;
        });

        $this->dispatch(fn () => $this->syncApplicationCommands($registered));

        return $this;
    }

    /**
     * Create, update, and delete the application commands on Discord.
     */
    protected function syncApplicationCommands(Collection $registered): void
    {
        $existing = [];

        if ($this->isFirstShard()) {
            $existing[] = $this->discord->application->commands->freshen(['with_localizations' => 'true']);
        }

        foreach ($this->discord->guilds as $guild) {
            $existing[] = $guild->commands->freshen(['with_localizations' => 'true'])->catch(function (Throwable $e) use ($guild) {
                $this->logger->warning("Failed to retrieve the application commands for guild <fg=yellow>{$guild->name}</> ({$guild->id}): {$e->getMessage()}");

                return collect();
            });
        }

        $existing = all($existing)->then(fn ($commands) => collect($commands)
            ->flatMap(fn ($command) => $command->toArray())
            ->map(fn ($command) => collect($command->getCreatableAttributes())
                ->merge([
                    'id' => $command->id,
                    'guild_id' => $command->guild_id ?? null,
                    'dm_permission' => $command->guild_id ? null : ($command->dm_permission ?? false),
                    'default_permission' => $command->default_permission ?? true,
                ])
                ->all()
            )
            ->map(fn ($command) => array_merge($command, [
                'options' => json_decode(json_encode($command['options'] ?? []), true),
            ]))
            ->filter(fn ($command) => filled($command))
            ->keyBy('name')
        );

        $existing = await($existing);
        $existing = collect($existing);

        $managed = $registered->filter(
            fn ($command) => $this->shards()->idFor($command['state']->getGuild() ?? '0') === $this->shards()->id()
        );

        $created = $managed->reject(fn ($command, $name) => $existing->has($name))->filter();
        $deleted = $existing->reject(fn ($command, $name) => $managed->has($name))->filter();

        $updated = $managed
            ->filter(fn ($command, $name) => $existing->has($name)
                && $this->hasApplicationCommandChanged($existing->get($name), $command['attributes'])
            )
            ->each(function ($command) use ($existing) {
                $state = $existing->get($command['state']->getName());

                $current = Arr::get($command, 'attributes.guild_id');
                $existing = Arr::get($state, 'guild_id');

                if ($current !== $existing) {
                    $this->unregisterApplicationCommand($state['id'], $existing);
                }
            });

        if ($updated->isNotEmpty()) {
            $this->logger->warning("Updating <fg=yellow>{$updated->count()}</> application command(s).");

            $updated->each(function ($command) {
                $state = $command['state'];

                $this->registerApplicationCommand($state);
            });
        }

        if ($deleted->isNotEmpty()) {
            $this->logger->warning("Deleting <fg=yellow>{$deleted->count()}</> application command(s).");

            $deleted->each(fn ($command) => $this->unregisterApplicationCommand($command['id'], $command['guild_id'] ?? null));
        }

        if ($created->isNotEmpty()) {
            $this->logger->info("Creating <fg=blue>{$created->count()}</> new application command(s).");

            $created->each(fn ($command) => $this->registerApplicationCommand($command['state']));
        }

        $this->callHook(Hook::AFTER_APPLICATION_COMMANDS_REGISTERED);
    }

    /**
     * Register the interaction routes of the command and its subcommands.
     */
    protected function registerCommandInteractions(ApplicationCommand $command): void
    {
        $this->registerInteractions($command->getRoutePrefix(), $command->interactions());

        if (! $command instanceof SlashCommand) {
            return;
        }

        foreach ($command->getSubcommands() as $subcommand) {
            $this->registerCommandInteractions($subcommand);
        }
    }

    /**
     * Determine if the application command has changed.
     */
    protected function hasApplicationCommandChanged(array $existing, array $attributes): bool
    {
        $existing = $this->normalizeApplicationCommand($existing);
        $attributes = $this->normalizeApplicationCommand($attributes);

        $defaults = array_diff(
            ['contexts', 'default_permission', 'handler', 'integration_types'],
            array_keys($attributes)
        );

        return Arr::except($existing, ['id', ...$defaults]) !== $attributes;
    }

    /**
     * Normalize the application command attributes.
     */
    protected function normalizeApplicationCommand(array $attributes): array
    {
        $normalize = function (mixed $data) use (&$normalize): mixed {
            if (! is_array($data)) {
                return $data;
            }

            ksort($data);

            return collect($data)
                ->map($normalize)
                ->reject(fn ($value) => blank($value) || $value === false)
                ->all();
        };

        return $normalize(json_decode(json_encode($attributes), true));
    }

    /**
     * Register the specified application command.
     */
    protected function registerApplicationCommand(ApplicationCommand $command): void
    {
        if ($command->getGuild()) {
            $guild = $this->discord->guilds->get('id', $command->getGuild());

            if (! $guild) {
                $this->logger->warning("The <fg=yellow>{$command->getName()}</> command failed to register because the guild <fg=yellow>{$command->getGuild()}</> could not be found.");

                return;
            }

            $guild->commands->save($command->create());

            return;
        }

        $this->discord->application->commands->save($command->create());
    }

    /**
     * Unregister the specified application command.
     */
    protected function unregisterApplicationCommand(string $id, ?string $guildId = null): void
    {
        if ($guildId) {
            $guild = $this->discord->guilds->get('id', $guildId);

            if (! $guild) {
                $this->logger->warning("The command with ID <fg=yellow>{$id}</> failed to unregister because the guild <fg=yellow>{$guildId}</> could not be found.");

                return;
            }

            $guild->commands->delete($id);

            return;
        }

        $this->discord->application->commands->delete($id);
    }
}
