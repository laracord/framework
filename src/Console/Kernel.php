<?php

namespace Laracord\Console;

use Composer\InstalledVersions;
use Illuminate\Console\Application as Artisan;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as BaseKernel;
use Illuminate\Support\Str;
use Laracord\Console\Commands\ListCommand;
use Laracord\Console\Commands\TestMakeCommand;
use SplFileInfo;

class Kernel extends BaseKernel
{
    /**
     * {@inheritdoc}
     */
    public function __construct(Application $app, Dispatcher $events)
    {
        if (! defined('ARTISAN_BINARY')) {
            define('ARTISAN_BINARY', defined('LARACORD_BINARY') ? LARACORD_BINARY : 'laracord');
        }

        if (! PHP_BINARY) {
            putenv('PHP_BINARY=/usr/bin/env');
        }

        parent::__construct($app, $events);
    }

    /**
     * {@inheritdoc}
     */
    protected function getArtisan(): Artisan
    {
        if ($this->artisan) {
            return $this->artisan;
        }

        $version = InstalledVersions::getRootPackage()['pretty_version'];

        $artisan = parent::getArtisan();

        $artisan->setName($this->app['config']['app.name']);
        $artisan->setVersion(Str::before($version, '+'));
        $artisan->setDefaultCommand('bot:boot');
        $artisan->add(new ListCommand);
        $artisan->add($this->app->make(TestMakeCommand::class));

        return $artisan;
    }

    /**
     * {@inheritdoc}
     */
    protected function shouldDiscoverCommands(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function commandClassFromFile(SplFileInfo $file, string $namespace): string
    {
        $class = Str::after($file->getPathname(), app_path().DIRECTORY_SEPARATOR);

        return $namespace.str_replace([DIRECTORY_SEPARATOR, '.php'], ['\\', ''], $class);
    }
}
