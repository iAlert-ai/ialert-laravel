<?php

declare(strict_types=1);

namespace IAlert\Laravel;

use IAlert\Laravel\Data\Device;
use IAlert\Laravel\Data\LiveActivityBroadcast;
use IAlert\Laravel\Data\LiveActivityChannel;
use IAlert\Laravel\Data\LoginApproval;
use IAlert\Laravel\Data\SentNotification;
use IAlert\Laravel\Exceptions\IAlertException;
use IAlert\Laravel\Exceptions\MissingConfiguration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SensitiveParameter;

class Client
{
    public const VERSION = '1.0.0';

    public function __construct(
        private readonly Factory $http,
        #[SensitiveParameter]
        private readonly ?string $secretKey,
        private readonly string $baseUrl = 'https://api.ialert.ir/api/v1',
        private readonly int $timeout = 10,
        private readonly int $retries = 2,
        #[SensitiveParameter]
        private readonly ?string $identitySecret = null,
        private readonly ?string $publicKey = null,
    ) {}

    /**
     * Hand a notification to iAlert. The answer means it was accepted for sending, not that it arrived.
     *
     * @throws IAlertException
     */
    public function send(PushMessage $message): SentNotification
    {
        if (! $message->hasTarget()) {
            throw new InvalidArgumentException('Choose who receives the message: toUsers(), toTags(), toDevices() or toEveryone().');
        }

        $key = $message->getIdempotencyKey() ?? (string) Str::uuid();

        return new SentNotification($this->data($this->request('POST', 'notifications', $message->toArray(), ['Idempotency-Key' => $key])));
    }

    public function notification(string $id): SentNotification
    {
        return new SentNotification($this->data($this->request('GET', $this->path('notifications', $id))));
    }

    /** Cancel a scheduled notification that has not gone out yet. */
    public function cancel(string $id): SentNotification
    {
        return new SentNotification($this->data($this->request('DELETE', $this->path('notifications', $id))));
    }

    /**
     * Every matching device, newest first; pages are fetched while you iterate.
     *
     * @return LazyCollection<int, Device>
     */
    public function devices(?string $userId = null, ?string $platform = null, ?bool $subscribed = null): LazyCollection
    {
        $query = array_filter([
            'external_user_id' => $userId,
            'platform' => $platform,
            'subscribed' => $subscribed === null ? null : (int) $subscribed,
            'per_page' => 100,
        ], fn (mixed $value): bool => $value !== null);

        return LazyCollection::make(function () use ($query) {
            $cursor = null;

            do {
                $page = $this->request('GET', 'devices', [...$query, ...($cursor !== null ? ['cursor' => $cursor] : [])])->json();

                foreach ($page['data'] ?? [] as $device) {
                    yield new Device($device);
                }

                $cursor = $page['meta']['next_cursor'] ?? null;
            } while ($cursor !== null);
        });
    }

    public function device(string $id): Device
    {
        return new Device($this->data($this->request('GET', $this->path('devices', $id))));
    }

    /**
     * Change tags (merged; null removes one) or other fields of a device.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateDevice(string $id, array $attributes): Device
    {
        return new Device($this->data($this->request('PATCH', $this->path('devices', $id), $attributes)));
    }

    /** Delete a device and its data for good. */
    public function deleteDevice(string $id): void
    {
        $this->request('DELETE', $this->path('devices', $id));
    }

    /**
     * Ask a user to approve a sign-in on their phone.
     *
     * @param  array<string, string>  $context  Shown to the user, such as the IP address, city and browser.
     */
    public function requestLoginApproval(
        int|string $userId,
        array $context = [],
        bool $numberMatching = true,
        int $ttl = 120,
        ?string $title = null,
        ?string $body = null,
    ): LoginApproval {
        // Not repeated on failure: each request rings the user's phone.
        $answer = $this->request('POST', 'auth-requests', array_filter([
            'external_user_id' => (string) $userId,
            'context' => $context === [] ? null : $context,
            'number_matching' => $numberMatching,
            'ttl' => $ttl,
            'title' => $title,
            'body' => $body,
        ], fn (mixed $value): bool => $value !== null), retries: 0)->json();

        return new LoginApproval([...(array) ($answer['data'] ?? []), 'code' => $answer['code'] ?? null]);
    }

    public function loginApproval(string $id): LoginApproval
    {
        return new LoginApproval($this->data($this->request('GET', $this->path('auth-requests', $id))));
    }

    public function createLiveActivityChannel(string $name, string $storagePolicy = 'most_recent'): LiveActivityChannel
    {
        return new LiveActivityChannel($this->data($this->request(
            'POST',
            'live-activity-channels',
            ['name' => $name, 'storage_policy' => $storagePolicy],
            retries: 0,
        )));
    }

    public function deleteLiveActivityChannel(string $id): void
    {
        $this->request('DELETE', $this->path('live-activity-channels', $id));
    }

    /**
     * Update a live card on every device of a channel.
     *
     * @param  array<string, mixed>  $state  Exactly what the app's ContentState decodes.
     * @param  array<string, mixed>  $options  alert, ttl, priority, stale_date, relevance_score, scheduled_at
     */
    public function updateLiveActivity(string $channelId, array $state, array $options = []): LiveActivityBroadcast
    {
        return $this->broadcast($channelId, 'update', $state, $options);
    }

    /**
     * Show the final state and end the live card.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $options
     */
    public function endLiveActivity(string $channelId, array $state, array $options = []): LiveActivityBroadcast
    {
        return $this->broadcast($channelId, 'end', $state, $options);
    }

    /**
     * The app this key belongs to; useful to check the configuration.
     *
     * @return array{public_id: string, name: string}
     */
    public function app(): array
    {
        /** @var array{public_id: string, name: string} */
        return $this->data($this->request('GET', 'app'));
    }

    /**
     * Proof that a user id comes from your server. Pass it to the SDK together with the id.
     */
    public function identityHash(int|string $userId): string
    {
        if (blank($this->identitySecret)) {
            throw MissingConfiguration::key("the app's identity secret", 'IALERT_IDENTITY_SECRET');
        }

        return hash_hmac('sha256', (string) $userId, $this->identitySecret);
    }

    /**
     * What a page needs to start the web SDK, safe to print: IAlert.init(@json(IAlert::webConfig(auth()->id()))).
     * Without a user the browser is unlinked from whoever was signed in before.
     *
     * @return array{publicKey: string, externalUserId: string|null, externalUserHash?: string}
     */
    public function webConfig(int|string|null $userId = null): array
    {
        if (blank($this->publicKey)) {
            throw MissingConfiguration::key('a public key', 'IALERT_PUBLIC_KEY');
        }

        if (! str_starts_with($this->publicKey, 'ia_pk_')) {
            throw new MissingConfiguration('IALERT_PUBLIC_KEY must be a public key (ia_pk_…). A secret key would be visible to every visitor.');
        }

        return [
            'publicKey' => $this->publicKey,
            'externalUserId' => $userId === null ? null : (string) $userId,
            ...($userId === null || blank($this->identitySecret) ? [] : ['externalUserHash' => $this->identityHash($userId)]),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $options
     */
    private function broadcast(string $channelId, string $event, array $state, array $options): LiveActivityBroadcast
    {
        return new LiveActivityBroadcast($this->data($this->request(
            'POST',
            $this->path('live-activity-channels', $channelId).'/broadcasts',
            [...$options, 'event' => $event, 'content_state' => $state],
            retries: 0,
        )));
    }

    private function path(string $resource, string $id): string
    {
        if (trim($id) === '') {
            throw new InvalidArgumentException('The id is empty.');
        }

        return $resource.'/'.rawurlencode($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Response $response): array
    {
        return (array) $response->json('data', []);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     *
     * @throws IAlertException
     */
    protected function request(string $method, string $path, array $payload = [], array $headers = [], ?int $retries = null): Response
    {
        if (blank($this->secretKey)) {
            throw MissingConfiguration::key('a secret key', 'IALERT_SECRET_KEY');
        }

        try {
            $response = $this->http
                ->baseUrl($this->baseUrl)
                ->withToken($this->secretKey)
                ->withHeaders($headers)
                ->withUserAgent('ialert-laravel/'.self::VERSION)
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                ->connectTimeout(min($this->timeout, 5))
                ->withoutRedirecting()
                ->retry(
                    1 + ($retries ?? $this->retries),
                    $this->pause(...),
                    fn (\Throwable $error): bool => $error instanceof ConnectionException
                        || ($error instanceof RequestException && ($error->response->status() === 429 || $error->response->serverError())),
                    throw: false,
                )
                ->send($method, $path, $payload === [] ? [] : [$method === 'GET' ? 'query' : 'json' => $payload]);
        } catch (ConnectionException $error) {
            throw new IAlertException('iAlert could not be reached: '.$error->getMessage(), 'connection_failed', previous: $error);
        }

        if (! $response->successful()) {
            throw new IAlertException(
                (string) ($response->json('message') ?? "iAlert answered with HTTP {$response->status()}."),
                (string) ($response->json('code') ?? 'http_error'),
                $response->status(),
                (array) $response->json('errors', []),
            );
        }

        return $response;
    }

    /**
     * Milliseconds before the next attempt: what the server asks for (at most 10 seconds), else 0.5 s, 1 s, 2 s …
     */
    private function pause(int $attempt, ?\Throwable $error = null): int
    {
        $retryAfter = $error instanceof RequestException ? $error->response->header('Retry-After') : '';

        return is_numeric($retryAfter)
            ? min(10_000, max(0, (int) $retryAfter) * 1000)
            : 500 * 2 ** ($attempt - 1);
    }
}
