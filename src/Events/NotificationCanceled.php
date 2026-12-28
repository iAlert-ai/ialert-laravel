<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * A scheduled notification was canceled: notification_id, status, error_code.
 */
final class NotificationCanceled extends WebhookReceived {}
