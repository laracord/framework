<?php

namespace Laracord\Tests\Console;

use Illuminate\Filesystem\Filesystem;
use Laracord\Tests\Concerns\InteractsWithShards;
use Phar;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

class BuildTest extends TestCase
{
    use InteractsWithShards;

    /**
     * The application path.
     */
    protected static string $basePath;

    /**
     * The path to the directory of the build.
     */
    protected static string $buildPath;

    /**
     * Build the application.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        static::$basePath = realpath(sys_get_temp_dir()).'/laracord-build-'.bin2hex(random_bytes(6));
        static::$buildPath = static::$basePath.'-output';

        $files = new Filesystem;

        $files->copyDirectory(__DIR__.'/../Fixtures/application', static::$basePath);

        $framework = dirname(__DIR__, 2);

        $files->ensureDirectoryExists(static::$basePath.'/vendor');
        $files->put(static::$basePath.'/vendor/framework.php', "<?php return '{$framework}';");
        $files->put(static::$basePath.'/vendor/autoload.php', "<?php return require '{$framework}/vendor/autoload.php';");

        foreach (['.env', 'database/database.sqlite', 'database/data/guilds.sqlite', 'public/hot', 'storage/secret.txt', 'tests/ExampleTest.php', 'vendor/bin/phpunit', 'vendor/phpunit/phpunit/src/TestCase.php', 'vendor/laravel/framework/vendor/autoload.php', 'vendor/laravel/framework/tests/ExampleTest.php'] as $file) {
            $files->ensureDirectoryExists(dirname(static::$basePath."/{$file}"));
            $files->put(static::$basePath."/{$file}", 'secret');
        }

        $files->put(static::$basePath.'/.env', 'APP_NAME=Secret');
        $files->link(static::$basePath.'/storage', static::$basePath.'/public/storage');

        static::process(static::$basePath, 'bot:build', '--build-version=1.2.0')->mustRun();

        $files->ensureDirectoryExists(static::$buildPath);
        $files->copy(static::$basePath.'/builds/laracord', static::$buildPath.'/laracord');
    }

    /**
     * Delete the application.
     */
    public static function tearDownAfterClass(): void
    {
        $files = new Filesystem;

        $files->deleteDirectory(static::$basePath);
        $files->deleteDirectory(static::$buildPath);

        parent::tearDownAfterClass();
    }

    /**
     * Create a process for the given command.
     */
    protected static function process(string $path, string ...$arguments): Process
    {
        return new Process([PHP_BINARY, 'laracord', ...$arguments], cwd: $path, timeout: 120);
    }

    /**
     * Run a command using the build.
     */
    protected function laracord(string ...$arguments): string
    {
        return static::process(static::$buildPath, ...$arguments)->mustRun()->getOutput();
    }

    public function test_the_version_is_displayed(): void
    {
        $this->assertStringContainsString('Laracord 1.2.0', $this->laracord('--version'));
    }

    public function test_development_commands_are_hidden(): void
    {
        $output = $this->laracord('list');

        $this->assertStringContainsString('bot:boot', $output);
        $this->assertStringNotContainsString('bot:build', $output);
        $this->assertStringNotContainsString('make:', $output);
        $this->assertStringNotContainsString('Run the application tests', $output);
    }

    public function test_the_application_runs_inside_of_the_build(): void
    {
        $this->assertSame([
            'config' => 'example',
            'nested' => 'nested',
            'prefix' => '!',
            'view' => 'Hello world',
            'file' => 'Hello from the public directory',
            'command' => 'example',
        ], json_decode($this->laracord('inspect'), true));
    }

    public function test_exceptions_are_displayed(): void
    {
        $this->assertStringContainsString('Something went wrong', $this->laracord('error'));
    }

    public function test_migrations_are_stored_beside_the_build(): void
    {
        $this->assertStringContainsString('create_examples_table', $this->laracord('migrate', '--force'));
        $this->assertFileExists(static::$buildPath.'/database.sqlite');
    }

    public function test_scheduled_commands_are_started(): void
    {
        $this->laracord('schedule:run');

        $this->assertFileExists(static::$buildPath.'/storage/scheduled.txt');
    }

    public function test_the_environment_is_loaded_beside_the_build(): void
    {
        file_put_contents(static::$buildPath.'/.env', 'APP_NAME=Example');

        $this->assertStringContainsString('Example 1.2.0', $this->laracord('--version'));

        unlink(static::$buildPath.'/.env');
    }

    public function test_the_cache_of_the_previous_build_is_deleted(): void
    {
        $this->laracord('inspect');

        $cache = static::$buildPath.'/.laracord/cache';

        file_put_contents("{$cache}/bootstrap/version", 'previous');
        file_put_contents("{$cache}/views/previous.php", '');

        $this->laracord('inspect');

        $this->assertFileDoesNotExist("{$cache}/views/previous.php");
        $this->assertFileExists("{$cache}/bootstrap/packages.php");
    }

    public function test_generated_files_are_kept_together(): void
    {
        $this->laracord('inspect');

        $this->assertDirectoryExists(static::$buildPath.'/.laracord/cache/views');
        $this->assertDirectoryDoesNotExist(static::$buildPath.'/bootstrap');
        $this->assertDirectoryDoesNotExist(static::$buildPath.'/storage/framework');
    }

    public function test_the_previous_build_is_kept_when_a_build_fails(): void
    {
        $build = hash_file('xxh128', static::$basePath.'/builds/laracord');

        file_put_contents(static::$basePath.'/composer.phar', '<?php exit(1);');

        $process = static::process(static::$basePath, 'bot:build');

        $this->assertSame(1, $process->run());
        $this->assertSame($build, hash_file('xxh128', static::$basePath.'/builds/laracord'));
        $this->assertDirectoryDoesNotExist(static::$basePath.'/.laracord/build');
    }

    public function test_only_the_application_is_included(): void
    {
        copy(static::$buildPath.'/laracord', $path = static::$buildPath.'/laracord.phar');

        $files = array_map(
            fn (string $file) => substr($file, strlen("phar://{$path}/")),
            array_keys(iterator_to_array(new RecursiveIteratorIterator(new Phar($path))))
        );

        $files = array_filter($files, fn (string $file) => ! str_starts_with($file, 'framework/'));

        sort($files);

        $this->assertSame([
            'app/Console/Commands/ErrorCommand.php',
            'app/Console/Commands/InspectCommand.php',
            'app/Console/Commands/ScheduledCommand.php',
            'app/Providers/BotServiceProvider.php',
            'bootstrap/app.php',
            'bootstrap/providers.php',
            'composer.json',
            'config/example.php',
            'config/nested/example.php',
            'database/migrations/2026_01_01_000000_create_examples_table.php',
            'laracord',
            'public/hello.txt',
            'resources/views/hello.blade.php',
            'vendor/arguments.txt',
            'vendor/autoload.php',
        ], $files);

        $this->assertStringContainsString('--no-dev', file_get_contents("phar://{$path}/vendor/arguments.txt"));
    }

    public function test_the_build_is_signed(): void
    {
        copy(static::$buildPath.'/laracord', $path = static::$buildPath.'/signed.phar');

        $this->assertSame('SHA-256', (new Phar($path))->getSignature()['hash_type']);

        file_put_contents($path, substr_replace(file_get_contents($path), 'modified', -100, 8));

        $this->assertNotSame(0, (new Process([PHP_BINARY, $path, '--version'], static::$buildPath))->run());
    }

    public function test_comments_are_stripped(): void
    {
        copy(static::$buildPath.'/laracord', $path = static::$buildPath.'/comments.phar');

        $source = file(static::$basePath.'/app/Console/Commands/InspectCommand.php');
        $built = file("phar://{$path}/app/Console/Commands/InspectCommand.php");

        $this->assertStringContainsString('/**', implode($source));
        $this->assertStringNotContainsString('/**', implode($built));
        $this->assertSame(count($source), count($built));
    }

    #[RequiresPhpExtension('pcntl')]
    public function test_the_build_can_be_sharded(): void
    {
        $this->startShards(static::$buildPath, 2);

        $this->assertSame(11, $this->get('members'));

        $this->process->signal(SIGTERM);

        $this->assertSame(0, $this->process->wait());
    }
}
