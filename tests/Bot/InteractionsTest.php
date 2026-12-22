<?php

namespace Laracord\Tests\Bot;

use Discord\Parts\Interactions\Interaction;
use InvalidArgumentException;
use Laracord\Laracord;
use Laracord\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class InteractionsTest extends TestCase
{
    /**
     * The interaction route parameters.
     */
    protected ?array $parameters = null;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->boot(function (Laracord $bot) {
            $handler = function (Interaction $interaction, string ...$parameters) {
                $this->parameters = $parameters;
            };

            $bot->registerInteractions('help', [
                'close' => $handler,
                'show:{page}:{sort?}' => $handler,
                'show:all:{sort}' => $handler,
            ]);

            $bot->registerInteractions('my_menu', ['open' => $handler]);
            $bot->registerInteractions('User: Info', ['show:{page}' => $handler]);

            return $bot;
        });
    }

    #[DataProvider('routes')]
    public function test_routes_receive_their_parameters(string $id, ?array $parameters): void
    {
        $this->click($id);

        $this->assertSame($parameters, $this->parameters);
    }

    /**
     * The interaction routes.
     */
    public static function routes(): array
    {
        return [
            'without parameters' => ['help@close', []],
            'required parameter' => ['help@show:2', ['2']],
            'optional parameter' => ['help@show:2:name', ['2', 'name']],
            'nested route' => ['help@show:all:name', ['name']],
            'unformatted name' => ['my_menu@open', []],
            'name with a colon' => ['User: Info@show:2', ['2']],
            'unknown route' => ['help@unknown', null],
            'similar route' => ['help@showing:2', null],
        ];
    }

    public function test_a_missing_parameter_is_logged(): void
    {
        $this->click('help@show');

        $this->assertNull($this->parameters);
        $this->assertLogged('Missing required parameter `page`');
    }

    public function test_interactions_without_an_id_are_ignored(): void
    {
        $this->interact(Interaction::TYPE_APPLICATION_COMMAND, ['name' => 'ping']);

        $this->assertNull($this->parameters);
    }

    public function test_invalid_middleware_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->bot()->registerInteractionMiddleware('Missing');
    }
}
