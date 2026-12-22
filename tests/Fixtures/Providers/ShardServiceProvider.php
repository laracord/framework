<?php

namespace Laracord\Tests\Fixtures\Providers;

use Discord\Discord;
use Discord\WebSockets\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laracord\Facades\Shard;
use Laracord\Laracord;
use Laracord\Testing\Fakes\DriverFake;
use Laracord\Tests\Fakes\RunningDiscordFake;
use Laracord\Tests\Fixtures\Events\Announcement;
use RuntimeException;

class ShardServiceProvider extends ServiceProvider
{
    /**
     * The announcements received by the shard.
     */
    public static array $announcements = [];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        Http::fake(['*/gateway/bot' => Http::response([
            'shards' => 3,
            'session_start_limit' => [
                'remaining' => 1000,
                'reset_after' => 0,
                'max_concurrency' => 16,
            ],
        ])]);

        $this->app->singleton(DriverFake::class);
        $this->app->bind(Discord::class, RunningDiscordFake::class);

        $this->app->resolving(Discord::class, function (RunningDiscordFake $discord, $app) {
            $shard = $app->make(Laracord::class)->getShardId() ?? 0;

            $discord->receive(Event::GUILD_CREATE, [
                ...array_fill_keys([
                    'channels',
                    'emojis',
                    'guild_scheduled_events',
                    'presences',
                    'roles',
                    'soundboard_sounds',
                    'stage_instances',
                    'stickers',
                    'threads',
                    'voice_states',
                ], []),
                'id' => (string) ($shard << 22),
                'name' => "Guild {$shard}",
                'owner_id' => $discord->id,
                'large' => false,
                'member_count' => 10 ** $shard,
                'members' => [['user' => ['id' => $discord->id, 'username' => $discord->username], 'roles' => []]],
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        EventFacade::listen(function (Announcement $event) {
            static::$announcements[] = $event->message;
        });

        Route::get('members', fn () => Shard::run(
            fn (Laracord $bot) => collect($bot->discord()->guilds)->sum('member_count')
        )->sum());

        Route::get('guilds/{guild}', fn (string $guild) => Shard::forGuild($guild)->run(
            fn (Laracord $bot) => $bot->discord()->guilds->get('id', $guild)->name
        ));

        Route::get('processes', fn () => Shard::run(
            fn () => getmypid()
        ));

        Route::get('failure', fn () => rescue(
            fn () => Shard::on(1)->run(
                fn () => throw new RuntimeException('Exploded')
            ),
            fn ($e) => $e->getMessage(),
            report: false,
        ));

        Route::get('announcements', fn () => Shard::run(
            fn () => ShardServiceProvider::$announcements
        ));

        Route::get('announce', fn (Request $request) => Shard::broadcast(new Announcement($request->query('message'))));

        Route::get('shutdown', fn (Laracord $bot) => $bot->shutdown(3));
    }
}
