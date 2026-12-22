<?php

namespace Laracord\Tests\Discord;

use Closure;
use Discord\Builders\Components\Button;
use Discord\Builders\Components\ComponentObject;
use Discord\Builders\Components\MenuActionItem;
use Discord\Builders\Components\TextDisplay;
use Discord\Builders\Components\Thumbnail;
use Discord\Parts\Interactions\Interaction;
use Laracord\Discord\Components;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ComponentsTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot();
    }

    /**
     * Assert that the components are rendered as expected.
     */
    protected function assertRendered(array $expected, Components $components): void
    {
        $this->assertSame($expected, array_map($this->describe(...), $this->render($components)));
    }

    /**
     * Render the components.
     */
    protected function render(Components $components): array
    {
        return json_decode(json_encode($components->getComponents()), true);
    }

    /**
     * Describe a rendered component.
     */
    protected function describe(array $component): string|array
    {
        $children = array_map($this->describe(...), $component['components'] ?? []);

        return match ($component['type']) {
            ComponentObject::TYPE_CONTAINER => ['container' => $children],
            ComponentObject::TYPE_ACTION_ROW => ['row' => $children],
            ComponentObject::TYPE_SECTION => ['section' => [...$children, $this->describe($component['accessory'])]],
            ComponentObject::TYPE_BUTTON => "button {$component['label']}",
            ComponentObject::TYPE_TEXT_DISPLAY => "text {$component['content']}",
            ComponentObject::TYPE_THUMBNAIL => "thumbnail {$component['media']['url']}",
            ComponentObject::TYPE_FILE => "file {$component['file']['url']}",
            ComponentObject::TYPE_MEDIA_GALLERY => ['gallery' => array_column(array_column($component['items'], 'media'), 'url')],
            ComponentObject::TYPE_SEPARATOR => 'separator',
            ComponentObject::TYPE_STRING_SELECT => 'select',
            ComponentObject::TYPE_USER_SELECT => 'user select',
            ComponentObject::TYPE_COLLAPSIBLE => ['collapsible' => array_map(
                fn (array $item) => [$item['label'] => array_map($this->describe(...), $item['components'])],
                $component['items']
            )],
            ComponentObject::TYPE_OVERFLOW_MENU => ['overflow' => array_map(
                fn (array $group) => array_column($group['components'], 'label'),
                $component['groups']
            )],
        };
    }

    public function test_components_are_rendered_in_order(): void
    {
        $components = Components::make()
            ->button('One', id: 'one')
            ->text('Hello')
            ->button('Two', id: 'two')
            ->separator()
            ->button('Three', id: 'three')
            ->select(['Option'], id: 'select')
            ->button('Four', id: 'four');

        $this->assertRendered([
            ['container' => [
                ['row' => ['button One']],
                'text Hello',
                ['row' => ['button Two']],
                'separator',
                ['row' => ['button Three']],
                ['row' => ['select']],
                ['row' => ['button Four']],
            ]],
        ], $components);
    }

    public function test_containers_are_isolated(): void
    {
        $components = Components::make()
            ->container()
            ->text('One')
            ->button('One', id: 'one')
            ->container()
            ->button('Two', id: 'two');

        $this->assertRendered([
            ['container' => ['text One', ['row' => ['button One']]]],
            ['container' => [['row' => ['button Two']]]],
        ], $components);
    }

    public function test_sections_are_closed_by_their_accessory(): void
    {
        $components = Components::make()
            ->section()
            ->text('One')
            ->button('One', id: 'one')
            ->text('Two')
            ->button('Two', id: 'two')
            ->section()
            ->text('Three')
            ->thumbnail('https://laracord.com/logo.png')
            ->text('Four');

        $this->assertRendered([
            ['container' => [
                ['section' => ['text One', 'button One']],
                'text Two',
                ['row' => ['button Two']],
                ['section' => ['text Three', 'thumbnail https://laracord.com/logo.png']],
                'text Four',
            ]],
        ], $components);
    }

    #[DataProvider('thumbnailSizes')]
    public function test_thumbnails_can_be_sized(string|int|null $size, ?int $expected): void
    {
        $components = Components::make()
            ->section()
            ->text('Cat')
            ->thumbnail('https://laracord.com/logo.png', size: $size);

        $thumbnail = $this->render($components)[0]['components'][0]['accessory'];

        $this->assertSame($expected, $thumbnail['size'] ?? null);
    }

    /**
     * The thumbnail sizes.
     */
    public static function thumbnailSizes(): array
    {
        return [
            'default' => [null, null],
            'large' => ['large', Thumbnail::SIZE_LARGE],
            'medium' => ['medium', Thumbnail::SIZE_MEDIUM],
            'small' => ['small', Thumbnail::SIZE_SMALL],
            'constant' => [Thumbnail::SIZE_MEDIUM_RESPONSIVE, Thumbnail::SIZE_MEDIUM_RESPONSIVE],
        ];
    }

    public function test_sections_are_closed_by_other_components(): void
    {
        [$first, $second] = Components::make()
            ->section()
            ->text('One')
            ->container()
            ->text('Two')
            ->getComponents();

        $this->assertCount(1, $first->getComponents()[0]->getComponents());
        $this->assertCount(1, $second->getComponents());
    }

    public function test_buttons_wrap_into_a_new_row(): void
    {
        $components = Components::make();

        foreach (range(1, 6) as $i) {
            $components->button((string) $i, id: "button-{$i}");
        }

        $this->assertRendered([
            ['container' => [
                ['row' => ['button 1', 'button 2', 'button 3', 'button 4', 'button 5']],
                ['row' => ['button 6']],
            ]],
        ], $components);
    }

    public function test_buttons_can_have_a_listener(): void
    {
        $clicked = false;

        $components = Components::make()->button('Click', function () use (&$clicked) {
            $clicked = true;
        });

        $this->message()->withComponents($components)->send('200');

        $this->click('Click');

        $this->assertTrue($clicked);
    }

    public function test_routes_are_prefixed_when_added_to_a_message(): void
    {
        $votes = [];

        $this->bot()->registerInteractions('poll', [
            'vote:{pizza}' => function (Interaction $interaction, string $pizza) use (&$votes) {
                $votes[] = $pizza;
            },
        ]);

        $components = Components::make()
            ->button('Cheese', route: 'vote:cheese')
            ->overflow([['Olives', 'route' => 'vote:olives']])
            ->collapsible('More', fn (Components $components) => $components->button('Mushroom', route: 'vote:mushroom'));

        $this->message()->routePrefix('poll')->withComponents($components)->send('200');

        $this->click('Cheese')->click('Olives')->click('Mushroom');

        $this->assertSame(['cheese', 'olives', 'mushroom'], $votes);
    }

    #[DataProvider('prefixedRoutes')]
    public function test_routes_with_a_prefix_are_kept(Closure $components, string $route): void
    {
        $components = $components();

        $this->message()->routePrefix('poll')->withComponents($components);

        [$container] = $this->render($components);

        $this->assertSame($route, $container['components'][0]['components'][0]['custom_id']);
    }

    /**
     * The components with a prefixed route.
     */
    public static function prefixedRoutes(): array
    {
        return [
            'route' => [fn () => Components::make()->button('Order', route: 'pizza@order:1'), 'pizza@order:1'],
            'components' => [fn () => Components::make()->routePrefix('pizza')->button('Order', route: 'order:1'), 'pizza@order:1'],
            'parameter' => [fn () => Components::make()->button('Order', route: 'order:alice@example.com'), 'poll@order:alice@example.com'],
        ];
    }

    public function test_components_can_be_reused_by_other_commands(): void
    {
        $components = Components::make()->button('Order', route: 'order');

        foreach (['pizza', 'pasta'] as $command) {
            $this->message()->routePrefix($command)->withComponents($components);

            [$container] = $this->render($components);

            $this->assertSame("{$command}@order", $container['components'][0]['components'][0]['custom_id']);
        }
    }

    public function test_buttons_require_an_action(): void
    {
        $this->expectExceptionMessage('Message buttons must contain a valid `value`, `route`, or `id`.');

        Components::make()->button('Click');
    }

    public function test_items_are_added_to_the_current_collapsible(): void
    {
        $components = Components::make()
            ->collapsible('One', fn (Components $components) => $components->text('First')->button('Go', id: 'go'))
            ->collapsible('Two', fn (Components $components) => $components->text('Second'), expanded: true)
            ->text('Between')
            ->collapsible('Three', fn (Components $components) => $components->text('Third'), 'More');

        $this->assertRendered([
            ['container' => [
                ['collapsible' => [
                    ['One' => ['text First', ['row' => ['button Go']]]],
                    ['Two' => ['text Second']],
                ]],
                'text Between',
                ['collapsible' => [
                    ['Three' => ['text Third']],
                ]],
            ]],
        ], $components);

        [$container] = $this->render($components);
        [$first, , $second] = $container['components'];

        $this->assertFalse($first['items'][0]['expanded'] ?? false);
        $this->assertTrue($first['items'][1]['expanded']);
        $this->assertSame('More', $second['items'][0]['description']);
    }

    public function test_collapsibles_wrap_after_ten_items(): void
    {
        $components = Components::make();

        foreach (range(1, 11) as $i) {
            $components->collapsible("Item {$i}", fn (Components $components) => $components->text('Hello'));
        }

        [$container] = $this->render($components);

        $this->assertSame([10, 1], array_map(count(...), array_column($container['components'], 'items')));
    }

    public function test_collapsibles_share_the_route_prefix(): void
    {
        [$container] = $this->render(
            Components::make()
                ->routePrefix('pet')
                ->collapsible('Pet', fn (Components $components) => $components->button('Feed', route: 'feed'))
        );

        $this->assertSame('pet@feed', $container['components'][0]['items'][0]['components'][0]['components'][0]['custom_id']);
    }

    public function test_overflow_menus_can_be_added(): void
    {
        $components = Components::make()
            ->section()
            ->text('One')
            ->overflow([['Edit', 'id' => 'edit']])
            ->button('Save', id: 'save')
            ->overflow([
                ['Edit', 'id' => 'edit'],
                ['Secret', 'id' => 'secret', 'hidden' => true],
                'Docs' => 'https://laracord.com',
                'Danger' => [['Delete', 'id' => 'delete', 'style' => 'danger']],
                'Hidden' => [['Secret', 'id' => 'secret', 'hidden' => true]],
            ])
            ->overflow([]);

        $this->assertRendered([
            ['container' => [
                ['section' => ['text One', ['overflow' => [['Edit']]]]],
                ['row' => ['button Save', ['overflow' => [['Edit', 'Docs'], ['Delete']]]]],
            ]],
        ], $components);
    }

    public function test_overflow_menu_actions_can_be_customized(): void
    {
        [$container] = $this->render(
            Components::make()->routePrefix('pet')->overflow([
                'Docs' => 'https://laracord.com',
                'Manage' => [
                    ['Delete', 'route' => 'delete:1', 'style' => 'danger', 'emoji' => '🗑️', 'description' => 'Say goodbye.', 'disabled' => true],
                ],
            ])
        );

        [$actions, $manage] = $container['components'][0]['components'][0]['groups'];

        $this->assertArrayNotHasKey('label', $actions);
        $this->assertSame(MenuActionItem::STYLE_LINK, $actions['components'][0]['style']);
        $this->assertSame('https://laracord.com', $actions['components'][0]['url']);

        $this->assertSame('Manage', $manage['label']);
        $this->assertSame([
            'type' => ComponentObject::TYPE_MENU_ACTION_ITEM,
            'label' => 'Delete',
            'style' => MenuActionItem::STYLE_DANGER,
            'custom_id' => 'pet@delete:1',
            'description' => 'Say goodbye.',
            'disabled' => true,
            'emoji' => ['name' => '🗑️'],
        ], $manage['components'][0]);
    }

    public function test_overflow_menu_actions_require_an_action(): void
    {
        $this->expectExceptionMessage('Menu actions must contain a valid `url`, `route`, or `id`.');

        Components::make()->overflow([['Edit']]);
    }

    public function test_other_components_can_be_added(): void
    {
        $components = Components::make()
            ->button('One', id: 'one')
            ->addComponent(TextDisplay::new('Hello'))
            ->button('Two', id: 'two');

        $this->assertRendered([
            ['container' => [['row' => ['button One']], 'text Hello', ['row' => ['button Two']]]],
        ], $components);
    }

    public function test_text_is_not_truncated(): void
    {
        $components = Components::make()->text(['One', 'Two', 'Three', 'Four']);

        $this->assertRendered([
            ['container' => ['text One', 'text Two', 'text Three', 'text Four']],
        ], $components);
    }

    public function test_filenames_reference_attachments(): void
    {
        $components = Components::make()
            ->section()
            ->text('Cat')
            ->thumbnail('cat.png')
            ->gallery(['cat.png', 'attachment://dog.png', 'https://laracord.com/logo.png'])
            ->file('cat.txt')
            ->file('attachment://dog.txt');

        $this->assertRendered([
            ['container' => [
                ['section' => ['text Cat', 'thumbnail attachment://cat.png']],
                ['gallery' => ['attachment://cat.png', 'attachment://dog.png', 'https://laracord.com/logo.png']],
                'file attachment://cat.txt',
                'file attachment://dog.txt',
            ]],
        ], $components);
    }

    public function test_a_select_menu_can_be_the_first_component(): void
    {
        $components = Components::make()->select(type: 'user', id: 'user');

        $this->assertRendered([
            ['container' => [['row' => ['user select']]]],
        ], $components);
    }

    public function test_select_menus_can_have_defaults(): void
    {
        [$container] = $this->render(
            Components::make()
                ->select(['One' => '1', 'Two' => '2'], id: 'string', defaults: ['2'])
                ->select(type: 'role', id: 'role', defaults: ['500'])
        );

        [$string, $role] = array_merge(...array_column($container['components'], 'components'));

        $this->assertSame([false, true], array_map(fn (array $option) => $option['default'] ?? false, $string['options']));
        $this->assertSame([['id' => '500', 'type' => 'role']], $role['default_values']);
    }

    #[DataProvider('styles')]
    public function test_buttons_can_be_styled(string|int|null $style, int $expected): void
    {
        [$container] = $this->render(Components::make()->button('Button', id: 'button', style: $style));

        $this->assertSame($expected, $container['components'][0]['components'][0]['style']);
    }

    /**
     * The button styles.
     */
    public static function styles(): array
    {
        return [
            'default' => [null, Button::STYLE_PRIMARY],
            'name' => ['danger', Button::STYLE_DANGER],
            'constant' => [Button::STYLE_DANGER, Button::STYLE_DANGER],
        ];
    }

    #[DataProvider('colors')]
    public function test_containers_can_be_colored(string|int $color, int $expected): void
    {
        [$container] = $this->render(Components::make()->container($color));

        $this->assertSame($expected, $container['accent_color']);
    }

    /**
     * The container colors.
     */
    public static function colors(): array
    {
        return [
            'name' => ['error', 15158332],
            'hex' => ['#ff0000', 0xFF0000],
            'integer' => [0xFF0000, 0xFF0000],
            'black' => [0, 0],
        ];
    }
}
