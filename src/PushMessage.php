<?php

declare(strict_types=1);

namespace IAlert\Laravel;

use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;

/**
 * A push notification and its audience.
 *
 * @implements Arrayable<string, mixed>
 */
final class PushMessage implements Arrayable
{
    /** @var array<string, mixed> */
    private array $content = [];

    /** @var array<string, mixed>|null */
    private ?array $target = null;

    private ?string $idempotencyKey = null;

    public static function make(?string $title = null, ?string $body = null): self
    {
        $message = new self;

        if ($title !== null) {
            $message->title($title);
        }

        return $body !== null ? $message->body($body) : $message;
    }

    public function title(string $title): self
    {
        return $this->set('title', $title);
    }

    public function body(string $body): self
    {
        return $this->set('body', $body);
    }

    /** An HTTPS image shown in the notification. */
    public function image(string $url): self
    {
        return $this->set('image', $url);
    }

    /** What a tap opens: a web link, or a deep link into the app such as "myshop://orders/42". */
    public function url(string $url): self
    {
        return $this->set('url', $url);
    }

    /**
     * Show the message as a conversation, with the sender's name and photo in place of the app icon.
     * The id groups one sender's messages.
     */
    public function from(string $name, ?string $avatar = null, ?string $id = null): self
    {
        return $this->set('sender', array_filter(
            ['id' => $id, 'name' => $name, 'avatar' => $avatar],
            fn (?string $value): bool => $value !== null,
        ));
    }

    /**
     * Your own payload for the app, up to 3 KB. Without a title and body the push is silent.
     *
     * @param  array<string, mixed>  $data
     */
    public function data(array $data): self
    {
        return $this->set('data', $data);
    }

    /** A sound file shipped in the app, "default" or "none". */
    public function sound(string $sound): self
    {
        return $this->set('sound', $sound);
    }

    public function silent(): self
    {
        return $this->sound('none');
    }

    /** Seconds the message stays worth delivering (at most 28 days). */
    public function ttl(int $seconds): self
    {
        return $this->set('ttl', $seconds);
    }

    /** Replace an earlier notification that has the same id. */
    public function collapse(string $id): self
    {
        return $this->set('collapse_id', $id);
    }

    public function highPriority(): self
    {
        return $this->set('priority', 'high');
    }

    /** For messages that can wait; uses less battery. */
    public function normalPriority(): self
    {
        return $this->set('priority', 'normal');
    }

    /** Send at a later time, at most 30 days ahead. */
    public function scheduleAt(DateTimeInterface $time): self
    {
        return $this->set('scheduled_at', $time->format(DateTimeInterface::ATOM));
    }

    /** Only reach these platforms: "android", "ios", "web". */
    public function onlyOn(string ...$platforms): self
    {
        return $this->set('platforms', array_values($platforms));
    }

    public function toEveryone(): self
    {
        $this->target = ['type' => 'all'];

        return $this;
    }

    /**
     * Every device of these users, by the ids your apps register them with (at most 2,000).
     *
     * @param  int|string|iterable<int|string>  $userIds
     */
    public function toUsers(int|string|iterable $userIds): self
    {
        $this->target = ['type' => 'external_user_ids', 'external_user_ids' => self::ids($userIds)];

        return $this;
    }

    /**
     * @param  string|iterable<string>  $deviceIds
     */
    public function toDevices(string|iterable $deviceIds): self
    {
        $this->target = ['type' => 'devices', 'device_ids' => self::ids($deviceIds)];

        return $this;
    }

    /**
     * Devices that have all of these tags.
     *
     * @param  array<string, string|int|float|bool>  $tags
     */
    public function toTags(array $tags): self
    {
        if ($tags === []) {
            throw new InvalidArgumentException('Name at least one tag, or use toEveryone() to reach all subscribers.');
        }

        $this->target = ['type' => 'tags', 'tags' => $tags];

        return $this;
    }

    /**
     * Sending twice with the same key delivers once. A random key is used when you set none,
     * which only covers retries of the same request.
     */
    public function idempotencyKey(string $key): self
    {
        $this->idempotencyKey = $key;

        return $this;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function hasTarget(): bool
    {
        return $this->target !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->target === null ? $this->content : [...$this->content, 'target' => $this->target];
    }

    private function set(string $key, mixed $value): self
    {
        $this->content[$key] = $value;

        return $this;
    }

    /**
     * @param  int|string|iterable<int|string>  $ids
     * @return list<string>
     */
    private static function ids(int|string|iterable $ids): array
    {
        $list = [];

        foreach (is_iterable($ids) ? $ids : [$ids] as $id) {
            if (trim((string) $id) === '') {
                throw new InvalidArgumentException('A recipient id is empty.');
            }

            $list[] = (string) $id;
        }

        if ($list === []) {
            throw new InvalidArgumentException('The message has no recipients.');
        }

        return array_values(array_unique($list));
    }
}
