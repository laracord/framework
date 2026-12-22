<?php

/*
|--------------------------------------------------------------------------
| Process Working Directory
|--------------------------------------------------------------------------
|
| Laravel starts scheduled commands and concurrent tasks from the base path
| of the application. A process can't be started from inside of a build so
| these functions allow Laravel to use the directory of the build itself.
|
*/

namespace Illuminate\Concurrency {
    function base_path(): string
    {
        return dirname(LARACORD_BINARY);
    }
}

namespace Illuminate\Console\Scheduling {
    function base_path(): string
    {
        return dirname(LARACORD_BINARY);
    }
}
