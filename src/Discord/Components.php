<?php

namespace Laracord\Discord;

use Discord\Builders\Components\ActionRow;
use Discord\Builders\Components\ComponentObject;
use Discord\Builders\Components\Container;
use Discord\Builders\Components\File;
use Discord\Builders\Components\MediaGallery;
use Discord\Builders\Components\Section;
use Discord\Builders\Components\Separator;
use Discord\Builders\Components\TextDisplay;
use Discord\Builders\Components\Thumbnail;
use Exception;
use Illuminate\Support\Str;
use Laracord\Discord\Concerns\BuildsComponents;
use Laracord\Laracord;

class Components
{
    use BuildsComponents;

    /**
     * The bot instance.
     */
    protected ?Laracord $bot = null;

    /**
     * The current container being built.
     */
    protected ?Container $currentContainer = null;

    /**
     * The current section being built.
     */
    protected ?Section $currentSection = null;

    /**
     * The components being built.
     */
    protected array $components = [];

    /**
     * The current action row being built.
     */
    protected ?ActionRow $currentActionRow = null;

    /**
     * Create a new components instance.
     */
    public function __construct(?Laracord $bot = null)
    {
        $this->bot = $bot ?: app('bot');
    }

    /**
     * Make a new components instance.
     */
    public static function make(?Laracord $bot = null): self
    {
        return new static($bot);
    }

    /**
     * Start a new container.
     */
    public function container(string|int|null $accentColor = null, bool $spoiler = false): self
    {
        $this->closeComponents();

        $this->currentContainer = Container::new();

        if (! is_null($accentColor)) {
            $this->currentContainer->setAccentColor($this->parseColor($accentColor));
        }

        if ($spoiler) {
            $this->currentContainer->setSpoiler();
        }

        $this->components[] = $this->currentContainer;

        return $this;
    }

    /**
     * Set the current container's color to success.
     */
    public function success(): self
    {
        $this->ensureContainer();

        $this->currentContainer->setAccentColor($this->colors['success']);

        return $this;
    }

    /**
     * Set the current container's color to error.
     */
    public function error(): self
    {
        $this->ensureContainer();

        $this->currentContainer->setAccentColor($this->colors['error']);

        return $this;
    }

    /**
     * Set the current container's color to warning.
     */
    public function warning(): self
    {
        $this->ensureContainer();

        $this->currentContainer->setAccentColor($this->colors['warning']);

        return $this;
    }

    /**
     * Set the current container's color to info.
     */
    public function info(): self
    {
        $this->ensureContainer();

        $this->currentContainer->setAccentColor($this->colors['info']);

        return $this;
    }

    /**
     * Set the current container's color.
     */
    public function color(int|string $color): self
    {
        $this->ensureContainer();

        $this->currentContainer->setAccentColor($this->parseColor($color));

        return $this;
    }

    /**
     * Get or create the current container.
     */
    protected function ensureContainer(): void
    {
        if (! $this->currentContainer) {
            $this->container();
        }
    }

    /**
     * Close the current section and action row.
     */
    protected function closeComponents(): void
    {
        $this->currentSection = null;
        $this->currentActionRow = null;
    }

    /**
     * Add a component to the current container.
     */
    protected function addComponent(ComponentObject $component): void
    {
        $this->ensureContainer();
        $this->closeComponents();

        $this->currentContainer->addComponent($component);
    }

    /**
     * Parse a media value into its URL.
     */
    protected function parseMedia(string $url): string
    {
        return str_contains($url, '://')
            ? $url
            : "attachment://{$url}";
    }

    /**
     * Add a text display to the current container or section.
     */
    public function text(string|array $text): self
    {
        foreach ((array) $text as $content) {
            $textDisplay = TextDisplay::new($content);

            $this->currentSection
                ? $this->currentSection->addComponent($textDisplay)
                : $this->addComponent($textDisplay);
        }

        return $this;
    }

    /**
     * Add a thumbnail to the current section.
     */
    public function thumbnail(string $url, ?string $description = null, bool $spoiler = false): self
    {
        if (! $this->currentSection) {
            throw new Exception('You must create a section before adding a thumbnail.');
        }

        $thumbnail = Thumbnail::new($this->parseMedia($url));

        if ($description) {
            $thumbnail->setDescription($description);
        }

        if ($spoiler) {
            $thumbnail->setSpoiler();
        }

        $this->currentSection->setAccessory($thumbnail);
        $this->currentSection = null;

        return $this;
    }

    /**
     * Add a button to the current section or action row.
     */
    public function button(
        string $label,
        mixed $value = null,
        mixed $emoji = null,
        string|int|null $style = null,
        bool $disabled = false,
        bool $hidden = false,
        ?string $id = null,
        ?string $route = null,
        array $options = []
    ): self {
        if ($hidden) {
            return $this;
        }

        $button = $this->createButton($label, $value, $emoji, $style, $disabled, $id, $route, $options);

        if ($this->currentSection) {
            return $this->accessory($button);
        }

        if (! $this->currentActionRow || count($this->currentActionRow->getComponents()) >= 5) {
            $this->row();
        }

        $this->currentActionRow->addComponent($button);

        return $this;
    }

    /**
     * Add multiple buttons.
     */
    public function buttons(array $buttons): self
    {
        foreach ($buttons as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $value = [$key, $value];
            }

            $this->button(...$value);
        }

        return $this;
    }

    /**
     * Add a new section.
     */
    public function section(): self
    {
        $this->addComponent($section = Section::new());

        $this->currentSection = $section;

        return $this;
    }

    /**
     * Close the current section.
     */
    public function endSection(): self
    {
        $this->currentSection = null;

        return $this;
    }

    /**
     * Add a custom accessory to the current section.
     */
    public function accessory(mixed $accessory): self
    {
        if (! $this->currentSection) {
            throw new Exception('You must create a section before adding an accessory.');
        }

        $this->currentSection->setAccessory($accessory);
        $this->currentSection = null;

        return $this;
    }

    /**
     * Add a separator to the current container.
     */
    public function separator(bool $divider = true, bool $large = false): self
    {
        $separator = Separator::new()
            ->setDivider($divider)
            ->setSpacing($large ? Separator::SPACING_LARGE : Separator::SPACING_SMALL);

        $this->addComponent($separator);

        return $this;
    }

    /**
     * Add a file to the current container.
     */
    public function file(string $filename, bool $spoiler = false): self
    {
        $file = File::new(Str::after($filename, 'attachment://'));

        if ($spoiler) {
            $file->setSpoiler();
        }

        $this->addComponent($file);

        return $this;
    }

    /**
     * Add a media gallery to the current container.
     */
    public function gallery(array $items): self
    {
        $gallery = MediaGallery::new();

        foreach ($items as $item) {
            $item = is_string($item)
                ? $this->parseMedia($item)
                : $item;

            $gallery->addItem($item);
        }

        $this->addComponent($gallery);

        return $this;
    }

    /**
     * Get the built components.
     */
    public function getComponents(): array
    {
        return $this->components;
    }

    /**
     * Start a new action row.
     */
    public function row(): self
    {
        $this->addComponent($row = ActionRow::new());

        $this->currentActionRow = $row;

        return $this;
    }

    /**
     * Add a select menu in its own action row.
     */
    public function select(
        array $items = [],
        ?callable $listener = null,
        ?string $placeholder = null,
        ?string $id = null,
        bool $disabled = false,
        bool $hidden = false,
        int $minValues = 1,
        int $maxValues = 1,
        ?string $type = null,
        ?string $route = null,
        ?array $options = [],
        ?array $defaults = null
    ): self {
        if ($hidden) {
            return $this;
        }

        $this->addComponent($this->createSelect(
            $items,
            $listener,
            $placeholder,
            $id,
            $disabled,
            $minValues,
            $maxValues,
            $type,
            $route,
            $options,
            $defaults,
        ));

        return $this;
    }
}
