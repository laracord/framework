<?php

namespace Laracord\Foundation;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration as BaseLoadConfiguration;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

class LoadConfiguration extends BaseLoadConfiguration
{
    /**
     * {@inheritdoc}
     */
    protected function getConfigurationFiles(Application $app): array
    {
        return $this->findFiles($app->configPath());
    }

    /**
     * {@inheritdoc}
     */
    protected function getBaseConfiguration(): array
    {
        $path = dirname((new ReflectionClass(BaseLoadConfiguration::class))->getFileName(), 5);

        $config = array_map(fn (string $file) => require $file, $this->findFiles("{$path}/config"));

        return array_replace_recursive($config, [
            'cache' => ['stores' => ['file' => [
                'path' => env('CACHE_PATH', laracord_path('cache/data')),
                'lock_path' => env('CACHE_PATH', laracord_path('cache/data')),
            ]]],
            'filesystems' => ['disks' => ['local' => [
                'root' => storage_path(),
                'serve' => false,
            ]]],
            'logging' => ['channels' => ['emergency' => [
                'path' => laracord_path('logs/laracord.log'),
            ]]],
            'session' => ['files' => laracord_path('sessions')],
            'view' => ['compiled' => env('VIEW_COMPILED_PATH', laracord_path('cache/views'))],
        ]);
    }

    /**
     * Find the configuration files in the directory.
     */
    protected function findFiles(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        return collect(Finder::create()->files()->name('*.php')->in($directory))
            ->mapWithKeys(fn (SplFileInfo $file) => [
                Str::of($file->getRelativePathname())->beforeLast('.php')->replace(DIRECTORY_SEPARATOR, '.')->toString() => $file->getPathname(),
            ])
            ->sortKeys(SORT_NATURAL)
            ->all();
    }
}
