<?php

namespace Laracord\Console;

use Composer\InstalledVersions;
use Illuminate\Console\Application as Artisan;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as BaseKernel;
use Illuminate\Support\Str;
use Laracord\Console\Commands\ListCommand;

class Kernel extends BaseKernel
{
    /**
     * {@inheritdoc}
     */
    public function __construct(Application $app, Dispatcher $events)
    {
        if (! defined('ARTISAN_BINARY')) {
            define('ARTISAN_BINARY', 'laracord');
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

        return $artisan;
    }

    /**
     * {@inheritdoc}
     */
    protected function shouldDiscoverCommands(): bool
    {
        return true;
    }
}
