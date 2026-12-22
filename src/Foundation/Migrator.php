<?php

namespace Laracord\Foundation;

use Illuminate\Database\Migrations\Migrator as BaseMigrator;

class Migrator extends BaseMigrator
{
    /**
     * {@inheritdoc}
     */
    public function getMigrationFiles($paths): array
    {
        return collect($paths)
            ->flatMap(fn (string $path) => $this->files->isDirectory($path) ? $this->files->files($path) : [$path])
            ->map(fn ($file) => (string) $file)
            ->filter(fn (string $file) => fnmatch('*_*.php', basename($file)))
            ->keyBy(fn (string $file) => $this->getMigrationName($file))
            ->sortKeys()
            ->all();
    }
}
