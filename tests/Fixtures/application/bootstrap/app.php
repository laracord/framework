<?php

use App\Providers\BotServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Laracord\Application;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([BotServiceProvider::class])
    ->withSchedule(fn (Schedule $schedule) => $schedule->command('scheduled')->everyMinute())
    ->create();
