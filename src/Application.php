<?php

namespace Laracord;

use Illuminate\Contracts\Console\Kernel as KernelContract;
use Illuminate\Database\Migrations\Migrator as BaseMigrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application as BaseApplication;
use Illuminate\Foundation\Bootstrap\LoadConfiguration as BaseLoadConfiguration;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Illuminate\Support\Env;
use Laracord\Console\Kernel;
use Laracord\Foundation\AliasLoader;
use Laracord\Foundation\LoadConfiguration;
use Laracord\Foundation\Migrator;

class Application extends BaseApplication
{
    /**
     * The default environment variables.
     */
    protected array $defaults = [
        'APP_NAME' => 'Laracord',
        'CACHE_STORE' => 'file',
        'LOG_STACK' => 'laracord',
        'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'cookie',
    ];

    /**
     * {@inheritdoc}
     */
    public function __construct($basePath = null)
    {
        parent::__construct($basePath);

        $this->bind(BaseLoadConfiguration::class, LoadConfiguration::class);

        AliasLoader::getInstance();

        if ($this->isBuilt()) {
            $this->configureBuild();
        }

        $this->afterLoadingEnvironment(function () {
            $this->useStoragePath(Env::get('STORAGE_PATH', laracord_path('storage', basePath: false)));

            $this->setDefaultEnvironment();
            $this->createDirectories($files = new Filesystem);
            $this->prepareCache($files);
        });
    }

    /**
     * {@inheritdoc}
     */
    public static function configure(?string $basePath = null): ApplicationBuilder
    {
        $builder = parent::configure($basePath)->withExceptions();

        $builder->create()->singleton(KernelContract::class, Kernel::class);

        return $builder;
    }

    /**
     * Get the application namespace.
     */
    public function getNamespace(): string
    {
        return is_dir($this->path())
            ? parent::getNamespace()
            : 'App\\';
    }

    /**
     * Determine if the application is running from a build.
     */
    public function isBuilt(): bool
    {
        return defined('LARACORD_BINARY');
    }

    /**
     * Configure the application to run from a build.
     */
    protected function configureBuild(): void
    {
        require_once __DIR__.'/Foundation/functions.php';

        $this->useEnvironmentPath(laracord_path(basePath: false));

        $this->extend('migrator', fn (BaseMigrator $migrator, self $app) => new Migrator(
            $app['migration.repository'],
            $app['db'],
            $app['files'],
            $app['events'],
        ));

        $this->afterLoadingEnvironment(function () {
            if (Env::get('DB_CONNECTION', 'sqlite') === 'sqlite') {
                $this->defaults['DB_DATABASE'] = laracord_path('database.sqlite', basePath: false);
            }
        });
    }

    /**
     * Set the default environment variables.
     */
    protected function setDefaultEnvironment(): void
    {
        foreach ($this->defaults as $name => $value) {
            if (! Env::getRepository()->has($name)) {
                $_SERVER[$name] = $value;
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function normalizeCachePath($key, $default): string
    {
        return Env::get($key) === null
            ? laracord_path('cache/bootstrap/'.basename($default))
            : parent::normalizeCachePath($key, $default);
    }

    /**
     * Create the application directories.
     */
    protected function createDirectories(Filesystem $files): void
    {
        $files->ensureDirectoryExists($this->storagePath());
        $files->ensureDirectoryExists(laracord_path('sessions'));
    }

    /**
     * Prepare the cache for the installed version of the application.
     */
    protected function prepareCache(Filesystem $files): void
    {
        $version = $this->getInstalledVersion($files);
        $path = laracord_path('cache/bootstrap/version');

        if ($files->exists($path) && $files->get($path) === $version) {
            return;
        }

        $files->deleteDirectory(laracord_path('cache/bootstrap'));
        $files->deleteDirectory(laracord_path('cache/views'));

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $version);
    }

    /**
     * Get the installed version of the application.
     */
    protected function getInstalledVersion(Filesystem $files): string
    {
        if ($this->isBuilt()) {
            return LARACORD_BUILD;
        }

        $path = $this->basePath('vendor/composer/installed.json');

        return $files->exists($path) ? (string) $files->lastModified($path) : '';
    }
}
