<?php

namespace Laracord\Foundation;

use Illuminate\Foundation\Bootstrap\LoadConfiguration as BaseLoadConfiguration;

class LoadConfiguration extends BaseLoadConfiguration
{
    /**
     * {@inheritdoc}
     */
    protected function getBaseConfiguration(): array
    {
        return array_replace_recursive(parent::getBaseConfiguration(), [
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
}
