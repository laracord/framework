<?php

namespace Laracord\Logging;

use Illuminate\Support\Facades\File;
use Laracord\Laracord;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use React\EventLoop\TimerInterface;
use React\Filesystem\AdapterInterface;
use React\Filesystem\Factory;
use React\Filesystem\Node\FileInterface;
use RuntimeException;
use Throwable;

use function React\Promise\resolve;

class LoggingHandler extends AbstractProcessingHandler
{
    /**
     * The filesystem adapter.
     */
    protected ?AdapterInterface $filesystem = null;

    /**
     * The buffer of messages to write.
     */
    protected array $buffer = [];

    /**
     * The messages being written.
     */
    protected string $pending = '';

    /**
     * The timer for flushing the buffer.
     */
    protected ?TimerInterface $flushTimer = null;

    /**
     * Determine if a write failure was reported.
     */
    protected bool $failed = false;

    /**
     * Create a new logger handler instance.
     */
    public function __construct(
        protected string $path,
        protected int $maxSize = 10,
        protected int $maxFiles = 5,
        protected float $flushInterval = 30,
        mixed $level = Level::Debug,
        bool $bubble = true,
    ) {
        parent::__construct($level, $bubble);

        $this->maxSize *= 1024 * 1024;
    }

    /**
     * {@inheritdoc}
     */
    protected function write(LogRecord $record): void
    {
        $this->buffer[] = $record->formatted;

        if (! $this->shouldBuffer($record)) {
            $this->append($this->pullBuffer());

            return;
        }

        $this->scheduleFlush();
    }

    /**
     * Determine if the record should be buffered.
     */
    protected function shouldBuffer(LogRecord $record): bool
    {
        return $record->level->isLowerThan(Level::Error)
            && $this->bot()?->isBooted();
    }

    /**
     * Retrieve the bot instance.
     */
    protected function bot(): ?Laracord
    {
        return app()->resolved(Laracord::class)
            ? app(Laracord::class)
            : null;
    }

    /**
     * Retrieve the filesystem adapter.
     */
    protected function filesystem(): AdapterInterface
    {
        return $this->filesystem ??= Factory::create();
    }

    /**
     * Pull the messages from the buffer.
     */
    protected function pullBuffer(): string
    {
        if ($this->flushTimer) {
            $this->bot()?->getLoop()->cancelTimer($this->flushTimer);

            $this->flushTimer = null;
        }

        $buffer = implode('', $this->buffer);

        $this->buffer = [];

        return $buffer;
    }

    /**
     * Schedule the buffer to be flushed.
     */
    protected function scheduleFlush(): void
    {
        if ($this->pending !== '' || blank($this->buffer)) {
            return;
        }

        $this->flushTimer ??= $this->bot()->getLoop()->addTimer($this->flushInterval, function () {
            $this->flushTimer = null;

            $this->flush();
        });
    }

    /**
     * Flush the buffer without blocking the event loop.
     */
    protected function flush(): void
    {
        $contents = $this->pullBuffer();

        if (! File::isWritable($this->path)) {
            $this->append($contents);

            return;
        }

        $this->pending = $contents;

        resolve($this->filesystem()->file($this->path))
            ->then(fn (FileInterface $file) => $file->putContents($contents, FILE_APPEND))
            ->then(function (int $bytes) use ($contents) {
                if ($bytes !== strlen($contents)) {
                    throw new RuntimeException('The buffer could not be written.');
                }

                $this->pending = '';
            })
            ->then(function () {
                $this->rotate();

                $this->failed = false;
            }, fn () => $this->close())
            ->catch(fn (Throwable $e) => $this->handleFailure($e))
            ->finally(fn () => $this->scheduleFlush());
    }

    /**
     * Append the contents to the log file.
     */
    protected function append(string $contents): void
    {
        if ($contents === '') {
            return;
        }

        try {
            File::ensureDirectoryExists(dirname($this->path));
            File::append($this->path, $contents);

            $this->rotate();

            $this->failed = false;
        } catch (Throwable $e) {
            $this->handleFailure($e);
        }
    }

    /**
     * Rotate the log file.
     */
    protected function rotate(): void
    {
        if (! $this->shouldRotate()) {
            return;
        }

        flock($file = fopen($this->path, 'r'), LOCK_EX);

        if (! $this->shouldRotate()) {
            return;
        }

        if ($this->maxFiles < 1) {
            File::delete($this->path);

            return;
        }

        for ($i = $this->maxFiles - 1; $i >= 1; $i--) {
            if (File::exists("{$this->path}.{$i}")) {
                File::move("{$this->path}.{$i}", "{$this->path}.".($i + 1));
            }
        }

        File::move($this->path, "{$this->path}.1");
    }

    /**
     * Determine if the log file should be rotated.
     */
    protected function shouldRotate(): bool
    {
        clearstatcache(true, $this->path);

        return File::exists($this->path) && File::size($this->path) >= $this->maxSize;
    }

    /**
     * Handle a write failure.
     */
    protected function handleFailure(Throwable $e): void
    {
        if ($this->failed) {
            return;
        }

        $this->failed = true;

        fwrite(STDERR, "Unable to write to the log file [{$this->path}]: {$e->getMessage()}".PHP_EOL);
    }

    /**
     * Close the handler.
     */
    public function close(): void
    {
        $contents = $this->pending.$this->pullBuffer();

        $this->pending = '';

        $this->append($contents);
    }
}
