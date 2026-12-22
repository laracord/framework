<?php

namespace App\Console\Commands;

use Laracord\Console\Commands\Command;
use Laracord\Logging\Logger;
use RuntimeException;

class ErrorCommand extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'error';

    /**
     * Execute the console command.
     */
    public function handle(Logger $logger): void
    {
        $logger->error('Error', ['exception' => new RuntimeException('Something went wrong')]);
    }
}
