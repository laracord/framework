<?php

namespace Laracord\Sharding;

use Closure;
use React\EventLoop\LoopInterface;
use React\Stream\ReadableResourceStream;
use React\Stream\ReadableStreamInterface;
use React\Stream\WritableResourceStream;
use React\Stream\WritableStreamInterface;

use function React\Async\async;

class Channel
{
    /**
     * The message being received.
     */
    protected string $buffer = '';

    /**
     * Create a new channel instance.
     */
    public function __construct(
        protected ReadableStreamInterface $input,
        protected WritableStreamInterface $output,
    ) {
        //
    }

    /**
     * Connect to the shard manager.
     */
    public static function connect(LoopInterface $loop): self
    {
        return new static(
            new ReadableResourceStream(static::open(3, 'r'), $loop),
            new WritableResourceStream(static::open(4, 'w'), $loop),
        );
    }

    /**
     * Open a pipe inherited from the shard manager.
     *
     * @return resource
     */
    protected static function open(int $descriptor, string $mode): mixed
    {
        return @fopen("php://fd/{$descriptor}", $mode) ?: fopen("/dev/fd/{$descriptor}", $mode);
    }

    /**
     * Send a message.
     */
    public function send(string $type, array $data = []): void
    {
        $this->output->write(base64_encode(serialize([$type, $data])).PHP_EOL);
    }

    /**
     * Listen for messages.
     */
    public function onMessage(Closure $callback): self
    {
        $this->input->on('data', function (string $data) use ($callback) {
            $messages = explode(PHP_EOL, $this->buffer.$data);

            $this->buffer = array_pop($messages);

            foreach ($messages as $message) {
                $message = unserialize(base64_decode($message), ['allowed_classes' => false]);

                async(fn () => rescue(fn () => $callback(...$message)))();
            }
        });

        return $this;
    }

    /**
     * Listen for the channel to close.
     */
    public function onClose(Closure $callback): self
    {
        $this->input->on('close', $callback);

        return $this;
    }

    /**
     * Close the channel.
     */
    public function close(): void
    {
        $this->input->close();
        $this->output->close();
    }
}
