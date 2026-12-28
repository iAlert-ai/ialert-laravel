<?php

declare(strict_types=1);

namespace IAlert\Laravel\Http;

use IAlert\Laravel\Events\AuthRequestResponded;
use IAlert\Laravel\Events\DeliveryClicked;
use IAlert\Laravel\Events\DeliveryConfirmed;
use IAlert\Laravel\Events\DeviceUnsubscribed;
use IAlert\Laravel\Events\NotificationCanceled;
use IAlert\Laravel\Events\NotificationCompleted;
use IAlert\Laravel\Events\WebhookReceived;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class WebhookController
{
    /** iAlert stops retrying an event after about three hours. */
    private const REMEMBER_SECONDS = 86_400;

    private const EVENTS = [
        'notification.completed' => NotificationCompleted::class,
        'notification.canceled' => NotificationCanceled::class,
        'delivery.delivered' => DeliveryConfirmed::class,
        'delivery.clicked' => DeliveryClicked::class,
        'auth_request.responded' => AuthRequestResponded::class,
        'device.unsubscribed' => DeviceUnsubscribed::class,
    ];

    public function __invoke(Request $request, Dispatcher $events, Cache $cache): JsonResponse
    {
        $id = $request->json('id');
        $type = $request->json('type');

        if (! is_string($id) || $id === '' || ! is_string($type)) {
            return new JsonResponse(['message' => 'Not an iAlert event.'], 422);
        }

        $key = 'ialert:webhook:'.hash('sha256', $id);

        // The same event may arrive twice, for example when our answer was lost.
        if (! $cache->add($key, true, self::REMEMBER_SECONDS)) {
            return new JsonResponse(['ok' => true, 'duplicate' => true]);
        }

        $class = self::EVENTS[$type] ?? WebhookReceived::class;

        try {
            $events->dispatch(new $class($id, $type, (array) $request->json('data', []), $request->json('created_at')));
        } catch (Throwable $error) {
            // A listener failed: forget the event so that iAlert's next attempt is processed.
            $cache->forget($key);

            throw $error;
        }

        return new JsonResponse(['ok' => true]);
    }
}
