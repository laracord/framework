<?php

namespace Laracord\Tests\Fixtures\Providers;

use Error;
use Illuminate\Support\ServiceProvider;

class ExplodingServiceProvider extends ServiceProvider
{
    /**
     * {@inheritdoc}
     */
    public function register(): void
    {
        throw new Error('Provider exploded');
    }
}
