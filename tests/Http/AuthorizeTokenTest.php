<?php

namespace Laracord\Tests\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laracord\Tests\Concerns\InteractsWithDatabase;
use Laracord\Tests\Concerns\InteractsWithHttpServer;
use Laracord\Tests\Fixtures\Models\User;
use Laracord\Tests\TestCase;

class AuthorizeTokenTest extends TestCase
{
    use InteractsWithDatabase, InteractsWithHttpServer;

    /**
     * The user.
     */
    protected User $user;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->createDatabase();

        $this->user = User::create(['discord_id' => '2']);

        $this->serve(fn () => Route::middleware('api')->get('user', fn (Request $request) => $request->user()->discord_id));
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
     * Assert the response of a request with the given token.
     */
    protected function assertToken(int $status, string $token): void
    {
        $response = $this->request('GET', 'user', ['Authorization' => "Bearer {$token}"]);

        $this->assertSame($status, $response->getStatusCode());
    }

    public function test_users_can_be_authorized_by_token(): void
    {
        $token = $this->user->createToken('token', ['http'])->plainTextToken;

        $header = $this->request('GET', 'user', ['Authorization' => "Bearer {$token}"]);
        $query = $this->request('GET', 'user?'.http_build_query(['token' => $token]));

        $this->assertSame('2', (string) $header->getBody());
        $this->assertSame('2', (string) $query->getBody());
    }

    public function test_a_token_is_required(): void
    {
        $this->assertSame(401, $this->request('GET', 'user')->getStatusCode());
        $this->assertSame(401, $this->request('GET', 'user?token[]=token')->getStatusCode());
    }

    public function test_invalid_tokens_are_rejected(): void
    {
        $this->assertToken(403, 'token');
        $this->assertToken(403, $this->user->createToken('token', ['other'])->plainTextToken);
        $this->assertToken(403, $this->user->createToken('token', ['http'], now()->subDay())->plainTextToken);
    }

    public function test_tokens_of_deleted_users_are_rejected(): void
    {
        $token = $this->user->createToken('token', ['http'])->plainTextToken;

        $this->user->delete();

        $this->assertToken(403, $token);
    }
}
