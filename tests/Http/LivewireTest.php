<?php

namespace Laracord\Tests\Http;

use Illuminate\Support\Facades\Route;
use Laracord\HasLaracord;
use Laracord\Http\Middleware\AuthorizeAdmin;
use Laracord\Http\Middleware\AuthorizeToken;
use Laracord\Tests\Concerns\InteractsWithHttpServer;
use Laracord\Tests\Fakes\FakeLivewire;
use Laracord\Tests\TestCase;

class LivewireTest extends TestCase
{
    use InteractsWithHttpServer;

    /**
     * The fake Livewire instance.
     */
    protected FakeLivewire $livewire;

    /**
     * Set up the test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->livewire = $this->app->instance('livewire', new FakeLivewire);

        $this->serve(fn () => Route::get('/', fn () => 'Hello world'));
    }

    /**
     * Tear down the test case.
     */
    protected function tearDown(): void
    {
        $this->bot()->httpServer()->shutdown();

        parent::tearDown();
    }

    public function test_livewire_is_flushed_between_requests(): void
    {
        $this->request('GET', '');
        $this->request('GET', '');

        $this->assertSame(2, $this->livewire->flushed);
    }

    public function test_livewire_requests_are_authorized(): void
    {
        $this->assertSame([AuthorizeAdmin::class, AuthorizeToken::class], $this->livewire->middleware);
    }

    public function test_components_do_not_expose_the_bot(): void
    {
        $component = new class
        {
            use HasLaracord;
        };

        $this->assertSame([], get_class_methods($component));
    }
}
