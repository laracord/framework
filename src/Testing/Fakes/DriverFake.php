<?php

namespace Laracord\Testing\Fakes;

use Discord\Helpers\Snowflake;
use Discord\Http\DriverInterface;
use Discord\Http\Http;
use Discord\Http\Request;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use React\Http\Message\Response;
use React\Promise\PromiseInterface;

use function React\Promise\resolve;

class DriverFake implements DriverInterface
{
    /**
     * The sent requests.
     *
     * @var array<int, array{request: string, url: string, data: array, content: string}>
     */
    protected array $requests = [];

    /**
     * The sent messages.
     */
    protected array $messages = [];

    /**
     * The original message IDs of the interactions.
     *
     * @var array<string, string>
     */
    protected array $originals = [];

    /**
     * The fake responses.
     *
     * @var array<string, array{0: array, 1: int}>
     */
    protected array $responses = [];

    /**
     * Fake the response of the matching requests.
     */
    public function fake(string $request, array $response = [], int $status = 200): void
    {
        $this->responses = [$request => [$response, $status], ...$this->responses];
    }

    /**
     * {@inheritdoc}
     */
    public function runRequest(Request $request): PromiseInterface
    {
        $url = Str::after($request->getUrl(), Http::BASE_URL.'/');
        $name = Str::upper($request->getMethod()).' '.Str::before($url, '?');
        $data = $this->parseContent($request->getContent());

        $this->requests[] = [
            'request' => $name,
            'url' => $url,
            'data' => $data,
            'content' => $request->getContent(),
        ];

        $response = $this->recordMessage($name, $data) ?? $this->createResponse($name, $data);
        $status = 200;

        foreach ($this->responses as $pattern => $fake) {
            if (Str::is($pattern, $name)) {
                [$response, $status] = $fake;

                break;
            }
        }

        return resolve(new Response($status, ['Content-Type' => 'application/json'], json_encode($response)));
    }

    /**
     * Parse the content of a request.
     */
    protected function parseContent(string $content): array
    {
        if (preg_match('/name="?payload_json"?.*?\R\R(.+?)\R--/s', $content, $matches)) {
            $content = $matches[1];
        }

        return (array) json_decode($content, true);
    }

    /**
     * Create the response of a request.
     */
    protected function createResponse(string $name, array $data): array
    {
        $id = Str::afterLast($name, '/');

        if (Str::startsWith($name, 'GET ') && ! ctype_digit($id)) {
            return [];
        }

        return [
            ...$data,
            'id' => ctype_digit($id) ? $id : static::snowflake(),
        ];
    }

    /**
     * Record the message of a request.
     */
    protected function recordMessage(string $name, array $data): ?array
    {
        $deferred = $this->getDeferred($name);

        $edited = match (true) {
            Str::is('POST interactions/*', $name) => match ($data['type'] ?? null) {
                Interaction::RESPONSE_TYPE_CHANNEL_MESSAGE_WITH_SOURCE => false,
                Interaction::RESPONSE_TYPE_UPDATE_MESSAGE => true,
                default => null,
            },
            Str::is(['POST channels/*/messages', 'POST webhooks/*'], $name) => false,
            Str::is(['PATCH channels/*/messages/*', 'PATCH webhooks/*/messages/*'], $name) => is_null($deferred),
            default => null,
        };

        if (is_null($edited)) {
            return null;
        }

        $message = [
            ...$this->createResponse($name, $data['data'] ?? $data),
            ...$this->getOriginal($name, $edited),
        ];

        if (isset($deferred['flags'])) {
            $message['flags'] = ($message['flags'] ?? 0) | $deferred['flags'];
        }

        if (Str::is('* channels/*', $name)) {
            $message['channel_id'] = explode('/', $name)[1];
        }

        $this->messages[] = [...$message, 'edited' => $edited];

        return $message;
    }

    /**
     * Retrieve the original message of an interaction.
     */
    protected function getOriginal(string $name, bool $edited): array
    {
        if (! Str::is(['POST interactions/*', '*/messages/@original'], $name)) {
            return [];
        }

        $token = explode('/', $name)[2];

        if (! $edited || ! isset($this->originals[$token])) {
            $this->setOriginal($token, static::snowflake());
        }

        return ['id' => $this->originals[$token]];
    }

    /**
     * Set the original message ID of an interaction.
     */
    public function setOriginal(string $token, string $id): void
    {
        $this->originals[$token] = $id;
    }

    /**
     * Retrieve the deferred response that is completed by the request.
     */
    protected function getDeferred(string $name): ?array
    {
        if (! Str::is('PATCH webhooks/*/messages/@original', $name) || $this->requests($name)->count() > 1) {
            return null;
        }

        $token = explode('/', $name)[2];

        $response = $this->requests("POST interactions/*/{$token}/callback")->firstWhere(
            'data.type', Interaction::RESPONSE_TYPE_DEFERRED_CHANNEL_MESSAGE_WITH_SOURCE
        );

        return $response
            ? $response['data']['data'] ?? []
            : null;
    }

    /**
     * Retrieve the sent requests.
     */
    public function requests(string $request = '*'): Collection
    {
        return collect($this->requests)
            ->filter(fn (array $sent) => Str::is($request, $sent['request']))
            ->values();
    }

    /**
     * Retrieve the sent messages.
     */
    public function messages(): Collection
    {
        return collect($this->messages);
    }

    /**
     * Create a unique ID.
     */
    public static function snowflake(): string
    {
        static $increment = 0;

        return (string) Snowflake::fromTimestamp(now()->getTimestampMs(), 0, 0, $increment++ % 4096);
    }
}
