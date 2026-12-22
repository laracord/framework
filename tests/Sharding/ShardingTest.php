<?php

namespace Laracord\Tests\Sharding;

use Illuminate\Filesystem\Filesystem;
use Laracord\Tests\Concerns\InteractsWithShards;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
class ShardingTest extends TestCase
{
    use InteractsWithShards;

    /**
     * The application path.
     */
    protected static string $basePath;

    /**
     * Create the application.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        static::$basePath = realpath(sys_get_temp_dir()).'/laracord-shards-'.bin2hex(random_bytes(6));

        $files = new Filesystem;

        $files->copyDirectory(__DIR__.'/../Fixtures/application', static::$basePath);
        $files->ensureDirectoryExists(static::$basePath.'/vendor');
        $files->put(static::$basePath.'/vendor/autoload.php', "<?php return require '".dirname(__DIR__, 2)."/vendor/autoload.php';");
    }

    /**
     * Delete the application.
     */
    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory(static::$basePath);

        parent::tearDownAfterClass();
    }

    /**
     * Start the shards.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->startShards(static::$basePath, 3);
    }

    /**
     * Stop the shards.
     */
    protected function tearDown(): void
    {
        $this->process->stop();

        parent::tearDown();
    }

    public function test_the_shards_can_reach_each_other(): void
    {
        $this->assertSame(111, $this->get('members'));
        $this->assertSame('Guild 2', $this->get('guilds/'.(2 << 22)));
        $this->assertSame('Shard 1: Exploded', $this->get('failure'));

        $this->get('announce?message=Hello');

        $this->assertSame([['Hello'], ['Hello'], ['Hello']], $this->get('announcements'));
    }

    public function test_a_crashed_shard_is_restarted(): void
    {
        $processes = $this->get('processes');

        posix_kill($processes[1], SIGKILL);

        $this->waitForOutput('Shard 1 stopped unexpectedly. Restarting in 5 seconds.');
        $this->waitForOutput('All of the shards are ready.');

        $restarted = $this->get('processes');

        $this->assertSame([$processes[0], $processes[2]], [$restarted[0], $restarted[2]]);
        $this->assertNotSame($processes[1], $restarted[1]);
        $this->assertSame(111, $this->get('members'));
    }

    public function test_the_shards_stop_with_the_manager(): void
    {
        $processes = $this->get('processes');

        $this->process->signal(SIGTERM);

        $this->assertSame(0, $this->process->wait());
        $this->assertFalse($this->isRunning($processes));
    }

    public function test_the_shards_stop_when_the_manager_is_killed(): void
    {
        $processes = $this->get('processes');

        $this->process->signal(SIGKILL);

        $this->assertTrue($this->waitFor(fn () => ! $this->isRunning($processes)));
    }

    public function test_a_shard_can_shut_down_the_bot(): void
    {
        $processes = $this->get('processes');

        $this->get('shutdown');

        $this->assertSame(3, $this->process->wait());
        $this->assertFalse($this->isRunning($processes));
    }
}
