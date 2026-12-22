<?php

namespace App\Console\Commands;

use Laracord\Console\Commands\Command;
use Laracord\Http\Handlers\StaticFileHandler;
use React\Http\Message\ServerRequest;

use function React\Async\await;

class InspectCommand extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'inspect';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $file = await((new StaticFileHandler)->handle(new ServerRequest('GET', 'http://localhost/hello.txt')));

        $this->output->write(json_encode([
            'config' => config('example.name'),
            'nested' => config('nested.example.name'),
            'prefix' => config('discord.prefix'),
            'view' => trim(view('hello', ['name' => 'world'])->render()),
            'file' => trim((string) $file?->getBody()),
            'command' => config('example')['name'],
        ]));
    }
}
