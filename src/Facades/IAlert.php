<?php

declare(strict_types=1);

namespace IAlert\Laravel\Facades;

use IAlert\Laravel\Client;
use IAlert\Laravel\Testing\FakeClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \IAlert\Laravel\Data\SentNotification send(\IAlert\Laravel\PushMessage $message)
 * @method static \IAlert\Laravel\Data\SentNotification notification(string $id)
 * @method static \IAlert\Laravel\Data\SentNotification cancel(string $id)
 * @method static \Illuminate\Support\LazyCollection<int, \IAlert\Laravel\Data\Device> devices(?string $userId = null, ?string $platform = null, ?bool $subscribed = null)
 * @method static \IAlert\Laravel\Data\Device device(string $id)
 * @method static \IAlert\Laravel\Data\Device updateDevice(string $id, array<string, mixed> $attributes)
 * @method static void deleteDevice(string $id)
 * @method static \IAlert\Laravel\Data\LoginApproval requestLoginApproval(int|string $userId, array<string, string> $context = [], bool $numberMatching = true, int $ttl = 120, ?string $title = null, ?string $body = null)
 * @method static \IAlert\Laravel\Data\LoginApproval loginApproval(string $id)
 * @method static \IAlert\Laravel\Data\LiveActivityChannel createLiveActivityChannel(string $name, string $storagePolicy = 'most_recent')
 * @method static void deleteLiveActivityChannel(string $id)
 * @method static \IAlert\Laravel\Data\LiveActivityBroadcast updateLiveActivity(string $channelId, array<string, mixed> $state, array<string, mixed> $options = [])
 * @method static \IAlert\Laravel\Data\LiveActivityBroadcast endLiveActivity(string $channelId, array<string, mixed> $state, array<string, mixed> $options = [])
 * @method static array{public_id: string, name: string} app()
 * @method static string identityHash(int|string $userId)
 * @method static array{publicKey: string, externalUserId: string|null, externalUserHash?: string} webConfig(int|string|null $userId = null)
 *
 * @see Client
 */
final class IAlert extends Facade
{
    /**
     * Record messages instead of sending them, for your tests.
     */
    public static function fake(): FakeClient
    {
        self::swap($fake = new FakeClient);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
