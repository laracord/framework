<?php

namespace Laracord\Testing\Fakes;

use Discord\Discord;
use Discord\Http\Http;
use Discord\WebSockets\Op;

class DiscordFake extends Discord
{
    /**
     * Create a new Discord fake instance.
     */
    public function __construct(protected DriverFake $driver, array $options = [])
    {
        parent::__construct($options);

        $this->client->fill([
            'id' => '1',
            'username' => 'Laracord',
            'avatar' => null,
            'bot' => true,
        ]);

        $this->client->created = true;

        $this->application->id = $this->client->id;
    }

    /**
     * {@inheritdoc}
     */
    public function getHttpClient(): Http
    {
        $this->http->setDriver($this->driver);

        return $this->http;
    }

    /**
     * {@inheritdoc}
     */
    public function connectWs(): void
    {
        $this->loop->futureTick(fn () => $this->ready());
    }

    /**
     * {@inheritdoc}
     */
    public function run(): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function send(object|array $data, bool $force = false): void
    {
        //
    }

    /**
     * Receive an event from the gateway.
     */
    public function receive(string $event, array $data): void
    {
        $this->processWsMessage(json_encode([
            'op' => Op::OP_DISPATCH,
            't' => $event,
            's' => null,
            'd' => $data,
        ]));
    }
}
