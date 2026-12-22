<?php

namespace Laracord\Tests\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application as BaseApplication;
use Laracord\Application;
use Laracord\Console\Console;
use Laracord\Tests\Fakes\BufferedConsoleOutput;
use Laracord\Tests\Fixtures\Providers\TestServiceProvider;
use React\Stream\ThroughStream;
use Symfony\Component\Console\Input\StringInput;

trait CreatesApplication
{
    /**
     * The application path.
     */
    protected string $basePath;

    /**
     * The console output.
     */
    protected BufferedConsoleOutput $output;

    /**
     * {@inheritdoc}
     */
    public function createApplication(): BaseApplication
    {
        $this->createSkeleton();

        $app = $this->makeApplication();

        $app->make(Kernel::class)->bootstrap();

        config([
            'app.name' => 'Laracord',
            'discord.http' => null,
            'logging.default' => 'null',
        ]);

        return $app;
    }

    /**
     * Make a new application instance.
     */
    protected function makeApplication(): BaseApplication
    {
        return Application::configure(basePath: $this->basePath)->create();
    }

    /**
     * Capture the console output.
     */
    protected function captureOutput(): void
    {
        $this->output = new BufferedConsoleOutput;

        $this->app->singleton(Console::class, fn () => new Console(
            stdio: new ThroughStream,
            laravel: $this->app,
            output: $this->output,
            input: new StringInput(''),
        ));
    }

    /**
     * Create the application skeleton.
     */
    protected function createSkeleton(): void
    {
        $this->basePath = sys_get_temp_dir().'/laracord-tests-'.bin2hex(random_bytes(6));

        $files = new Filesystem;

        $files->ensureDirectoryExists("{$this->basePath}/app");
        $files->ensureDirectoryExists("{$this->basePath}/bootstrap");
        $files->ensureDirectoryExists("{$this->basePath}/config");

        $files->put("{$this->basePath}/composer.json", json_encode([
            'autoload' => ['psr-4' => ['App\\' => 'app/']],
        ]));

        $this->writeProviders([TestServiceProvider::class]);
    }

    /**
     * Write the application service providers.
     */
    protected function writeProviders(array $providers): void
    {
        $providers = var_export($providers, true);

        file_put_contents("{$this->basePath}/bootstrap/providers.php", "<?php return {$providers};");
    }

    /**
     * Delete the application.
     */
    protected function deleteApplication(): void
    {
        (new Filesystem)->deleteDirectory($this->basePath);
    }
}
