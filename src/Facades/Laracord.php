<?php

namespace Laracord\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Laracord\Laracord
 *
 * @method static void boot() Boot the bot
 * @method static void shutdown(int $code = 0) Shutdown the bot
 * @method static void restart() Restart the bot
 * @method static \Illuminate\Support\Collection getStatus() Retrieve the bot status collection
 * @method static \Carbon\Carbon getUptime() Retrieve the bot uptime
 * @method static bool isBooted() Determine if the bot is booted
 * @method static \React\Promise\PromiseInterface async(callable $callback) Perform an asynchronous operation
 * @method static \React\Promise\PromiseInterface dispatch(callable $handler) Run a handler and allow others to run while it is waiting
 * @method static self registerHook(\Laracord\Bot\Hook|string $hook, callable $callback) Register a hook callback
 * @method static \Illuminate\Support\Collection getPrefixes() Retrieve the command prefixes
 * @method static string getPrefix() Retrieve the primary prefix
 * @method static self registerCommand(\Laracord\Commands\Command|string $command) Register a command
 * @method static self registerCommands(array $commands) Register multiple commands
 * @method static self discoverCommands(string $in, string $for) Discover commands in a path
 * @method static array getCommands() Get the registered commands
 * @method static ?\Laracord\Commands\Command getCommand(string $name) Get a registered command by name
 * @method static self registerSlashCommand(\Laracord\Commands\SlashCommand|string $command) Register a slash command
 * @method static self registerSlashCommands(array $commands) Register multiple slash commands
 * @method static self discoverSlashCommands(string $in, string $for) Discover slash commands in a path
 * @method static ?\Laracord\Commands\SlashCommand getSlashCommand(string $name) Get a registered slash command by name
 * @method static array getSlashCommands() Get the registered slash commands
 * @method static self registerContextMenu(\Laracord\Commands\ContextMenu|string $menu) Register a context menu
 * @method static self registerContextMenus(array $menus) Register multiple context menus
 * @method static self discoverContextMenus(string $in, string $for) Discover context menus in a path
 * @method static array getContextMenus() Get the registered context menus
 * @method static ?\Laracord\Commands\ContextMenu getContextMenu(string $name) Get a registered context menu by name
 * @method static self registerEvent(\Laracord\Events\Event|string $event) Register an event
 * @method static self registerEvents(array $events) Register multiple events
 * @method static self discoverEvents(string $in, string $for) Discover events in a path
 * @method static array getEvents() Get the registered events
 * @method static ?\Laracord\Events\Event getEvent(string $name) Get a registered event by name
 * @method static self registerTask(\Laracord\Tasks\Task|string $task) Register a task
 * @method static self registerTasks(array $tasks) Register multiple tasks
 * @method static self discoverTasks(string $in, string $for) Discover tasks in a path
 * @method static array getTasks() Get the registered tasks
 * @method static ?\Laracord\Tasks\Task getTask(string $name) Get a registered task by name
 * @method static self registerPrompt(\Laracord\Console\Prompts\Prompt|string $prompt) Register a console prompt
 * @method static self registerPrompts(array $prompts) Register multiple console prompts
 * @method static array getPrompts() Get the registered prompts
 * @method static ?\Laracord\Console\Console console() Get the console instance
 * @method static self registerCommandMiddleware(string|\Laracord\Commands\Middleware\Middleware $middleware) Register a global command middleware
 * @method static self registerCommandMiddlewares(array $middlewares) Register multiple global command middleware
 * @method static array getCommandMiddleware() Get the global command middleware
 * @method static self registerInteractionMiddleware(string|\Laracord\Commands\Middleware\Middleware $middleware) Register an interaction middleware
 * @method static self registerInteractionMiddlewares(array $middlewares) Register multiple interaction middleware
 * @method static array getInteractionMiddleware() Get the interaction middleware
 * @method static void registerInteractions(string $name, array $routes = []) Register interaction routes
 * @method static array getInteractions() Get the registered interactions
 * @method static ?\Laracord\Http\HttpServer httpServer() Get the HTTP server instance
 * @method static bool isHttpEnabled() Determine if the HTTP server is enabled
 * @method static self disableHttpServer() Disable the HTTP server
 * @method static self setHttpAddress(string $address) Set the HTTP server address
 * @method static ?string getHttpAddress() Get the HTTP server address
 * @method static self withRoutes(?callable $callback = null) Register HTTP routes
 * @method static self withLogin(string $redirect = '/') Allow users to log in with Discord
 * @method static self withMiddleware(?callable $callback = null) Register HTTP middleware
 * @method static self plugin(\Laracord\Contracts\Plugin $plugin) Register a plugin
 * @method static self plugins(array $plugins) Register multiple plugins
 * @method static array getPlugins() Get the registered plugins
 * @method static ?\Laracord\Contracts\Plugin getPlugin(string $plugin) Retrieve a registered plugin
 * @method static string getName() Get the bot name
 * @method static self setToken(string $token) Set the bot token
 * @method static string getToken() Get the bot token
 * @method static ?int getIntents() Get the bot intents
 * @method static self setShard(int $id, int $count) Set the bot shard ID
 * @method static self withShards(int|string $count = 'auto', array $options = []) Run the bot using multiple shards
 * @method static bool isShard() Determine if the bot is a shard
 * @method static bool isFirstShard() Determine if the bot is the first shard or is not a shard
 * @method static ?int getShardId() Get the bot shard ID
 * @method static ?int getShardCount() Get the bot shard count
 * @method static \Laracord\Sharding\ShardClient shards() Get the shard client
 * @method static array getOptions() Get the bot options
 * @method static array getAdmins() Get the Discord admins
 * @method static bool isAdmin(\Discord\Parts\User\User|string $user) Determine if the Discord user is an admin
 * @method static self withUserModel(string $model) Set the user model
 * @method static ?string getUserModel() Get the user model
 * @method static self showCommands() Print the registered commands
 * @method static self hideCommands() Prevent the registered commands from being shown on boot
 * @method static self showInvite(bool $force = false) Print the bot invite link
 * @method static self hideInvite() Prevent the invite link from being shown on boot
 * @method static ?\Discord\Discord discord() Retrieve the Discord instance
 * @method static \Laracord\Discord\Message message(string $content = '') Build a message for Discord
 * @method static \React\EventLoop\LoopInterface getLoop() Get the event loop
 * @method static \Illuminate\Log\LogManager getLogger() Get the logger instance
 */
class Laracord extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return 'bot';
    }
}
