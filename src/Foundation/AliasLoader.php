<?php

namespace Laracord\Foundation;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\AliasLoader as BaseAliasLoader;
use ReflectionClass;

class AliasLoader extends BaseAliasLoader
{
    /**
     * {@inheritdoc}
     */
    protected function ensureFacadeExists($alias): string
    {
        $path = laracord_path('cache/bootstrap/facade-'.sha1($alias).'.php');

        if (! is_file($path)) {
            $stub = dirname((new ReflectionClass(BaseAliasLoader::class))->getFileName()).'/stubs/facade.stub';

            (new Filesystem)->replace($path, $this->formatFacadeStub($alias, file_get_contents($stub)));
        }

        return $path;
    }
}
