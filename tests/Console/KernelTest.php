<?php

namespace Laracord\Tests\Console;

use Facades\Illuminate\Filesystem\Filesystem as RealTimeFilesystem;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Laracord\Tests\Fixtures\Providers\ExplodingServiceProvider;
use Laracord\Tests\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;

class KernelTest extends TestCase
{
    /**
     * Run a console command in a separate process.
     */
    protected function laracord(string ...$arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__.'/../Fixtures/laracord', ...$arguments],
            cwd: $this->basePath,
            env: ['DISCORD_TOKEN' => ''],
            timeout: 10,
        );

        $process->run();

        return $process;
    }

    public function test_a_failing_provider_is_displayed(): void
    {
        $this->writeProviders([ExplodingServiceProvider::class]);

        $output = new BufferedOutput;

        $status = $this->makeApplication()
            ->make(Kernel::class)
            ->handle(new ArrayInput(['command' => 'list']), $output);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('Provider exploded', $output->fetch());
    }

    public function test_exceptions_are_displayed(): void
    {
        $process = $this->laracord('error');

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('Something went wrong', $process->getOutput());
    }

    public function test_generated_files_are_kept_together(): void
    {
        $this->laracord('log');

        $this->assertFileExists("{$this->basePath}/.laracord/cache/bootstrap/packages.php");
        $this->assertDirectoryDoesNotExist("{$this->basePath}/bootstrap/cache");
        $this->assertSame([], File::allFiles("{$this->basePath}/storage"));
    }

    public function test_generated_facades_are_kept_together(): void
    {
        $this->assertTrue(RealTimeFilesystem::exists($this->basePath));

        $this->assertCount(1, File::glob("{$this->basePath}/.laracord/cache/bootstrap/facade-*.php"));
        $this->assertDirectoryDoesNotExist("{$this->basePath}/storage/framework");
    }

    public function test_the_default_environment_is_not_shared_with_other_processes(): void
    {
        $this->assertSame('file', env('CACHE_STORE'));

        $process = new Process([PHP_BINARY, '-r', 'echo getenv("CACHE_STORE");']);

        $this->assertSame('', $process->mustRun()->getOutput());
    }

    public function test_application_commands_are_discovered(): void
    {
        File::ensureDirectoryExists("{$this->basePath}/app/Console/Commands");

        File::put("{$this->basePath}/app/Console/Commands/HelloCommand.php", <<<'PHP'
        <?php

        namespace App\Console\Commands;

        class HelloCommand extends \Laracord\Console\Commands\Command
        {
            protected $signature = 'hello';

            public function handle()
            {
                $this->line('Hello from the application');
            }
        }
        PHP);

        $this->assertStringContainsString('Hello from the application', $this->laracord('hello')->getOutput());
    }

    public function test_commands_rarely_used_by_bots_are_hidden(): void
    {
        $output = $this->laracord('list')->getOutput();

        $this->assertStringContainsString('bot:boot', $output);
        $this->assertStringContainsString('make:migration', $output);
        $this->assertStringNotContainsString('channel:list', $output);

        $this->assertStringContainsString('channel:list', $this->laracord('list', '--all')->getOutput());
        $this->assertStringContainsString('channel:list', $this->laracord('list', 'channel')->getOutput());
    }

    public function test_booting_without_a_token_exits(): void
    {
        $process = $this->laracord('bot:boot', '--no-migrate');

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('You must provide a Discord bot token.', $process->getOutput());
    }

    public function test_commands_run_without_keyboard_input(): void
    {
        $process = Process::fromShellCommandline(
            '"${:PHP}" "${:FILE}" error < /dev/null',
            cwd: $this->basePath,
            timeout: 10,
        );

        $process->run(env: ['PHP' => PHP_BINARY, 'FILE' => __DIR__.'/../Fixtures/laracord']);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    public function test_commands_exit_after_logging(): void
    {
        $process = $this->laracord('log');

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('Hello', file_get_contents("{$this->basePath}/.laracord/logs/laracord.log"));
    }
}
