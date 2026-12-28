<?php

declare(strict_types=1);

namespace IAlert\Laravel\Channels;

use IAlert\Laravel\Data\SentNotification;
use IAlert\Laravel\Facades\IAlert;
use IAlert\Laravel\PushMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use LogicException;

/**
 * Sends Laravel notifications whose via() lists "ialert" and that have a toIAlert() method.
 */
final class IAlertChannel
{
    public function send(object $notifiable, Notification $notification): ?SentNotification
    {
        if (! method_exists($notification, 'toIAlert')) {
            throw new LogicException($notification::class.' needs a toIAlert() method.');
        }

        $message = $notification->toIAlert($notifiable);

        if (is_string($message)) {
            $message = PushMessage::make($message);
        }

        // Null is how a notification says that this user should not get a push.
        if ($message === null) {
            return null;
        }

        if (! $message->hasTarget()) {
            $recipient = $this->recipient($notifiable, $notification);

            if (blank($recipient)) {
                return null;
            }

            $message->toUsers($recipient);
        }

        // Laravel keeps the notification's id when a queued job is tried again, so a retry is not a second push.
        if ($message->getIdempotencyKey() === null && filled($notification->id)) {
            $message->idempotencyKey(hash('sha256', $notification->id.'|'.json_encode($message->toArray()['target'])));
        }

        return IAlert::send($message);
    }

    private function recipient(object $notifiable, Notification $notification): mixed
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return $notifiable->routeNotificationFor('ialert');
        }

        if (method_exists($notifiable, 'routeNotificationForIAlert')) {
            return $notifiable->routeNotificationForIAlert($notification);
        }

        return $notifiable instanceof Model ? $notifiable->getKey() : null;
    }
}
