<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * A device stopped receiving pushes: device_id, external_user_id, platform, reason, at.
 */
final class DeviceUnsubscribed extends WebhookReceived {}
