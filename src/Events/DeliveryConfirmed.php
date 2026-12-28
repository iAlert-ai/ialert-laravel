<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * The SDK on a device confirmed the message: notification_id, device_id, external_user_id, platform, at.
 */
final class DeliveryConfirmed extends WebhookReceived {}
