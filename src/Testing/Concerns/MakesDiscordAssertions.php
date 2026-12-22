<?php

namespace Laracord\Testing\Concerns;

use Closure;
use Discord\Parts\Channel\Message;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert as PHPUnit;

trait MakesDiscordAssertions
{
    /**
     * Assert that a matching message was sent.
     */
    public function assertMessageSent(string|Closure|null $message = null, ?bool $ephemeral = null): static
    {
        PHPUnit::assertNotEmpty(
            $this->findMessages($message, $ephemeral),
            $this->describeMessages($message, 'was not sent')
        );

        return $this;
    }

    /**
     * Assert that a matching message was not sent.
     */
    public function assertMessageNotSent(string|Closure $message): static
    {
        PHPUnit::assertEmpty(
            $this->findMessages($message),
            $this->describeMessages($message, 'was sent')
        );

        return $this;
    }

    /**
     * Assert that a message was edited to match.
     */
    public function assertMessageEdited(string|Closure|null $message = null): static
    {
        PHPUnit::assertNotEmpty(
            $this->findMessages($message, edited: true),
            $this->describeMessages($message, 'was not edited', edited: true)
        );

        return $this;
    }

    /**
     * Assert the number of messages that were sent.
     */
    public function assertMessageCount(int $count): static
    {
        PHPUnit::assertCount($count, $this->findMessages());

        return $this;
    }

    /**
     * Assert that nothing was sent.
     */
    public function assertNothingSent(): static
    {
        PHPUnit::assertEmpty(
            $this->driver()->messages(),
            $this->describeMessages(null, 'was sent')
        );

        PHPUnit::assertEmpty($this->getModals(), 'A modal was shown.');

        return $this;
    }

    /**
     * Assert that a matching modal was shown.
     */
    public function assertModalShown(string|Closure|null $modal = null): static
    {
        $modals = $this->getModals()->filter(match (true) {
            is_string($modal) => fn (array $shown) => $shown['title'] === $modal,
            default => $modal ?? fn () => true,
        });

        PHPUnit::assertNotEmpty($modals, 'The expected modal was not shown.');

        return $this;
    }

    /**
     * Assert that the given choices were suggested.
     */
    public function assertSuggested(array $choices): static
    {
        $suggested = $this->getResponses(Interaction::RESPONSE_TYPE_APPLICATION_COMMAND_AUTOCOMPLETE_RESULT)->last()['choices'] ?? [];

        PHPUnit::assertSame($choices, array_is_list($choices)
            ? array_column($suggested, 'value')
            : array_column($suggested, 'value', 'name')
        );

        return $this;
    }

    /**
     * Assert that a matching request was sent to Discord.
     */
    public function assertRequestSent(string $request, ?Closure $callback = null): static
    {
        $requests = $this->driver()->requests($request)->filter(
            fn (array $sent) => ! $callback || $callback($sent['data'])
        );

        PHPUnit::assertNotEmpty($requests, "The expected [{$request}] request was not sent.");

        return $this;
    }

    /**
     * Assert that a matching request was not sent to Discord.
     */
    public function assertRequestNotSent(string $request): static
    {
        PHPUnit::assertEmpty($this->driver()->requests($request), "The unexpected [{$request}] request was sent.");

        return $this;
    }

    /**
     * Find the matching messages.
     */
    protected function findMessages(string|Closure|null $message = null, ?bool $ephemeral = null, bool $edited = false): Collection
    {
        return $this->driver()->messages()
            ->where('edited', $edited)
            ->filter(fn (array $sent) => is_null($ephemeral) || $ephemeral === (bool) (($sent['flags'] ?? 0) & Message::FLAG_EPHEMERAL))
            ->filter(match (true) {
                is_string($message) => fn (array $sent) => Str::contains($this->getMessageText($sent), $message),
                default => $message ?? fn () => true,
            })
            ->values();
    }

    /**
     * Describe the messages for a failed assertion.
     */
    protected function describeMessages(string|Closure|null $message, string $failure, bool $edited = false): string
    {
        $sent = $this->findMessages(edited: $edited)
            ->map($this->getMessageText(...))
            ->map(fn (string $text) => '- '.Str::replace("\n", "\n  ", $text));

        return collect([
            is_string($message) ? "The [{$message}] message {$failure}." : "A matching message {$failure}.",
            $sent->isEmpty() ? null : 'The following messages were '.($edited ? 'edited' : 'sent').':',
            ...$sent,
        ])->filter()->implode("\n");
    }

    /**
     * Retrieve the text of a message.
     */
    protected function getMessageText(array $message): string
    {
        return collect(Arr::dot(Arr::only($message, ['content', 'embeds', 'components', 'poll'])))
            ->reject(fn (mixed $value, string $key) => blank($value) || Str::contains($key, ['.emoji.', '.options.']))
            ->filter(fn (mixed $value, string $key) => in_array(Str::afterLast($key, '.'), [
                'content',
                'description',
                'label',
                'name',
                'placeholder',
                'text',
                'title',
                'value',
            ]))
            ->implode("\n");
    }

    /**
     * Retrieve the modals that were shown.
     */
    protected function getModals(): Collection
    {
        return $this->getResponses(Interaction::RESPONSE_TYPE_MODAL);
    }

    /**
     * Retrieve the interaction responses of the given type.
     */
    protected function getResponses(int $type): Collection
    {
        return $this->driver()->requests('POST interactions/*')
            ->where('data.type', $type)
            ->pluck('data.data');
    }
}
