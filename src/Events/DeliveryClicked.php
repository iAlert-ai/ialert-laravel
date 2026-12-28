<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * A user tapped the notification: notification_id, device_id, external_user_id, platform, at.
 */
final class DeliveryClicked extends WebhookReceived {}
