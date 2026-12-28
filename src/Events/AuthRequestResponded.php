<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

/**
 * A user answered a login approval: auth_request_id, status, external_user_id, device_id, responded_at.
 */
final class AuthRequestResponded extends WebhookReceived
{
    public function isApproved(): bool
    {
        return $this->get('status') === 'approved';
    }
}
