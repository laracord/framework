<?php

namespace Laracord\Discord;

use Discord\Builders\Components\ActionRow;
use Discord\Builders\MessageBuilder;
use Discord\Http\Exceptions\NoPermissionsException;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message as ChannelMessage;
use Discord\Parts\Channel\Poll\Poll;
use Discord\Parts\Channel\Thread\Thread;
use Discord\Parts\Channel\Webhook;
use Discord\Parts\Guild\Sticker;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\User;
use Discord\Repository\Channel\WebhookRepository;
use Exception;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laracord\Discord\Concerns\BuildsComponents;
use Laracord\Discord\Concerns\LoadsMessages;
use Laracord\Laracord;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Async\await;

class Message
{
    use BuildsComponents, LoadsMessages;

    /**
     * The bot instance.
     */
    protected ?Laracord $bot = null;

    /**
     * The message channel.
     */
    protected Channel|Thread|null $channel = null;

    /**
     * The message username.
     */
    protected ?string $username = null;

    /**
     * The message body.
     */
    protected string $body = '';

    /**
     * The message avatar URL.
     */
    protected ?string $avatarUrl = null;

    /**
     * The text to speech state.
     */
    protected bool $tts = false;

    /**
     * The message title.
     */
    protected ?string $title = null;

    /**
     * The message content.
     */
    protected ?string $content = null;

    /**
     * The message color.
     */
    protected ?string $color = null;

    /**
     * The message footer icon.
     */
    protected ?string $footerIcon = null;

    /**
     * The message footer text.
     */
    protected ?string $footerText = null;

    /**
     * The message thumbnail URL.
     */
    protected ?string $thumbnailUrl = null;

    /**
     * The message URL.
     */
    protected ?string $url = null;

    /**
     * The message image URL.
     */
    protected ?string $imageUrl = null;

    /**
     * The message timestamp.
     */
    protected ?string $timestamp = null;

    /**
     * The message author name.
     */
    protected ?string $authorName = null;

    /**
     * The message author URL.
     */
    protected ?string $authorUrl = null;

    /**
     * The message author icon.
     */
    protected ?string $authorIcon = null;

    /**
     * The message fields.
     */
    protected array $fields = [];

    /**
     * The message components.
     */
    protected array $components = [];

    /**
     * The message buttons.
     */
    protected array $buttons = [];

    /**
     * The message select menus.
     */
    protected array $selects = [];

    /**
     * The message files.
     */
    protected array $files = [];

    /**
     * The message poll.
     */
    protected ?Poll $poll = null;

    /**
     * The message stickers.
     */
    protected array $stickers = [];

    /**
     * The message webhook.
     */
    protected string|bool $webhook = false;

    /**
     * The webhook cache.
     */
    protected static array $webhookCache = [];

    /**
     * The additional message embeds.
     */
    protected array $embeds = [];

    /**
     * The message sections.
     */
    protected array $sections = [];

    /**
     * The message flags.
     */
    protected int $flags = 0;

    /**
     * Create a new Discord message instance.
     */
    public function __construct(?Laracord $bot)
    {
        $this->bot = $bot ?: app('bot');

        $this
            ->username($username = $this->bot->discord()->username)
            ->avatar($avatar = $this->bot->discord()->avatar)
            ->authorName($username)
            ->authorIcon($avatar)
            ->success();
    }

    /**
     * Make a new Discord message instance.
     */
    public static function make(?Laracord $bot): self
    {
        return new static($bot);
    }

    /**
     * Build the message.
     */
    public function build(): MessageBuilder
    {
        return $this->buildUsing(MessageBuilder::new());
    }

    /**
     * Build the message for an edit.
     */
    protected function buildEdit(Interaction|ChannelMessage $message): MessageBuilder
    {
        $builder = EditMessageBuilder::new();

        $this->buildUsing($builder);

        if (! $this->loadedMessage) {
            return $builder;
        }

        $message = $message instanceof Interaction
            ? $message->message
            : $message;

        if ($message?->id === $this->loadedMessage->id) {
            $builder->setUploads($this->getUploads($this->getPayload($message)));
        }

        return $builder
            ->setEmbeds($builder->getEmbeds() ?? [])
            ->setComponents($builder->getComponents())
            ->setStickers();
    }

    /**
     * Build the message using the given builder.
     */
    protected function buildUsing(MessageBuilder $message): MessageBuilder
    {
        $message
            ->setTts($this->tts)
            ->setContent($this->body)
            ->setStickers($this->stickers)
            ->setFlags($this->flags);

        if (filled($this->username)) {
            $message->setUsername($this->username);
        }

        if (filled($this->avatarUrl)) {
            $message->setAvatarUrl($this->getAttachment($this->avatarUrl));
        }

        if ($this->hasEmbed()) {
            $message->addEmbed($this->getEmbed());
        }

        if ($this->hasEmbeds()) {
            foreach ($this->embeds as $embed) {
                $message->addEmbed($embed);
            }
        }

        if ($this->hasComponents()) {
            foreach ($this->components as $component) {
                $message->addComponent($component);
            }
        }

        if ($this->hasSelects()) {
            foreach ($this->selects as $select) {
                $message->addComponent($select);
            }
        }

        if ($this->hasButtons()) {
            foreach ($this->getButtons() as $button) {
                $message->addComponent($button);
            }
        }

        if ($this->hasPoll()) {
            $message->setPoll($this->poll);
        }

        if ($this->hasFiles()) {
            foreach ($this->files as $file) {
                $message->addFileFromContent($file['filename'], $file['content']);
            }
        }

        if ($message->getFlags() & ChannelMessage::FLAG_IS_COMPONENTS_V2) {
            $this->warnAboutUnsupportedContent();
        }

        return $message;
    }

    /**
     * Warn about content unsupported by v2 components.
     */
    protected function warnAboutUnsupportedContent(): void
    {
        $unsupported = array_keys(array_filter([
            'body' => filled($this->body),
            'embeds' => $this->hasEmbed() || $this->hasEmbeds(),
            'stickers' => filled($this->stickers),
            'poll' => $this->hasPoll(),
        ]));

        if (! $unsupported) {
            return;
        }

        $unsupported = implode(', ', $unsupported);

        $this->bot->getLogger()->warning("Messages using v2 components cannot contain other content. The following will not be sent: <fg=yellow>{$unsupported}</>");
    }

    /**
     * Send the message.
     */
    public function send(mixed $destination = null): ?PromiseInterface
    {
        if ($destination) {
            $this->channel($destination);
        }

        if ($this->webhook) {
            return $this->handleWebhook();
        }

        return $this->getChannel()->sendMessage($this->build());
    }

    /**
     * Send the message to a user.
     */
    public function sendTo(mixed $user): ?PromiseInterface
    {
        if (is_numeric($user)) {
            $member = $this->findUser($user);

            if (! $member) {
                $this->bot->getLogger()->error("Could not find user <fg=red>{$user}</> to send message");

                return null;
            }

            $user = $member;
        }

        if ($user instanceof ChannelMessage) {
            $user = $user->author;
        }

        if (! $user instanceof User) {
            $this->bot->getLogger()->error('You must provide a valid Discord user.');

            return null;
        }

        return $user->sendMessage($this->build());
    }

    /**
     * Send the message as a webhook.
     */
    protected function handleWebhook(): ?PromiseInterface
    {
        $channel = $this->getWebhookChannel();

        try {
            /** @var WebhookRepository $webhooks */
            $webhooks = static::$webhookCache[$channel->id] ??= await($channel->webhooks->freshen());
        } catch (NoPermissionsException) {
            $this->bot->getLogger()->error('Missing permission to fetch channel webhooks.');

            return null;
        }

        if ($this->webhook === true) {
            $name = $this->bot->discord()->username;

            if ($webhook = $webhooks->find(fn (Webhook $webhook) => $webhook->name === $name && $webhook->token)) {
                return $this->executeWebhook($webhook);
            }

            return $webhooks
                ->save($webhooks->create(['name' => $name]))
                ->then($this->executeWebhook(...), function (Throwable $e) {
                    $this->bot->getLogger()->error("Failed to create message webhook: {$e->getMessage()}");
                });
        }

        $webhook = $webhooks->get('url', $this->webhook);

        if (! $webhook) {
            $this->bot->getLogger()->error("Could not find webhook <fg=red>{$this->webhook}</> on channel to send message.");

            return null;
        }

        return $this->executeWebhook($webhook);
    }

    /**
     * Flush the cached webhooks.
     */
    public static function flushWebhooks(): void
    {
        static::$webhookCache = [];
    }

    /**
     * Execute the webhook.
     */
    protected function executeWebhook(Webhook $webhook): PromiseInterface
    {
        $message = $this->build();

        return $webhook->execute($message, array_filter([
            'with_components' => filled($message->getComponents()),
            'thread_id' => $this->getChannel() instanceof Thread ? $this->getChannel()->id : null,
        ]));
    }

    /**
     * Retrieve the webhook channel.
     */
    protected function getWebhookChannel(): Channel
    {
        $channel = $this->getChannel();

        if (! $channel instanceof Thread) {
            return $channel;
        }

        return $this->bot->discord()->getChannel($channel->parent_id)
            ?? throw new Exception('Could not find the parent channel of the thread.');
    }

    /**
     * Send the message as a webhook.
     */
    public function webhook(string|bool $value = true): self
    {
        $this->webhook = $value;

        return $this;
    }

    /**
     * Reply to a message or interaction.
     */
    public function reply(Interaction|ChannelMessage $message, bool $ephemeral = false): PromiseInterface
    {
        if ($message instanceof Interaction) {
            return $message->respondWithMessage($this->build(), ephemeral: $ephemeral);
        }

        return $message->reply($this->build());
    }

    /**
     * Edit an existing message or interaction message.
     */
    public function edit(Interaction|ChannelMessage $message): PromiseInterface
    {
        if ($message instanceof Interaction) {
            return $message->updateMessage($this->buildEdit($message));
        }

        return $message->edit($this->buildEdit($message));
    }

    /**
     * Edit an existing message if it is owned by the bot, otherwise replying instead.
     */
    public function editOrReply(Interaction|ChannelMessage $message, bool $ephemeral = false): PromiseInterface
    {
        if ($message instanceof Interaction) {
            return $message->message?->user_id === $this->bot->discord()->id
                ? $this->edit($message)
                : $this->reply($message, $ephemeral);
        }

        return $message->author->id === $this->bot->discord()->id
            ? $this->edit($message)
            : $this->reply($message);
    }

    /**
     * Get the embed.
     */
    public function getEmbed(): array
    {
        return collect([
            'title' => $this->title,
            'description' => $this->content,
            'url' => $this->url,
            'timestamp' => $this->timestamp,
            'color' => $this->color,
            'footer' => [
                'text' => $this->footerText,
                'icon_url' => $this->getAttachment($this->footerIcon),
            ],
            'thumbnail' => [
                'url' => $this->getAttachment($this->thumbnailUrl),
            ],
            'image' => [
                'url' => $this->getAttachment($this->imageUrl),
            ],
            'author' => [
                'name' => $this->authorName,
                'url' => $this->authorUrl,
                'icon_url' => $this->getAttachment($this->authorIcon),
            ],
            'fields' => $this->fields,
        ])->filter()->all();
    }

    /**
     * Determine if the message has an embed.
     */
    protected function hasEmbed(): bool
    {
        return $this->hasFields() || array_filter([
            $this->content,
            $this->title,
            $this->imageUrl,
            $this->thumbnailUrl,
            $this->footerText,
        ]);
    }

    /**
     * Get the components.
     */
    public function getComponents(): array
    {
        return $this->components;
    }

    /**
     * Get the button components.
     */
    public function getButtons(): array
    {
        if (! $this->hasButtons()) {
            return [];
        }

        return collect($this->buttons)->chunk(5)->map(function ($buttons) {
            $row = ActionRow::new();

            foreach ($buttons as $button) {
                $row->addComponent($button);
            }

            return $row;
        })->all();
    }

    /**
     * Get the message channel.
     */
    public function getChannel(): Channel|Thread
    {
        if (! $this->channel) {
            throw new Exception('You must provide a Discord channel.');
        }

        return $this->channel;
    }

    /**
     * Set the message channel.
     */
    public function channel(mixed $channel): self
    {
        if (is_numeric($channel)) {
            $channel = $this->findChannel($channel);
        }

        if ($channel instanceof ChannelMessage) {
            $channel = $channel->channel;
        }

        if (! $channel instanceof Channel && ! $channel instanceof Thread) {
            throw new Exception('You must provide a valid Discord channel.');
        }

        $this->channel = $channel;

        return $this;
    }

    /**
     * Find a user by their ID.
     */
    protected function findUser(string $id): ?User
    {
        $discord = $this->bot->discord();

        if ($user = $discord->users->get('id', $id)) {
            return $user;
        }

        return $this->bot->isShard()
            ? new User($discord, ['id' => $id], true)
            : null;
    }

    /**
     * Find a channel or thread by its ID.
     */
    protected function findChannel(string $id): Channel|Thread|null
    {
        $discord = $this->bot->discord();

        if ($channel = $discord->getChannel($id) ?? $this->findThread($id)) {
            return $channel;
        }

        return $this->bot->isShard()
            ? new Channel($discord, ['id' => $id, 'type' => Channel::TYPE_GUILD_TEXT], true)
            : null;
    }

    /**
     * Find a thread by its ID.
     */
    protected function findThread(string $id): ?Thread
    {
        foreach ($this->bot->discord()->guilds as $guild) {
            foreach ($guild->channels as $channel) {
                if ($thread = $channel->threads->get('id', $id)) {
                    return $thread;
                }
            }
        }

        return null;
    }

    /**
     * Set the message username.
     */
    public function username(?string $username): self
    {
        $this->username = $username;

        return $this;
    }

    /**
     * Set the message content.
     */
    public function content(?string $content): self
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Determine if the message has content.
     */
    public function hasContent(): bool
    {
        return ! empty($this->content);
    }

    /**
     * Set the message avatar.
     */
    public function avatar(?string $avatarUrl): self
    {
        return $this->avatarUrl($avatarUrl);
    }

    /**
     * Set the message avatar URL.
     */
    public function avatarUrl(?string $avatarUrl): self
    {
        $this->avatarUrl = $avatarUrl;

        return $this;
    }

    /**
     * Set whether the message should be text-to-speech.
     */
    public function tts(bool $tts): self
    {
        $this->tts = $tts;

        return $this;
    }

    /**
     * Set the message title.
     */
    public function title(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Set the message body.
     */
    public function body(string $body = ''): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * Add a file using raw input, local storage, or a remote URL to the message.
     */
    public function file(string $input = '', ?string $filename = null): self
    {
        $isPath = (! $isUrl = Str::isUrl($input))
            && Str::length($input) <= 1024
            && ! Str::contains($input, [DIRECTORY_SEPARATOR, "\n"])
            && Str::isMatch('/\.\w+$/', $input);

        $isPath = $isPath && Storage::drive('local')->exists($input);

        $content = match (true) {
            $isUrl => file_get_contents($input),
            $isPath => Storage::drive('local')->get($input),
            default => $input,
        };

        $filename = match (true) {
            filled($filename) => $filename,
            $isUrl => basename(parse_url($input, PHP_URL_PATH)),
            $isPath => basename($input),
            default => 'file.txt',
        };

        $this->files[] = [
            'content' => $content,
            'filename' => $filename,
        ];

        return $this;
    }

    /**
     * Add a file to the message.
     */
    public function filePath(string $path, ?string $filename = null): self
    {
        if (! file_exists($path)) {
            $this->bot->getLogger()->error("File <fg=red>{$path}</> does not exist");

            return $this;
        }

        $filename = $filename ?? basename($path);

        $this->file(file_get_contents($path), $filename);

        return $this;
    }

    /**
     * Determine if the message has files.
     */
    public function hasFiles(): bool
    {
        return ! empty($this->files);
    }

    /**
     * Retrieve the message file attachments.
     */
    protected function getAttachments(): Collection
    {
        return collect($this->files)->mapWithKeys(fn ($file) => [
            $file['filename'] => "attachment://{$file['filename']}",
        ]);
    }

    /**
     * Retrieve a message file attachment.
     */
    protected function getAttachment(?string $filename = null): ?string
    {
        if (blank($filename)) {
            return null;
        }

        return $this->getAttachments()->get($filename, $filename);
    }

    /**
     * Set the message color.
     */
    public function color(int|string $color): self
    {
        $this->color = (string) $this->parseColor($color);

        return $this;
    }

    /**
     * Set the message color to success.
     */
    public function success(): self
    {
        return $this->color('success');
    }

    /**
     * Set the message color to error.
     */
    public function error(): self
    {
        return $this->color('error');
    }

    /**
     * Set the message color to warning.
     */
    public function warning(): self
    {
        return $this->color('warning');
    }

    /**
     * Set the message color to info.
     */
    public function info(): self
    {
        return $this->color('info');
    }

    /**
     * Set the message footer icon.
     */
    public function footerIcon(?string $footerIcon): self
    {
        $this->footerIcon = $footerIcon;

        return $this;
    }

    /**
     * Set the message footer text.
     */
    public function footerText(?string $footerText): self
    {
        $this->footerText = $footerText;

        return $this;
    }

    /**
     * Set the message thumbnail URL.
     */
    public function thumbnail(?string $thumbnailUrl): self
    {
        return $this->thumbnailUrl($thumbnailUrl);
    }

    /**
     * Set the message thumbnail URL.
     */
    public function thumbnailUrl(?string $thumbnailUrl): self
    {
        $this->thumbnailUrl = $thumbnailUrl;

        return $this;
    }

    /**
     * Set the message URL.
     */
    public function url(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Set the message image URL.
     */
    public function image(?string $imageUrl): self
    {
        return $this->imageUrl($imageUrl);
    }

    /**
     * Set the message image URL.
     */
    public function imageUrl(?string $imageUrl): self
    {
        $this->imageUrl = $imageUrl;

        return $this;
    }

    /**
     * Add a sticker to the message.
     */
    public function sticker(string|Sticker $sticker): self
    {
        $this->stickers[] = $sticker instanceof Sticker
            ? $sticker->id
            : $sticker;

        return $this;
    }

    /**
     * Add stickers to the message.
     */
    public function stickers(array $stickers): self
    {
        foreach ($stickers as $sticker) {
            $this->sticker($sticker);
        }

        return $this;
    }

    /**
     * Clear the stickers from the message.
     */
    public function clearStickers(): self
    {
        $this->stickers = [];

        return $this;
    }

    /**
     * Set the message timestamp.
     */
    public function timestamp(mixed $timestamp = null): self
    {
        if (! $timestamp) {
            $timestamp = now();
        }

        if ($timestamp instanceof Carbon) {
            $timestamp = $timestamp->toIso8601String();
        }

        $this->timestamp = $timestamp;

        return $this;
    }

    /**
     * Set the message author name.
     */
    public function authorName(?string $authorName): self
    {
        $this->authorName = $authorName;

        return $this;
    }

    /**
     * Set the message author URL.
     */
    public function authorUrl(?string $authorUrl): self
    {
        $this->authorUrl = $authorUrl;

        return $this;
    }

    /**
     * Set the message author icon.
     */
    public function authorIcon(?string $authorIcon): self
    {
        $this->authorIcon = $authorIcon;

        return $this;
    }

    /**
     * Clear the message author.
     */
    public function clearAuthor(): self
    {
        return $this->authorName('')->authorIcon('');
    }

    /**
     * Set the message fields.
     */
    public function fields(array|Arrayable|Collection $fields, bool $inline = true): self
    {
        $fields = match (true) {
            $fields instanceof Collection => $fields->all(),
            $fields instanceof Arrayable => $fields->toArray(),
            default => $fields
        };

        foreach ($fields as $key => $value) {
            $this->field($key, $value, $inline);
        }

        return $this;
    }

    /**
     * Add a field to the message.
     */
    public function field(string $name, mixed $value, bool $inline = true, bool $hidden = false): self
    {
        if ($hidden) {
            return $this;
        }

        $this->fields[] = [
            'name' => $name,
            'value' => (string) $value,
            'inline' => $inline,
        ];

        return $this;
    }

    /**
     * Add a code field to the message.
     */
    public function codeField(string $name, string $value, string $language = 'php', bool $hidden = false): self
    {
        if ($hidden) {
            return $this;
        }

        return $this->field($name, "```{$language}\n{$value}\n```", inline: false);
    }

    /**
     * Clear the fields from the message.
     */
    public function clearFields(): self
    {
        $this->fields = [];

        return $this;
    }

    /**
     * Determine if the message has fields.
     */
    public function hasFields(): bool
    {
        return ! empty($this->fields);
    }

    /**
     * Set the message components.
     */
    public function components(array $components): self
    {
        $this->components = $components;

        return $this;
    }

    /**
     * Add a select menu to the message.
     */
    public function select(
        array $items = [],
        ?callable $listener = null,
        ?string $placeholder = null,
        ?string $id = null,
        bool $disabled = false,
        bool $hidden = false,
        int $minValues = 1,
        int $maxValues = 1,
        ?string $type = null,
        ?string $route = null,
        ?array $options = [],
        ?array $defaults = null
    ): self {
        if ($hidden) {
            return $this;
        }

        $this->selects[] = $this->createSelect(
            $items,
            $listener,
            $placeholder,
            $id,
            $disabled,
            $minValues,
            $maxValues,
            $type,
            $route,
            $options,
            $defaults,
        );

        return $this;
    }

    /**
     * Clear the select menus from the message.
     */
    public function clearSelects(): self
    {
        $this->selects = [];

        return $this;
    }

    /**
     * Determine if the message has select menus.
     */
    public function hasSelects(): bool
    {
        return ! empty($this->selects);
    }

    /**
     * Add a button to the message.
     */
    public function button(
        string $label,
        mixed $value = null,
        mixed $emoji = null,
        string|int|null $style = null,
        bool $disabled = false,
        bool $hidden = false,
        ?string $id = null,
        ?string $route = null,
        array $options = []
    ): self {
        if ($hidden) {
            return $this;
        }

        $this->buttons[] = $this->createButton($label, $value, $emoji, $style, $disabled, $id, $route, $options);

        return $this;
    }

    /**
     * Add buttons to the message.
     */
    public function buttons(array $buttons): self
    {
        foreach ($buttons as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $value = [$key, $value];
            }

            $this->button(...$value);
        }

        return $this;
    }

    /**
     * Clear the buttons from the message.
     */
    public function clearButtons(): self
    {
        $this->buttons = [];

        return $this;
    }

    /**
     * Determine if the message has buttons.
     */
    public function hasButtons(): bool
    {
        return ! empty($this->buttons);
    }

    /**
     * Add a poll to the message.
     */
    public function poll(string $question, array $answers, int $duration = 24, bool $multiselect = false): self
    {
        $answers = collect($answers)
            ->map(fn ($value, $key) => is_string($key)
                ? ['emoji' => $key, 'text' => $value]
                : ['text' => $value]
            )->all();

        $this->poll = (new Poll($this->bot->discord()))
            ->setQuestion($question)
            ->setAnswers($answers)
            ->setDuration($duration)
            ->setAllowMultiselect($multiselect);

        return $this;
    }

    /**
     * Clear the poll from the message.
     */
    public function clearPoll(): self
    {
        $this->poll = null;

        return $this;
    }

    /**
     * Determine if the message has a poll.
     */
    public function hasPoll(): bool
    {
        return ! is_null($this->poll);
    }

    /**
     * Add an additional embed to the message.
     */
    public function withEmbed(MessageBuilder|self $builder): self
    {
        if (count($this->embeds) === 10) {
            throw new Exception('Messages cannot exceed 10 embeds.');
        }

        if ($builder instanceof self) {
            $builder = $builder->build();
        }

        $embeds = $builder->getEmbeds();

        if (! $embeds) {
            throw new Exception('Builder must contain at least one embed.');
        }

        $this->embeds[] = $embeds[0];

        return $this;
    }

    /**
     * Add additional embeds to the message.
     */
    public function withEmbeds(array $builders): self
    {
        foreach ($builders as $builder) {
            $this->withEmbed($builder);
        }

        return $this;
    }

    /**
     * Determine if the message has additional embeds.
     */
    public function hasEmbeds(): bool
    {
        return ! empty($this->embeds);
    }

    /**
     * Clear the additional embeds from the message.
     */
    public function clearEmbeds(): self
    {
        $this->embeds = [];

        return $this;
    }

    /**
     * Add a component to the message.
     */
    public function addComponent(mixed $component): self
    {
        $this->components[] = $component;

        return $this;
    }

    /**
     * Add multiple components to the message.
     */
    public function addComponents(array $components): self
    {
        foreach ($components as $component) {
            $this->addComponent($component);
        }

        return $this;
    }

    /**
     * Add components using the Components instance.
     */
    public function withComponents(Components|callable $components): self
    {
        if (is_callable($components)) {
            $instance = Components::make($this->bot)
                ->routePrefix($this->routePrefix);

            $components($instance);

            $components = $instance;
        }

        if ($this->routePrefix) {
            $components->prefixRoutes($this->routePrefix);
        }

        $this->addComponents($components->getComponents());

        return $this;
    }

    /**
     * Determine if the message has components.
     */
    public function hasComponents(): bool
    {
        return ! empty($this->components);
    }

    /**
     * Clear the components from the message.
     */
    public function clearComponents(): self
    {
        $this->components = [];

        return $this;
    }

    /**
     * Set the message flags.
     */
    public function flags(int $flags): self
    {
        $this->flags = $flags;

        return $this;
    }
}
