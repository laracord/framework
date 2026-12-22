<?php

use Laracord\Logging\LoggingHandler;

return [

    /*
    |--------------------------------------------------------------------------
    | Laracord Log Channel
    |--------------------------------------------------------------------------
    |
    | Here you may configure the default log channel for your bot. Logs are
    | written without blocking the event loop and rotated once they reach
    | the maximum file size to keep your bot from filling up the disk.
    |
    */

    'laracord' => [
        'driver' => 'monolog',
        'handler' => LoggingHandler::class,
        'with' => [
            'path' => env('LOG_PATH', laracord_path('logs/laracord.log')),
            'level' => env('LOG_LEVEL', 'debug'),
            'maxSize' => env('LOG_MAX_SIZE', 10),
            'maxFiles' => env('LOG_MAX_FILES', 5),
            'flushInterval' => env('LOG_FLUSH_INTERVAL', 30),
        ],
    ],

];
