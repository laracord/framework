<?php

namespace Laracord\Tests\Discord;

use Closure;
use Discord\Builders\Components\ComponentObject;
use Discord\Builders\Components\Label;
use Discord\Builders\Components\TextInput;
use Discord\Helpers\ExCollectionInterface;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Collection;
use Laracord\Discord\Modal;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ModalTest extends TestCase
{
    /**
     * The interaction instance.
     */
    protected Interaction $interaction;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot();

        $this->interaction = $this->interaction(Interaction::TYPE_APPLICATION_COMMAND);
    }

    /**
     * Retrieve a labeled component.
     */
    protected static function label(array $component, string $label = '', ?string $description = null): array
    {
        return array_filter([
            'type' => ComponentObject::TYPE_LABEL,
            'label' => $label,
            'component' => $component,
            'description' => $description,
        ]);
    }

    public function test_modals_can_be_shown(): void
    {
        Modal::make()
            ->title('Feedback')
            ->text('Name', required: true)
            ->paragraph('Your message', key: 'message', maxLength: 100)
            ->show($this->interaction);

        $this->assertModalShown(function (array $modal) {
            [$name, $message] = $modal['components'];

            $this->assertSame('Feedback', $modal['title']);
            $this->assertSame('feedback', $modal['custom_id']);

            $this->assertSame('Name', $name['label']);
            $this->assertSame('name', $name['component']['custom_id']);
            $this->assertTrue($name['component']['required']);

            $this->assertSame('Your message', $message['label']);
            $this->assertSame('message', $message['component']['custom_id']);
            $this->assertSame(100, $message['component']['max_length']);

            return true;
        });
    }

    public function test_modals_can_be_submitted(): void
    {
        $name = null;

        Modal::make('Feedback', $this->interaction)
            ->text('Name')
            ->submit(function (Interaction $interaction, ExCollectionInterface $components) use (&$name) {
                $name = $components->get('custom_id', 'name')->value;
            })
            ->show();

        $this->submit(['name' => 'Laracord']);

        $this->assertSame('Laracord', $name);
    }

    public function test_the_submitted_values_are_received(): void
    {
        $submitted = null;

        Modal::make('Feedback', $this->interaction)
            ->content('Tell us about yourself.')
            ->text('Name')
            ->components([TextInput::new('Email', custom_id: 'email')])
            ->select('Owner', type: 'user')
            ->upload('Photo')
            ->radio('Size', ['Small' => 1, 'Large' => 2])
            ->checkboxes('Traits', ['shy' => ['label' => 'Shy'], 'loud' => ['label' => 'Loud']])
            ->checkbox('I agree', key: 'agree')
            ->color('Color')
            ->submit(function (Interaction $interaction, ExCollectionInterface $components, Collection $values) use (&$submitted) {
                $submitted = $values->all();
            })
            ->show();

        $this->submit($values = [
            'name' => 'Laracord',
            'email' => 'hello@example.com',
            'owner' => ['5'],
            'photo' => ['77'],
            'size' => null,
            'traits' => ['shy', 'loud'],
            'agree' => false,
            'color' => 255,
        ]);

        $this->assertSame($values, $submitted);
    }

    public function test_modals_can_be_opened_more_than_once(): void
    {
        $submitted = [];

        foreach (['Alice', 'Bob'] as $name) {
            Modal::make('Feedback', $this->interaction(Interaction::TYPE_APPLICATION_COMMAND))
                ->text('Name')
                ->submit(function () use (&$submitted, $name) {
                    $submitted[] = $name;
                })
                ->show();
        }

        $this->submit();

        $this->assertSame(['Bob'], $submitted);
    }

    public function test_modals_can_have_a_long_id(): void
    {
        $submitted = false;

        Modal::make('Feedback', $this->interaction)
            ->id($id = str_repeat('a', 100))
            ->text('Name')
            ->submit(function () use (&$submitted) {
                $submitted = true;
            })
            ->show();

        $this->submit();

        $this->assertTrue($submitted);

        $this->assertModalShown(
            fn (array $modal) => strlen($modal['custom_id']) === 100
                && str_starts_with($modal['custom_id'], substr($id, 0, 83))
        );
    }

    public function test_a_submit_callback_is_not_required(): void
    {
        Modal::make('Feedback', $this->interaction)->text('Name')->show();

        $this->submit(['name' => 'Laracord'])->assertMessageCount(0);
    }

    #[DataProvider('inputs')]
    public function test_modals_can_contain_inputs(Closure $input, array $expected): void
    {
        $modal = Modal::make('Feedback');

        $input($modal);

        $this->assertEquals([$expected], json_decode(json_encode($modal->getComponents()), true));
    }

    /**
     * The modal inputs.
     */
    public static function inputs(): array
    {
        return [
            'content' => [
                fn (Modal $modal) => $modal->content('Hello'),
                ['type' => ComponentObject::TYPE_TEXT_DISPLAY, 'content' => 'Hello'],
            ],
            'text' => [
                fn (Modal $modal) => $modal->text('Pet name', required: true, description: 'Be nice.'),
                static::label([
                    'type' => ComponentObject::TYPE_TEXT_INPUT,
                    'style' => TextInput::STYLE_SHORT,
                    'custom_id' => 'petName',
                    'required' => true,
                ], 'Pet name', 'Be nice.'),
            ],
            'select' => [
                fn (Modal $modal) => $modal->select('Pet', ['Cat' => 'cat', 'Dog' => 'dog'], defaults: ['dog']),
                static::label([
                    'type' => ComponentObject::TYPE_STRING_SELECT,
                    'custom_id' => 'pet',
                    'options' => [
                        ['label' => 'Cat', 'value' => 'cat'],
                        ['label' => 'Dog', 'value' => 'dog', 'default' => true],
                    ],
                    'min_values' => 1,
                    'max_values' => 1,
                    'required' => false,
                ], 'Pet'),
            ],
            'user select' => [
                fn (Modal $modal) => $modal->select('Owner', type: 'user', defaults: ['5'], required: true),
                static::label([
                    'type' => ComponentObject::TYPE_USER_SELECT,
                    'custom_id' => 'owner',
                    'default_values' => [['id' => '5', 'type' => 'user']],
                    'min_values' => 1,
                    'max_values' => 1,
                    'required' => true,
                ], 'Owner'),
            ],
            'channel select' => [
                fn (Modal $modal) => $modal->select('Channel', type: 'channel', options: ['channel_types' => [Channel::TYPE_GUILD_TEXT]]),
                static::label([
                    'type' => ComponentObject::TYPE_CHANNEL_SELECT,
                    'custom_id' => 'channel',
                    'channel_types' => [Channel::TYPE_GUILD_TEXT],
                    'min_values' => 1,
                    'max_values' => 1,
                    'required' => false,
                ], 'Channel'),
            ],
            'radio' => [
                fn (Modal $modal) => $modal->radio('Size', ['Small' => 1, 'Large' => 2], default: 2),
                static::label([
                    'type' => ComponentObject::TYPE_RADIO_GROUP,
                    'custom_id' => 'size',
                    'options' => [
                        ['label' => 'Small', 'value' => '1', 'default' => false],
                        ['label' => 'Large', 'value' => '2', 'default' => true],
                    ],
                    'required' => false,
                ], 'Size'),
            ],
            'checkboxes' => [
                fn (Modal $modal) => $modal->checkboxes('Traits', [
                    'shy' => ['label' => 'Shy', 'description' => 'Hides a lot.'],
                    'loud' => ['label' => 'Loud'],
                ], maxValues: 2, defaults: ['shy'], required: true),
                static::label([
                    'type' => ComponentObject::TYPE_CHECKBOX_GROUP,
                    'custom_id' => 'traits',
                    'options' => [
                        ['label' => 'Shy', 'value' => 'shy', 'description' => 'Hides a lot.', 'default' => true],
                        ['label' => 'Loud', 'value' => 'loud', 'default' => false],
                    ],
                    'max_values' => 2,
                    'required' => true,
                ], 'Traits'),
            ],
            'checkbox' => [
                fn (Modal $modal) => $modal->checkbox('I agree', key: 'agree', checked: true),
                static::label([
                    'type' => ComponentObject::TYPE_CHECKBOX,
                    'custom_id' => 'agree',
                    'default' => true,
                ], 'I agree'),
            ],
            'upload' => [
                fn (Modal $modal) => $modal->upload('Photo', maxValues: 3, types: ['image']),
                static::label([
                    'type' => ComponentObject::TYPE_FILE_UPLOAD,
                    'custom_id' => 'photo',
                    'min_values' => 1,
                    'max_values' => 3,
                    'file_types' => ['image'],
                    'required' => false,
                ], 'Photo'),
            ],
            'color' => [
                fn (Modal $modal) => $modal->color('Color', default: '#0000ff'),
                static::label([
                    'type' => ComponentObject::TYPE_COLOR_PICKER,
                    'custom_id' => 'color',
                    'default' => 255,
                    'required' => false,
                ], 'Color'),
            ],
        ];
    }

    public function test_invalid_select_options_are_logged(): void
    {
        Modal::make('Feedback')->select('Pet', ['Cat', 'Dog'], options: ['unknown' => true]);

        $this->assertLogged('Invalid string select option unknown');
    }

    public function test_other_components_can_be_added(): void
    {
        $components = Modal::make('Feedback')
            ->components([
                TextInput::new('Name', custom_id: 'name'),
                Label::new('Email', TextInput::new(custom_id: 'email')),
            ])
            ->getComponents();

        [$name, $email] = json_decode(json_encode($components), true);

        $this->assertSame(ComponentObject::TYPE_ACTION_ROW, $name['type']);
        $this->assertSame('name', $name['components'][0]['custom_id']);

        $this->assertSame(ComponentObject::TYPE_LABEL, $email['type']);
        $this->assertSame('email', $email['component']['custom_id']);
    }

    public function test_an_interaction_is_required(): void
    {
        $this->expectExceptionMessage('You must provide an interaction to show the modal.');

        Modal::make('Feedback')->text('Name')->show();
    }

    public function test_a_component_is_required(): void
    {
        $this->expectExceptionMessage('The modal must have at least one component.');

        Modal::make('Feedback')->show($this->interaction);
    }
}
