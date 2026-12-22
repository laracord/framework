<?php

namespace Laracord;

use Illuminate\Contracts\Console\Kernel as KernelContract;
use Illuminate\Foundation\Application as FoundationApplication;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Laracord\Console\Kernel;
use LaravelZero\Framework\Application as BaseApplication;

class Application extends BaseApplication
{
    /**
     * {@inheritdoc}
     */
    public static function configure(?string $basePath = null): ApplicationBuilder
    {
        $builder = parent::configure($basePath);

        $builder->create()->singleton(KernelContract::class, Kernel::class);

        return $builder;
    }

    /**
     * {@inheritdoc}
     */
    public function abort($code, $message = '', array $headers = []): void
    {
        FoundationApplication::abort($code, $message, $headers);
    }
}
