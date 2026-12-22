<?php

namespace Laracord\Tests\Fixtures\Menus;

use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\User;
use Laracord\Commands\ContextMenu;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class ShowAvatar extends ContextMenu
{
    use HasProperties;

    /**
     * The context menu name.
     *
     * @var string
     */
    protected $name = 'Show Avatar';

    /**
     * The context menu type.
     */
    protected string|int $type = 'user';

    /**
     * Handle the context menu interaction.
     */
    public function handle(Interaction $interaction, ?User $target): void
    {
        $this->handled[] = $target?->id;
    }

    /**
     * The context menu interaction routes.
     */
    public function interactions(): array
    {
        return [
            'wave' => fn (Interaction $interaction) => $this->handled[] = 'wave',
        ];
    }
}
