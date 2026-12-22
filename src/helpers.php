<?php

use function Illuminate\Filesystem\join_paths;

if (! function_exists('laracord')) {
    /**
     * Retrieve the bot instance.
     */
    function laracord(): Laracord\Laracord
    {
        return app('bot');
    }
}

if (! function_exists('laracord_path')) {
    /**
     * Retrieve the path to a file or directory relative to Laracord.
     */
    function laracord_path(string $path = '', bool $basePath = true): string
    {
        $directory = defined('LARACORD_BINARY')
            ? dirname(LARACORD_BINARY)
            : base_path();

        return join_paths($directory, $basePath ? '.laracord' : '', $path);
    }
}
