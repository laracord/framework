<?php

namespace Laracord\Tests\Console;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laracord\Commands\Command;
use Laracord\Commands\ContextMenu;
use Laracord\Commands\Middleware\Middleware;
use Laracord\Commands\SlashCommand;
use Laracord\Commands\Subcommand;
use Laracord\Console\Commands\Command as ConsoleCommand;
use Laracord\Console\Prompts\Prompt;
use Laracord\Events\Event;
use Laracord\Tasks\Task;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class GeneratorsTest extends TestCase
{
    /**
     * Generate a class.
     */
    protected function generate(string $command, string $class, array $options = []): string
    {
        $this->app->make(Kernel::class)->call($command, [
            'name' => class_basename($class),
            ...$options,
        ]);

        return Str::of($class)
            ->replace('\\', '/')
            ->replaceStart('App', "{$this->basePath}/app")
            ->finish('.php')
            ->toString();
    }

    #[DataProvider('classes')]
    public function test_classes_are_generated(string $command, string $class, string $parent): void
    {
        $path = $this->generate($command, $class);

        $this->assertFileExists($path);

        require $path;

        $this->assertTrue(is_subclass_of($class, $parent));
    }

    /**
     * The generator commands.
     */
    public static function classes(): array
    {
        return [
            'command' => ['make:command', 'App\Commands\Hello', Command::class],
            'slash command' => ['make:slash-command', 'App\SlashCommands\Hello', SlashCommand::class],
            'context menu' => ['make:menu', 'App\Menus\Hello', ContextMenu::class],
            'command middleware' => ['make:command-middleware', 'App\Commands\Middleware\Hello', Middleware::class],
            'task' => ['make:task', 'App\Tasks\Hello', Task::class],
            'prompt' => ['make:prompt', 'App\Console\Prompts\Hello', Prompt::class],
            'console command' => ['make:console-command', 'App\Console\Commands\Hello', ConsoleCommand::class],
        ];
    }

    public function test_subcommands_are_generated(): void
    {
        $path = $this->generate('make:slash-command', 'App\SlashCommands\OpenTicket', [
            '--subcommand' => true,
            '--command' => 'open',
        ]);

        require $path;

        $this->assertTrue(is_subclass_of('App\SlashCommands\OpenTicket', Subcommand::class));
        $this->assertStringContainsString("\$name = 'open';", file_get_contents($path));
    }

    #[DataProvider('events')]
    public function test_events_are_generated(string $class, string $event, string $signature): void
    {
        $path = $this->generate('make:event', $class, ['--event' => $event]);

        require $path;

        $this->assertTrue(is_subclass_of($class, Event::class));
        $this->assertStringContainsString("public function handle({$signature}): void", file_get_contents($path));
    }

    /**
     * The event handlers.
     */
    public static function events(): array
    {
        return [
            'event' => ['App\Events\Greeter', 'MESSAGE_CREATE', 'Message $message, Discord $discord'],
            'conflicting name' => ['App\Events\RateLimited', 'RATE_LIMITED', 'RateLimitedPart $rateLimited, Discord $discord'],
        ];
    }

    public function test_an_unknown_event_is_not_generated(): void
    {
        $this->assertFileDoesNotExist(
            $this->generate('make:event', 'App\Events\Unknown', ['--event' => 'UNKNOWN'])
        );
    }

    public function test_models_can_be_generated_with_their_dependencies(): void
    {
        File::ensureDirectoryExists(app_path('Models'));

        $path = $this->generate('make:model', 'App\Models\Post', [
            '--factory' => true,
            '--migration' => true,
            '--seed' => true,
        ]);

        $this->assertFileExists($path);
        $this->assertFileExists("{$this->basePath}/database/factories/PostFactory.php");
        $this->assertFileExists("{$this->basePath}/database/seeders/PostSeeder.php");
        $this->assertCount(1, glob("{$this->basePath}/database/migrations/*_create_posts_table.php"));
    }

    #[DataProvider('stubs')]
    public function test_tests_are_generated(string $class, array $options, string $contents): void
    {
        $this->generate('make:test', $class, $options);

        $this->assertStringContainsString($contents, File::get("{$this->basePath}/tests/{$class}.php"));
    }

    /**
     * The test stubs.
     */
    public static function stubs(): array
    {
        return [
            'feature' => ['Feature/HelloTest', [], "\$this->say('!ping')"],
            'pest' => ['Feature/HelloTest', ['--pest' => true], "\$this->say('!ping')"],
            'unit' => ['Unit/HelloTest', ['--unit' => true], 'use PHPUnit\Framework\TestCase;'],
        ];
    }

    public function test_the_test_stub_can_be_customized(): void
    {
        File::ensureDirectoryExists("{$this->basePath}/stubs");
        File::put("{$this->basePath}/stubs/test.stub", 'Custom');

        $this->generate('make:test', 'HelloTest');

        $this->assertSame('Custom', File::get("{$this->basePath}/tests/Feature/HelloTest.php"));
    }

    public function test_the_signature_can_be_customized(): void
    {
        $command = $this->generate('make:console-command', 'App\Console\Commands\Sync', ['--command' => 'sync:users']);
        $prompt = $this->generate('make:prompt', 'App\Console\Prompts\CachePrompt');

        $this->assertStringContainsString("\$signature = 'sync:users'", file_get_contents($command));
        $this->assertStringContainsString("\$name = 'cache'", file_get_contents($prompt));
    }
}
