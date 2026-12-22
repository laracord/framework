<?php

namespace Laracord\Http;

use Illuminate\Http\Client\Factory as HttpFactory;

class Factory extends HttpFactory
{
    /**
     * {@inheritdoc}
     */
    protected function newPendingRequest()
    {
        return parent::newPendingRequest()->setHandler(app(AsyncHandler::class));
    }
}
