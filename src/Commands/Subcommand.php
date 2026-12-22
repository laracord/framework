<?php

namespace Laracord\Commands;

use Discord\Helpers\Collection;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;

abstract class Subcommand extends SlashCommand
{
    /**
     * The command that the subcommand belongs to.
     */
    protected SlashCommand $parent;

    /**
     * Set the command that the subcommand belongs to.
     */
    public function setParent(SlashCommand $parent): self
    {
        $this->parent = $parent;

        return $this;
    }

    /**
     * Get the command that the subcommand belongs to.
     */
    public function getParent(): SlashCommand
    {
        return $this->parent;
    }

    /**
     * Create the Discord option of the subcommand.
     */
    public function toOption(): Option
    {
        return new Option($this->discord(), [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'type' => $this->getSubcommands()
                ? Option::SUB_COMMAND_GROUP
                : Option::SUB_COMMAND,
            'options' => $this->getRegisteredOptions() ?? [],
        ]);
    }

    /**
     * Get the middleware for the subcommand.
     */
    public function getMiddleware(): array
    {
        return $this->bot()->resolveMiddleware($this->middleware);
    }

    /**
     * Get the options that were sent to the subcommand.
     */
    protected function getInteractionOptions(Interaction $interaction): Collection
    {
        return $this->parent->getInteractionOptions($interaction)->first()->options;
    }

    /**
     * Get the prefix of the subcommand's interaction routes.
     */
    public function getRoutePrefix(): string
    {
        return "{$this->parent->getRoutePrefix()}.{$this->getName()}";
    }

    /**
     * Retrieve the subcommand signature.
     */
    public function getSignature(): string
    {
        return "{$this->parent->getSignature()} {$this->getName()}";
    }
}
