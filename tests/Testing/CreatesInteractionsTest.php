<?php

namespace Laracord\Tests\Testing;

use Closure;
use Discord\Parts\Interactions\Interaction;
use Discord\WebSockets\Event;
use Illuminate\Support\Collection;
use Laracord\Discord\Components;
use Laracord\Discord\Modal;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Menus\ShowAvatar;
use Laracord\Tests\Fixtures\SlashCommands\GreetCommand;
use Laracord\Tests\Fixtures\SlashCommands\SettingsCommand;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;

class CreatesInteractionsTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot(fn (Laracord $bot) => $bot
            ->registerSlashCommands([GreetCommand::class, SettingsCommand::class])
            ->registerContextMenu(ShowAvatar::class)
        );
    }

    public function test_interactions_contain_their_member(): void
    {
        $received = null;

        $this->discord()->on(Event::INTERACTION_CREATE, function (Interaction $interaction) use (&$received) {
            $received = $interaction;
        });

        $this->asUser('5', ['permissions' => '4'])->slash('greet', ['who' => 'Alice']);

        $this->assertSame('5', $received->user->id);
        $this->assertSame('100', $received->guild->id);
        $this->assertTrue($received->member->permissions->ban_members);

        $this->inDirectMessages()->slash('greet');

        $this->assertSame('5', $received->user->id);
        $this->assertNull($received->member);
        $this->assertNull($received->guild);
    }

    public function test_subcommands_can_be_used(): void
    {
        $this->slash('settings owner', ['user' => ['id' => '5', 'username' => 'alice'], 'silent' => false]);
        $this->slash('settings owner', ['user' => '6']);

        $this->assertSame(
            [['alice', false], ['user-6', null]],
            $this->bot()->getSlashCommand('settings')->handled
        );

        $this->assertTrue($this->discord()->guilds->first()->members->has('5', '6'));
    }

    public function test_buttons_can_be_clicked_by_their_label(): void
    {
        $clicked = null;

        $components = Components::make()->section()->text('Hello')->button('Wave', function (Interaction $interaction) use (&$clicked) {
            $clicked = $interaction->message->id;
        });

        $this->message()->withComponents($components)->send('200');

        $this->click('Wave');

        $this->assertSame($this->driver()->messages()->value('id'), $clicked);
    }

    public function test_edited_messages_keep_their_id(): void
    {
        $id = null;

        $finish = function (Interaction $interaction) use (&$id) {
            $id = $interaction->message->id;
        };

        $this->message('First')
            ->button('Next', fn (Interaction $interaction) => $this->message('Second')->button('Finish', $finish)->edit($interaction))
            ->send('200');

        $this->click('Next')->assertMessageEdited('Second')->click('Finish');

        $this->assertSame($this->driver()->messages()->value('id'), $id);
    }

    public function test_options_can_be_selected(): void
    {
        $selected = [];

        $listener = function (Interaction $interaction) use (&$selected) {
            $selected[] = $interaction->data->values;
        };

        $this->bot()->registerInteractions('pet', ['pick' => $listener, 'owner' => $listener]);

        $this->message('Hello')
            ->select(['Cat', 'Dog'], placeholder: 'Pick a pet', id: 'pet@pick')
            ->select(type: 'user', placeholder: 'Pick an owner', id: 'pet@owner')
            ->send('200');

        $this->select('Pick a pet', 'Cat')->select('Pick an owner', ['5', '6']);

        $this->assertSame([['Cat'], ['5', '6']], $selected);
    }

    public function test_modals_are_submitted_with_their_defaults(): void
    {
        $submitted = null;

        Modal::make('Feedback', $this->interaction(Interaction::TYPE_APPLICATION_COMMAND))
            ->text('Name', value: 'Alice')
            ->text('Email')
            ->select('Pet', ['Cat' => 'cat', 'Dog' => 'dog'], defaults: ['dog'])
            ->select('Owner', type: 'user', defaults: ['5'])
            ->radio('Size', ['Small' => 1, 'Large' => 2], default: 2)
            ->checkbox('I agree', key: 'agree', checked: true)
            ->submit(function (Interaction $interaction, mixed $components, Collection $values) use (&$submitted) {
                $submitted = $values->all();
            })
            ->show();

        $this->submit(['email' => 'alice@example.com', 'size' => null]);

        $this->assertSame([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'pet' => ['dog'],
            'owner' => ['5'],
            'size' => null,
            'agree' => true,
        ], $submitted);
    }

    #[DataProvider('mistakes')]
    public function test_mistakes_are_explained(Closure $action, string $message): void
    {
        $this->message('Hello')->button('Disabled', id: 'disabled', disabled: true)->send('200');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage($message);

        $action->call($this);
    }

    /**
     * The mistakes made by a test.
     */
    public static function mistakes(): array
    {
        return [
            'unknown command' => [
                fn () => $this->slash('missing'),
                'The [missing] slash command is not registered.',
            ],
            'unknown subcommand' => [
                fn () => $this->slash('settings missing'),
                'The [settings missing] slash command does not exist.',
            ],
            'missing subcommand' => [
                fn () => $this->slash('settings'),
                'The [settings] slash command requires a subcommand.',
            ],
            'unknown option' => [
                fn () => $this->slash('greet', ['missing' => true]),
                'The [missing] option does not exist on the [greet] slash command.',
            ],
            'missing option' => [
                fn () => $this->slash('settings owner'),
                'The [user] option is required by the [settings owner] slash command.',
            ],
            'unknown menu' => [
                fn () => $this->menu('Missing'),
                'The [Missing] context menu is not registered.',
            ],
            'unknown button' => [
                fn () => $this->click('Missing'),
                'The [Missing] component was not sent.',
            ],
            'disabled button' => [
                fn () => $this->click('Disabled'),
                'The [Disabled] component is disabled.',
            ],
            'missing modal' => [
                fn () => $this->submit(),
                'A modal was not shown.',
            ],
        ];
    }

    public function test_unknown_modal_inputs_are_explained(): void
    {
        Modal::make('Feedback', $this->interaction(Interaction::TYPE_APPLICATION_COMMAND))->text('Name')->show();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('The [missing] input does not exist on the [Feedback] modal.');

        $this->submit(['missing' => true]);
    }
}
