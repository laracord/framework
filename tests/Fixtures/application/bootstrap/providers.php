<?php

use Laracord\Tests\Fixtures\Providers\ShardServiceProvider;

return getenv('FAKE_DISCORD')
    ? [ShardServiceProvider::class]
    : [];
