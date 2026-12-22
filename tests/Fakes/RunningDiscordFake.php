<?php

namespace Laracord\Tests\Fakes;

use Laracord\Testing\Fakes\DiscordFake;

class RunningDiscordFake extends DiscordFake
{
    /**
     * {@inheritdoc}
     */
    public function run(): void
    {
        $this->loop->run();
    }
}
