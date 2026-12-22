<?php

namespace App\Console\Commands;

use Illuminate\Support\Facades\Storage;
use Laracord\Console\Commands\Command;

class ScheduledCommand extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'scheduled';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        Storage::put('scheduled.txt', 'Hello');
    }
}
