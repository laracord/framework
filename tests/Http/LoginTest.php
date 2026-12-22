<?php

namespace Laracord\Tests\Http;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Laracord\Laracord;
use Laracord\Tests\Concerns\InteractsWithDatabase;
use Laracord\Tests\Concerns\InteractsWithHttpServer;
use Laracord\Tests\Fixtures\Models\User;
use Laracord\Tests\TestCase;
use Psr\Http\Message\ResponseInterface;

class LoginTest extends TestCase
{
    use InteractsWithDatabase, InteractsWithHttpServer;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['discord.client_secret' => 'secret']);

        $this->createDatabase();

        $this->serve(
            fn () => Route::middleware('web')->group(function () {
                Route::get('token', fn () => csrf_token());
                Route::middleware('auth')->get('user', fn (Request $request) => $request->user()->username);
                Route::middleware('admin')->get('admin', fn () => 'Hello admin');
            }),
            fn (Laracord $bot) => $bot->withUserModel(User::class)->withLogin('/user'),
        );

        $this->fakeResponse('GET users/@me', ['id' => '2', 'username' => 'laracord']);
        $this->fakeResponse('POST oauth2/token', [
            'access_token' => 'token',
            'token_type' => 'Bearer',
            'expires_in' => 604800,
            'scope' => 'identify',
        ]);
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
     * Visit Discord and retrieve the authorization request.
     */
    protected function authorize(): array
    {
        $location = $this->visit('login')->getHeaderLine('Location');

        $this->assertStringStartsWith('https://discord.com/oauth2/authorize?', $location);

        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * Return from Discord with the given query.
     */
    protected function returnFromDiscord(array $query): ResponseInterface
    {
        return $this->visit('login/callback?'.http_build_query($query));
    }

    /**
     * Log in with Discord.
     */
    protected function login(): ResponseInterface
    {
        return $this->returnFromDiscord(['code' => 'code', 'state' => $this->authorize()['state']]);
    }

    /**
     * Assert that the response redirects to the given path.
     */
    protected function assertRedirect(string $path, ResponseInterface $response): void
    {
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame("http://{$this->address}{$path}", $response->getHeaderLine('Location'));
    }

    public function test_users_are_sent_to_discord(): void
    {
        $query = $this->authorize();

        $this->assertSame('1', $query['client_id']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('identify', $query['scope']);
        $this->assertSame("http://{$this->address}/login/callback", $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));
    }

    public function test_users_can_log_in(): void
    {
        $this->assertRedirect('/user', $this->login());

        $this->assertSame('laracord', (string) $this->visit('user')->getBody());
        $this->assertStringContainsString('code=code', $this->driver()->requests('POST oauth2/token')->value('content'));
    }

    public function test_returning_users_are_updated(): void
    {
        User::create(['discord_id' => '2', 'username' => 'old']);

        $this->login();

        $this->assertSame(['laracord'], User::pluck('username')->all());
    }

    public function test_guests_return_to_the_page_they_requested(): void
    {
        config(['discord.admins' => ['2']]);

        $this->assertRedirect('/login', $this->visit('admin'));
        $this->assertRedirect('/admin', $this->login());
    }

    public function test_forged_logins_are_rejected(): void
    {
        $this->assertSame(403, $this->returnFromDiscord(['code' => 'code'])->getStatusCode());

        $this->authorize();

        $this->assertSame(403, $this->returnFromDiscord(['code' => 'code', 'state' => 'forged'])->getStatusCode());
        $this->assertRequestNotSent('POST *');
    }

    public function test_states_can_only_be_used_once(): void
    {
        $query = ['code' => 'code', 'state' => $this->authorize()['state']];

        $this->assertSame(302, $this->returnFromDiscord($query)->getStatusCode());
        $this->assertSame(403, $this->returnFromDiscord($query)->getStatusCode());
    }

    public function test_logins_can_be_cancelled(): void
    {
        $response = $this->returnFromDiscord([
            'error' => 'access_denied',
            'state' => $this->authorize()['state'],
        ]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertRedirect('/login', $this->visit('user'));
    }

    public function test_users_can_log_out(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->login();

        $this->assertSame(419, $this->visit('logout', method: 'POST')->getStatusCode());

        $token = (string) $this->visit('token')->getBody();

        $this->assertRedirect('', $this->visit('logout', method: 'POST', headers: ['X-CSRF-TOKEN' => $token]));
        $this->assertRedirect('/login', $this->visit('user'));
    }

    public function test_routes_can_be_limited_to_admins(): void
    {
        $this->login();

        $this->assertSame(403, $this->visit('admin')->getStatusCode());

        User::query()->update(['is_admin' => true]);

        $this->assertSame('Hello admin', (string) $this->visit('admin')->getBody());

        User::query()->update(['is_admin' => false]);

        $this->assertSame(403, $this->visit('admin')->getStatusCode());
    }

    public function test_logins_are_throttled(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->authorize();
        }

        $this->assertSame(429, $this->visit('login')->getStatusCode());
    }

    public function test_a_client_secret_is_required(): void
    {
        Exceptions::fake();

        config(['discord.client_secret' => null]);

        $this->assertSame(500, $this->visit('login')->getStatusCode());

        Exceptions::assertReported(
            fn (Exception $e) => $e->getMessage() === 'You must provide a Discord client secret to log in.'
        );
    }
}
