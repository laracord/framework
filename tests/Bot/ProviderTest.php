<?php

namespace Laracord\Tests\Bot;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laracord\Tests\TestCase;

use function React\Async\await;

class ProviderTest extends TestCase
{
    public function test_the_cache_can_be_used_asynchronously(): void
    {
        await(Cache::putAsync('name', 'Laracord', 60));

        $this->assertSame('Laracord', await(Cache::getAsync('name')));
        $this->assertSame('remember', await(Cache::rememberAsync('remember', 60, fn () => 'remember')));
        $this->assertSame('forever', await(Cache::rememberForeverAsync('forever', fn () => 'forever')));
    }

    public function test_requests_can_be_sent_asynchronously(): void
    {
        Http::fake();

        await(Http::getAsync('https://laracord.test', ['name' => 'get']));
        await(Http::postAsync('https://laracord.test', ['name' => 'post']));

        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request['name'] === 'get');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['name'] === 'post');
    }

    public function test_files_can_be_used_asynchronously(): void
    {
        await(File::putAsync("{$this->basePath}/hello.txt", 'Hello world'));

        $this->assertSame('Hello world', await(File::getAsync("{$this->basePath}/hello.txt")));
    }

    public function test_storage_can_be_used_asynchronously(): void
    {
        config(['filesystems.disks.local' => ['driver' => 'local', 'root' => $this->basePath]]);

        await(Storage::putAsync('hello.txt', 'Hello world'));

        $this->assertSame('Hello world', await(Storage::getAsync('hello.txt')));
    }

    public function test_the_given_cache_store_is_used(): void
    {
        config(['cache.stores.other' => ['driver' => 'array']]);

        await(Cache::store('other')->putAsync('name', 'Laracord', 60));

        $this->assertSame('Laracord', await(Cache::store('other')->getAsync('name')));
        $this->assertNull(Cache::get('name'));
    }

    public function test_the_given_disk_is_used(): void
    {
        Storage::fake('public');

        await(Storage::disk('public')->putAsync('hello.txt', 'Hello world'));

        $this->assertSame('Hello world', await(Storage::disk('public')->getAsync('hello.txt')));
        $this->assertFalse(Storage::exists('hello.txt'));
    }

    public function test_disks_are_not_opened_on_boot(): void
    {
        $this->assertFalse($this->app->resolved('filesystem'));
    }

    public function test_dates_can_be_formatted_for_discord(): void
    {
        $date = Date::createFromTimestamp(1);

        $this->assertSame('<t:1:R>', $date->toDiscord());
        $this->assertSame('<t:1:F>', $date->toDiscord('F'));
        $this->assertSame('<t:1:R>', $date->toDiscord('invalid'));
    }
}
