<?php

namespace Laracord\Testing;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laracord\Testing\Concerns\InteractsWithDiscord;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithDiscord;
}
