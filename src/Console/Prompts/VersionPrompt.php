<?php

namespace Laracord\Console\Prompts;

use Composer\InstalledVersions;
use Laracord\Console\Console;

class VersionPrompt extends Prompt
{
    /**
     * The name of the prompt.
     *
     * @var string
     */
    protected $name = 'version';

    /**
     * The description of the prompt.
     *
     * @var string
     */
    protected $description = 'Show the installed versions.';

    /**
     * Handle the prompt.
     */
    public function handle(Console $console): void
    {
        $versions = collect([
            'Laracord' => InstalledVersions::getPrettyVersion('laracord/framework'),
            'Laravel' => $this->laravel->version(),
            'DiscordPHP' => InstalledVersions::getPrettyVersion('team-reflex/discord-php'),
            'PHP' => PHP_VERSION,
        ]);

        $console->outputComponents()->bulletList(
            $versions->map(fn (string $version, string $name) => "{$name}: <fg=blue>".ltrim($version, 'v').'</>')->all()
        );
    }
}
