<?php

namespace Laracord\Tests\Console;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\ConsoleMakeCommand;
use Illuminate\Foundation\Console\EventMakeCommand;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Laracord\Tests\Fixtures\Providers\TestServiceProvider;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ExistingApplicationTest extends TestCase
{
    /**
     * Make a new application instance.
     */
    protected function makeApplication(): Application
    {
        File::clearResolvedInstances();

        foreach (['bootstrap/cache', 'storage/framework/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
            mkdir("{$this->basePath}/{$directory}", recursive: true);
        }

        return Application::configure(basePath: $this->basePath)
            ->withExceptions()
            ->create();
    }

    public function test_the_commands_of_the_application_are_not_replaced(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        $this->assertInstanceOf(ConsoleMakeCommand::class, $commands['make:command']);
        $this->assertInstanceOf(EventMakeCommand::class, $commands['make:event']);
    }

    #[DataProvider('classes')]
    public function test_classes_are_generated(string $command, string $path, array $options = []): void
    {
        $this->artisan($command, ['name' => 'Hello', ...$options])->assertSuccessful();

        $path = app_path($path);

        $this->assertFileExists($path);
        $this->assertStringContainsString('namespace App\Discord\\', File::get($path));
    }

    /**
     * The generator commands.
     */
    public static function classes(): array
    {
        return [
            'command' => ['make:discord-command', 'Discord/Commands/Hello.php'],
            'event' => ['make:discord-event', 'Discord/Events/Hello.php', ['--event' => 'MESSAGE_CREATE']],
            'slash command' => ['make:slash-command', 'Discord/SlashCommands/Hello.php'],
            'context menu' => ['make:menu', 'Discord/Menus/Hello.php'],
            'command middleware' => ['make:command-middleware', 'Discord/Commands/Middleware/Hello.php'],
            'task' => ['make:task', 'Discord/Tasks/Hello.php'],
        ];
    }

    public function test_the_stubs_of_the_application_are_not_used(): void
    {
        File::ensureDirectoryExists(base_path('stubs'));
        File::put(base_path('stubs/event.stub'), 'Laravel');
        File::put(base_path('stubs/discord-command.stub'), 'Discord');

        $this->artisan('make:discord-event', ['name' => 'Hello', '--event' => 'MESSAGE_CREATE']);
        $this->artisan('make:discord-command', ['name' => 'Hello']);

        $this->assertNotSame('Laravel', File::get(app_path('Discord/Events/Hello.php')));
        $this->assertSame('Discord', File::get(app_path('Discord/Commands/Hello.php')));
    }

    public function test_classes_are_discovered(): void
    {
        foreach (['App\Commands\Existing', 'App\Discord\Commands\Hello'] as $class) {
            $this->writeCommand($class);
        }

        $commands = $this->boot()->getCommands();

        $this->assertArrayHasKey('App\Commands\Existing', $commands);
        $this->assertArrayHasKey('App\Discord\Commands\Hello', $commands);
    }

    /**
     * Write a command to the application.
     */
    protected function writeCommand(string $class): void
    {
        $path = base_path(lcfirst(str_replace('\\', '/', $class)).'.php');
        $name = class_basename($class);
        $namespace = str($class)->beforeLast('\\');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, <<<PHP
        <?php

        namespace {$namespace};

        class {$name} extends \Laracord\Commands\Command
        {
            protected \$name = '{$name}';

            public function handle(): void
            {
                //
            }
        }
        PHP);

        require_once $path;
    }

    public function test_the_api_rate_limiter_is_not_replaced(): void
    {
        RateLimiter::for('api', fn () => Limit::perMinute(5));

        (new TestServiceProvider($this->app))->boot();

        $this->assertSame(5, RateLimiter::limiter('api')()->maxAttempts);
    }
}
