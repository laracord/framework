<?php

namespace Laracord\Tests\Commands;

use Laracord\Commands\HelpCommand;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Commands\EchoCommand;
use Laracord\Tests\Fixtures\Commands\ExplodingCommand;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class HelpCommandTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot(fn (Laracord $bot) => $bot->registerCommands([
            HelpCommand::class,
            ExplodingCommand::class,
            EchoCommand::class,
        ]));
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        HelpCommand::setPerPage(12);

        parent::tearDown();
    }

    public function test_commands_are_listed_by_name(): void
    {
        $this->say('!help')->assertMessageSent(function (array $message) {
            [$embed] = $message['embeds'];

            return $embed['title'] === 'Command Help'
                && $embed['description'] === 'Showing a list of 2 available command(s):'
                && array_column($embed['fields'], 'name') === ['!echo `<message>`', '!explode', ' '];
        });
    }

    public function test_commands_are_paginated(): void
    {
        HelpCommand::setPerPage(1);

        $this->say('!help')
            ->assertMessageSent('Page 1 of 2')
            ->assertMessageSent('!echo');

        $this->click('→')
            ->assertMessageEdited('Page 2 of 2')
            ->assertMessageEdited('!explode');

        $this->click('←')
            ->assertMessageEdited('Page 1 of 2');
    }

    #[DataProvider('pages')]
    public function test_a_page_can_be_requested(string $content, int $page): void
    {
        HelpCommand::setPerPage(1);

        $this->say($content)->assertMessageSent("Page {$page} of 2");
    }

    /**
     * The requested pages.
     */
    public static function pages(): array
    {
        return [
            'existing page' => ['!help 2', 2],
            'too high' => ['!help 99', 2],
            'too low' => ['!help -1', 1],
            'not a number' => ['!help echo', 1],
        ];
    }
}
