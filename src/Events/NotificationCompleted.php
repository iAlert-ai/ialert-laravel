<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * Every delivery of a notification has an outcome: notification_id, status, targeted, sent, failed, deferred, completed_at.
 */
final class NotificationCompleted extends WebhookReceived {}
