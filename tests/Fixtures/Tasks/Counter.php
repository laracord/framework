<?php

namespace Laracord\Tests\Fixtures\Tasks;

use Laracord\Tasks\Task;
use Laracord\Tests\Fixtures\Concerns\HasProperties;

class Counter extends Task
{
    use HasProperties;

    /**
     * The loop interval.
     */
    protected int $interval = 60;

    /**
     * Handle the task.
     */
    public function handle(): void
    {
        $this->handled[] = true;
    }
}
