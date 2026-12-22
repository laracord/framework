<?php

namespace Laracord\Tests\Http;

use Exception;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Laracord\Laracord;
use Laracord\Tests\Concerns\InteractsWithDatabase;
use Laracord\Tests\Concerns\InteractsWithHttpServer;
use Laracord\Tests\Fixtures\Models\User;
use Laracord\Tests\TestCase;

class FlushStateTest extends TestCase
{
    use InteractsWithDatabase, InteractsWithHttpServer;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->createDatabase();

        User::insert([
            ['discord_id' => '2'],
            ['discord_id' => '5'],
        ]);

        $this->serve(
            fn () => Route::middleware('web')->group(function () {
                Route::get('login/{id}', fn (string $id) => Auth::loginUsingId($id)->discord_id);
                Route::get('logout', fn () => Auth::logout());
                Route::get('user', fn () => [Auth::user()?->discord_id, app('auth.driver')->user()?->discord_id]);
                Route::get('session', fn () => session()->increment('visits'));
                Route::get('cookie', fn () => Cookie::queue('visitor', 'first'));
                Route::get('redirector', fn () => app('redirect')::class);
                Route::get('crash', function () {
                    app()->bind('redirect', fn () => new class(app('url')) extends Redirector {});

                    throw new Exception('The component crashed.');
                });
                Route::get('context', fn () => tap(Context::all(), fn () => Context::add('visitor', 'first')));
            }),
            fn (Laracord $bot) => $bot->withUserModel(User::class),
        );
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        $this->bot()->httpServer()->shutdown();

        parent::tearDown();
    }

    /**
     * Visit the path and retrieve the content.
     */
    protected function read(string $path, string $visitor): string
    {
        $response = $this->visit($path, $visitor);

        $this->assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    public function test_users_are_not_shared_between_visitors(): void
    {
        $this->read('login/1', visitor: 'first');

        $this->assertSame('["2","2"]', $this->read('user', visitor: 'first'));
        $this->assertSame('[null,null]', $this->read('user', visitor: 'second'));

        $this->read('login/2', visitor: 'second');

        $this->assertSame('["2","2"]', $this->read('user', visitor: 'first'));
        $this->assertSame('["5","5"]', $this->read('user', visitor: 'second'));
    }

    public function test_logging_out_does_not_affect_other_visitors(): void
    {
        $this->read('login/1', visitor: 'first');
        $this->read('login/2', visitor: 'second');
        $this->read('logout', visitor: 'first');

        $this->assertSame('[null,null]', $this->read('user', visitor: 'first'));
        $this->assertSame('["5","5"]', $this->read('user', visitor: 'second'));
    }

    public function test_sessions_are_not_shared_between_visitors(): void
    {
        $this->assertSame('1', $this->read('session', visitor: 'first'));
        $this->assertSame('2', $this->read('session', visitor: 'first'));
        $this->assertSame('1', $this->read('session', visitor: 'second'));
    }

    public function test_cookies_are_not_shared_between_visitors(): void
    {
        $this->read('cookie', visitor: 'first');
        $this->read('session', visitor: 'second');

        $this->assertArrayHasKey('visitor', $this->cookies['first']);
        $this->assertArrayNotHasKey('visitor', $this->cookies['second']);
    }

    public function test_context_is_not_shared_between_visitors(): void
    {
        $this->assertSame('[]', $this->read('context', visitor: 'first'));
        $this->assertSame('[]', $this->read('context', visitor: 'second'));
    }

    public function test_redirects_work_after_a_component_crashes(): void
    {
        $this->assertSame(500, $this->visit('crash', 'first')->getStatusCode());

        $this->assertSame(Redirector::class, $this->read('redirector', visitor: 'first'));
    }
}
