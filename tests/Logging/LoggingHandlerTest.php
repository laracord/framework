<?php

namespace Laracord\Tests\Logging;

use Closure;
use Illuminate\Support\Facades\File;
use Laracord\Logging\LoggingHandler;
use Laracord\Tests\TestCase;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use React\Filesystem\AdapterInterface;
use React\Filesystem\Node\FileInterface;
use React\Promise\Deferred;
use React\Promise\Promise;
use RuntimeException;

use function React\Async\delay;
use function React\Promise\reject;
use function React\Promise\resolve;

class LoggingHandlerTest extends TestCase
{
    /**
     * The log path.
     */
    protected string $path;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->path = "{$this->basePath}/logs/laracord.log";
    }

    /**
     * Create a logger using the handler.
     */
    protected function logger(int $maxSize = 10, int $maxFiles = 5, float $flushInterval = 30): Logger
    {
        return new Logger('laracord', [
            new LoggingHandler($this->path, $maxSize, $maxFiles, $flushInterval),
        ]);
    }

    /**
     * Create a logger that writes using the given callback.
     */
    protected function loggerUsing(Closure $write): Logger
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('putContents')->willReturnCallback($write);

        $filesystem = $this->createStub(AdapterInterface::class);
        $filesystem->method('file')->willReturn($file);

        File::ensureDirectoryExists(dirname($this->path));
        File::put($this->path, '');

        $handler = new class($this->path, flushInterval: 0) extends LoggingHandler
        {
            /**
             * Set the filesystem adapter.
             */
            public function using(AdapterInterface $filesystem): self
            {
                $this->filesystem = $filesystem;

                return $this;
            }
        };

        return new Logger('laracord', [$handler->using($filesystem)]);
    }

    /**
     * Wait for the message to be written to the given path.
     */
    protected function waitForMessage(string $message, string $path): void
    {
        for ($i = 0; $i < 100; $i++) {
            if (File::exists($path) && str_contains(File::get($path), $message)) {
                return;
            }

            delay(0.05);
        }
    }

    public function test_messages_are_written_immediately_before_booting(): void
    {
        $this->logger()->info('Hello');

        $this->assertStringContainsString('Hello', file_get_contents($this->path));
    }

    public function test_messages_are_buffered_once_booted(): void
    {
        $this->boot();

        $logger = $this->logger();

        $logger->info('Hello');

        $this->assertFileDoesNotExist($this->path);

        $logger->close();

        $this->assertStringContainsString('Hello', file_get_contents($this->path));
    }

    public function test_buffered_messages_are_written_on_an_interval(): void
    {
        $logger = $this->logger(flushInterval: 0);

        $logger->info('One');

        $this->boot();

        $logger->info('Two');
        $logger->info('Three');

        $this->waitForMessage('Three', $this->path);

        $this->assertMatchesRegularExpression('/One.*Two.*Three/s', file_get_contents($this->path));
    }

    #[DataProvider('failures')]
    public function test_messages_are_not_lost_when_a_write_fails(Closure $write): void
    {
        $this->boot();

        $logger = $this->loggerUsing($write);

        $logger->info('Hello');

        delay(0.1);

        $this->assertSame(1, substr_count(file_get_contents($this->path), 'Hello'));
    }

    public function test_messages_are_not_repeated_while_a_write_is_unfinished(): void
    {
        $this->boot();

        $logger = $this->loggerUsing(fn () => new Promise(fn () => null));

        $logger->info('One');

        delay(0.1);

        $logger->info('Two');

        delay(0.1);

        $logger->close();

        $contents = file_get_contents($this->path);

        $this->assertSame(1, substr_count($contents, 'One'));
        $this->assertSame(1, substr_count($contents, 'Two'));
    }

    public function test_messages_logged_during_a_write_are_written_after_it(): void
    {
        $this->boot();

        $write = new Deferred;
        $writes = [];

        $logger = $this->loggerUsing(function (string $contents) use ($write, &$writes) {
            $writes[] = $contents;

            return $write->promise();
        });

        $logger->info('One');

        delay(0.1);

        $logger->info('Two');

        $write->resolve(strlen($writes[0]));

        delay(0.1);

        $this->assertCount(2, $writes);
        $this->assertStringContainsString('Two', $writes[1]);
    }

    /**
     * The failed write results.
     */
    public static function failures(): array
    {
        return [
            'rejected' => [fn () => reject(new RuntimeException)],
            'incomplete' => [fn () => resolve(-1)],
        ];
    }

    public function test_errors_are_written_immediately(): void
    {
        $this->boot();

        $logger = $this->logger();

        $logger->info('Before');
        $logger->error('Error');

        $this->assertMatchesRegularExpression('/Before.*Error/s', file_get_contents($this->path));
    }

    public function test_buffered_messages_are_rotated(): void
    {
        $this->boot();

        $this->logger(maxSize: 0, flushInterval: 0)->info('Hello');

        $this->waitForMessage('Hello', "{$this->path}.1");

        $this->assertStringContainsString('Hello', file_get_contents("{$this->path}.1"));
    }

    public function test_files_are_rotated(): void
    {
        $logger = $this->logger(maxSize: 0, maxFiles: 2);

        $logger->info('One');
        $logger->info('Two');
        $logger->info('Three');

        $this->assertStringContainsString('Three', file_get_contents("{$this->path}.1"));
        $this->assertStringContainsString('Two', file_get_contents("{$this->path}.2"));
        $this->assertFileDoesNotExist("{$this->path}.3");
    }

    #[RequiresPhpExtension('pcntl')]
    #[RequiresPhpExtension('posix')]
    public function test_files_are_rotated_once_by_multiple_processes(): void
    {
        File::ensureDirectoryExists(dirname($this->path));
        File::put($this->path, 'One');

        flock($file = fopen($this->path, 'r'), LOCK_EX);

        if (! $process = pcntl_fork()) {
            $this->logger(maxSize: 0)->info('Two');

            posix_kill(getmypid(), SIGKILL);
        }

        $this->waitForMessage('Two', $this->path);

        File::move($this->path, "{$this->path}.1");

        flock($file, LOCK_UN);
        pcntl_waitpid($process, $status);

        $this->assertMatchesRegularExpression('/One.*Two/s', file_get_contents("{$this->path}.1"));
        $this->assertFileDoesNotExist("{$this->path}.2");
    }
}
