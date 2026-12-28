<?php

declare(strict_types=1);

namespace IAlert\Laravel\Testing;

use Closure;
use IAlert\Laravel\Client;
use IAlert\Laravel\Data\SentNotification;
use IAlert\Laravel\PushMessage;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * Records sends. Any other API call fails the test, so nothing leaves your machine unnoticed.
 */
final class FakeClient extends Client
{
    /** @var list<PushMessage> */
    private array $sent = [];

    public function __construct()
    {
        parent::__construct(new Factory, 'ia_sk_fake', identitySecret: 'fake', publicKey: 'ia_pk_fake');
    }

    public function send(PushMessage $message): SentNotification
    {
        if (! $message->hasTarget()) {
            throw new InvalidArgumentException('Choose who receives the message: toUsers(), toTags(), toDevices() or toEveryone().');
        }

        $this->sent[] = $message;

        return new SentNotification(['id' => strtolower((string) Str::ulid()), 'status' => 'queued', ...$message->toArray()]);
    }

    /**
     * @return list<PushMessage>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * @param  (Closure(array<string, mixed>, PushMessage): bool)|null  $matches
     */
    public function assertSent(?Closure $matches = null): void
    {
        Assert::assertNotEmpty($this->matching($matches), 'The expected iAlert message was not sent.');
    }

    /**
     * @param  Closure(array<string, mixed>, PushMessage): bool  $matches
     */
    public function assertNotSent(Closure $matches): void
    {
        Assert::assertEmpty($this->matching($matches), 'An unexpected iAlert message was sent.');
    }

    public function assertSentTo(int|string $userId): void
    {
        $this->assertSent(fn (array $message): bool => in_array((string) $userId, $message['target']['external_user_ids'] ?? [], true));
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->sent);
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    protected function request(string $method, string $path, array $payload = [], array $headers = [], ?int $retries = null): Response
    {
        throw new LogicException("IAlert::fake() only covers send(); the test called {$method} {$path}. Mock that call.");
    }

    /**
     * @param  (Closure(array<string, mixed>, PushMessage): bool)|null  $matches
     * @return array<int, PushMessage>
     */
    private function matching(?Closure $matches): array
    {
        return array_filter($this->sent, fn (PushMessage $message): bool => $matches === null || $matches($message->toArray(), $message));
    }
}
