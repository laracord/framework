<?php

namespace Laracord\Tests;

use Closure;
use Laracord\Laracord;
use Laracord\Testing\TestCase as BaseTestCase;
use Laracord\Tests\Concerns\CreatesApplication;
use Laracord\Tests\Concerns\CreatesMessages;
use Laracord\Tests\Fixtures\Providers\TestServiceProvider;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, CreatesMessages;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->captureOutput();
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        TestServiceProvider::$configure = null;

        parent::tearDown();

        $this->deleteApplication();
    }

    /**
     * Boot the bot.
     */
    protected function boot(?Closure $configure = null): Laracord
    {
        TestServiceProvider::$configure ??= $configure;

        return parent::boot();
    }

    /**
     * Assert that the given message was logged.
     */
    protected function assertLogged(string $message): void
    {
        $this->assertStringContainsString($message, $this->output->fetch());
    }
}
