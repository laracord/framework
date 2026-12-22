<?php

namespace Laracord\Tests\Console;

use Illuminate\Foundation\Application;
use Laracord\Console\Console;
use Laracord\Laracord;
use Laracord\Tests\Fixtures\Commands\ExplodingCommand;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ConsoleTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot(fn (Laracord $bot) => $bot->registerCommand(ExplodingCommand::class));

        $this->output->fetch();
    }

    #[DataProvider('prompts')]
    public function test_prompts_are_handled(string $prompt, string $output): void
    {
        $this->app->make(Console::class)->handle($prompt);

        $this->assertLogged($output);
    }

    /**
     * The console prompts.
     */
    public static function prompts(): array
    {
        return [
            'help' => ['help', 'Show the available commands.'],
            'alias' => ['?', 'Show the available commands.'],
            'status' => ['status', 'Laracord (1)'],
            'version' => ['version', 'Laravel: '.Application::VERSION],
            'invite' => ['invite', 'https://discord.com/oauth2/authorize?client_id=1'],
            'unknown prompt' => ['nope', 'Command not found: nope'],
            'unknown option' => ['help --nope', 'The "--nope" option does not exist.'],
            'unclosed quote' => ['help "nope', 'No arguments expected'],
        ];
    }

    public function test_commands_without_a_description_are_shown(): void
    {
        $this->bot()->showCommands();

        $this->assertLogged('!explode');
    }

    public function test_the_commands_can_be_hidden(): void
    {
        $this->bot()->hideCommands()->showCommands();

        $this->assertSame('', $this->output->fetch());
    }

    public function test_the_invite_can_be_hidden(): void
    {
        $guilds = $this->bot()->discord()->guilds;

        $guilds->pull($guilds->first()->id);

        $this->bot()->showInvite();

        $this->assertLogged('Laracord is currently not in any guilds.');

        $this->bot()->hideInvite()->showInvite();

        $this->assertSame('', $this->output->fetch());
    }
}
