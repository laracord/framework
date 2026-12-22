<?php

namespace Laracord\Discord;

use Discord\Builders\Components\ActionRow;
use Discord\Builders\Components\Checkbox;
use Discord\Builders\Components\CheckboxGroup;
use Discord\Builders\Components\ColorPicker;
use Discord\Builders\Components\FileUpload;
use Discord\Builders\Components\Group;
use Discord\Builders\Components\GroupOption;
use Discord\Builders\Components\Interactive;
use Discord\Builders\Components\Label;
use Discord\Builders\Components\RadioGroup;
use Discord\Builders\Components\TextDisplay;
use Discord\Builders\Components\TextInput;
use Discord\Parts\Interactions\Interaction;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laracord\Discord\Concerns\BuildsSelects;
use React\Promise\PromiseInterface;

class Modal
{
    use BuildsSelects;

    /**
     * The interaction instance.
     */
    protected ?Interaction $interaction = null;

    /**
     * The modal title.
     */
    protected string $title = '';

    /**
     * The modal ID.
     */
    protected ?string $id = null;

    /**
     * The modal components.
     */
    protected array $components = [];

    /**
     * The modal submit callback.
     *
     * @var callable|null
     */
    protected $submit = null;

    /**
     * Create a new Discord modal instance
     */
    public function __construct(?string $title = null, ?Interaction $interaction = null)
    {
        $this->title = $title ?? '';
        $this->interaction = $interaction;
    }

    /**
     * Make a new Discord modal instance
     */
    public static function make(?string $title = null, ?Interaction $interaction = null): self
    {
        return new static($title, $interaction);
    }

    /**
     * Set the modal title.
     */
    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Set the modal ID.
     */
    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Set the modal components.
     */
    public function components(array $components): self
    {
        $this->components = [...$this->components, ...$components];

        return $this;
    }

    /**
     * Set the modal submit callback.
     */
    public function submit(callable $submit): self
    {
        $this->submit = $submit;

        return $this;
    }

    /**
     * Add text content to the modal.
     */
    public function content(string $content): self
    {
        $this->components[] = TextDisplay::new($content);

        return $this;
    }

    /**
     * Add a text input component to the modal.
     */
    public function text(
        string $label,
        ?string $key = null,
        ?int $minLength = null,
        ?int $maxLength = null,
        ?string $placeholder = null,
        ?string $value = null,
        bool $required = false,
        ?string $description = null
    ): self {
        $input = TextInput::new(style: TextInput::STYLE_SHORT)
            ->setMinLength($minLength)
            ->setMaxLength($maxLength)
            ->setPlaceholder($placeholder)
            ->setValue($value);

        return $this->addInput($label, $input, $key, $description, ['required' => $required]);
    }

    /**
     * Add a paragraph input component to the modal.
     */
    public function paragraph(
        string $label,
        ?string $key = null,
        ?int $minLength = null,
        ?int $maxLength = null,
        ?string $placeholder = null,
        ?string $value = null,
        bool $required = false,
        ?string $description = null
    ): self {
        $input = TextInput::new(style: TextInput::STYLE_PARAGRAPH)
            ->setMinLength($minLength)
            ->setMaxLength($maxLength)
            ->setPlaceholder($placeholder)
            ->setValue($value);

        return $this->addInput($label, $input, $key, $description, ['required' => $required]);
    }

    /**
     * Add a select menu to the modal.
     */
    public function select(
        string $label,
        array $items = [],
        ?string $key = null,
        ?string $placeholder = null,
        int $minValues = 1,
        int $maxValues = 1,
        ?string $type = null,
        ?array $defaults = null,
        bool $required = false,
        ?string $description = null,
        array $options = []
    ): self {
        $select = $this->buildSelect($items, $placeholder, $minValues, $maxValues, $type, $defaults);

        $this->applyOptions($select, $options);

        return $this->addInput($label, $select, $key, $description, ['required' => $required]);
    }

    /**
     * Add a radio group to the modal.
     */
    public function radio(
        string $label,
        array $items,
        ?string $key = null,
        string|int|null $default = null,
        bool $required = false,
        ?string $description = null
    ): self {
        $group = $this->buildGroup(RadioGroup::new(), $items, [$default]);

        return $this->addInput($label, $group, $key, $description, ['required' => $required]);
    }

    /**
     * Add a checkbox group to the modal.
     */
    public function checkboxes(
        string $label,
        array $items,
        ?string $key = null,
        ?int $minValues = null,
        ?int $maxValues = null,
        array $defaults = [],
        bool $required = false,
        ?string $description = null
    ): self {
        $group = $this->buildGroup(CheckboxGroup::new(), $items, $defaults)
            ->setMinValues($minValues)
            ->setMaxValues($maxValues);

        return $this->addInput($label, $group, $key, $description, ['required' => $required]);
    }

    /**
     * Add a checkbox to the modal.
     */
    public function checkbox(string $label, ?string $key = null, bool $checked = false, ?string $description = null): self
    {
        return $this->addInput($label, Checkbox::new(), $key, $description, ['default' => $checked]);
    }

    /**
     * Add a file upload to the modal.
     */
    public function upload(
        string $label,
        ?string $key = null,
        int $minValues = 1,
        int $maxValues = 1,
        ?array $types = null,
        bool $required = false,
        ?string $description = null
    ): self {
        $upload = FileUpload::new()
            ->setMinValues($minValues)
            ->setMaxValues($maxValues)
            ->setFileTypes($types);

        return $this->addInput($label, $upload, $key, $description, ['required' => $required]);
    }

    /**
     * Add a color picker to the modal.
     */
    public function color(
        string $label,
        ?string $key = null,
        string|int|null $default = null,
        bool $required = false,
        ?string $description = null
    ): self {
        return $this->addInput($label, ColorPicker::new(default: $default), $key, $description, ['required' => $required]);
    }

    /**
     * Add a labeled input to the modal.
     */
    protected function addInput(string $label, Interactive $input, ?string $key, ?string $description, array $attributes): self
    {
        $input->setCustomId($key ?? Str::camel($label));

        $this->components[] = Label::new($label, [...$input->jsonSerialize(), ...$attributes], $description);

        return $this;
    }

    /**
     * Add the options to a radio or checkbox group.
     */
    protected function buildGroup(Group $group, array $items, array $defaults): Group
    {
        foreach ($this->parseOptions($items, $defaults) as $option) {
            $group->addOption(
                (new GroupOption($option['value'], $option['label']))
                    ->setDescription($option['description'])
                    ->setDefault($option['default'])
            );
        }

        return $group;
    }

    /**
     * Show the modal.
     */
    public function show(?Interaction $interaction = null): PromiseInterface
    {
        $interaction ??= $this->interaction;

        if (! $interaction) {
            throw new Exception('You must provide an interaction to show the modal.');
        }

        return $interaction->showModal(
            $this->getTitle(),
            $this->getCustomId(),
            $this->getComponents(),
            $this->submit
                ? fn (Interaction $interaction, $components) => app('bot')->dispatch(
                    fn () => ($this->submit)($interaction, $components, $this->getValues($interaction))
                )
                : null
        );
    }

    /**
     * Retrieve the modal custom ID.
     */
    protected function getCustomId(): string
    {
        $id = $this->getId() ?? Str::camel($this->getTitle());

        // Prevent other open modals from handling the submission.
        return $this->submit
            ? Str::substr($id, 0, 83).'#'.Str::random(16)
            : $id;
    }

    /**
     * Retrieve the submitted values.
     */
    protected function getValues(Interaction $interaction): Collection
    {
        $data = json_decode(json_encode($interaction->getRawAttributes()['data']), true);

        return collect($data['components'] ?? [])
            ->map(fn (array $component) => $component['component'] ?? $component['components'][0] ?? [])
            ->filter(fn (array $component) => isset($component['custom_id']))
            ->mapWithKeys(fn (array $component) => [
                $component['custom_id'] => $component['values'] ?? $component['value'] ?? null,
            ]);
    }

    /**
     * Retrieve the modal components.
     */
    public function getComponents(): array
    {
        $components = collect($this->components)
            ->map(fn ($component) => $component instanceof Interactive
                ? ActionRow::new()->addComponent($component)
                : $component
            );

        if ($components->isEmpty()) {
            throw new Exception('The modal must have at least one component.');
        }

        return $components->all();
    }

    /**
     * Retrieve the modal title.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Retrieve the modal ID.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Retrieve the modal submit callback.
     */
    public function getSubmit(): ?callable
    {
        return $this->submit;
    }
}
