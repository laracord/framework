<?php

namespace Laracord\Tests\Logging;

use Laracord\Logging\Logger;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

class LoggerTest extends TestCase
{
    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->captureOutput();
    }

    public function test_messages_are_written_to_the_console(): void
    {
        Logger::make()->warning('something went wrong');

        $output = $this->output->fetch();

        $this->assertStringContainsString('WARNING', $output);
        $this->assertStringContainsString('Something went wrong', $output);
    }

    #[TestWith(['debug'])]
    #[TestWith(['info'])]
    #[TestWith(['notice'])]
    #[TestWith(['warning'])]
    #[TestWith(['error'])]
    #[TestWith(['critical'])]
    #[TestWith(['alert'])]
    #[TestWith(['emergency'])]
    public function test_messages_contain_their_level(string $level): void
    {
        Logger::make()->{$level}('Hello');

        $this->assertStringContainsString(strtoupper($level), $this->output->fetch());
    }

    public function test_exceptions_are_written_to_the_console(): void
    {
        Logger::make()->error('Error', ['exception' => new RuntimeException('Something went wrong')]);

        $output = $this->output->fetch();

        $this->assertStringContainsString('RuntimeException', $output);
        $this->assertStringContainsString('Something went wrong', $output);
    }

    public function test_noisy_messages_are_ignored(): void
    {
        Logger::make()->info('Sending heartbeat');

        $this->assertSame('', $this->output->fetch());
    }

    public function test_debug_messages_are_ignored_in_production(): void
    {
        Logger::make()->debug('Before');

        $this->app->detectEnvironment(fn () => 'production');

        Logger::make()->debug('After');

        $output = $this->output->fetch();

        $this->assertStringContainsString('Before', $output);
        $this->assertStringNotContainsString('After', $output);
    }

    public function test_messages_contain_their_shard(): void
    {
        Logger::make()->info('Hello', ['shard' => 0]);

        $this->assertMatchesRegularExpression('/\[Shard 0\]\s+INFO\s+Hello/', $this->output->fetch());
    }
}
