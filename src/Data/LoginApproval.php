<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

/**
 * A sign-in that a user approves or denies on their phone.
 */
final class LoginApproval extends Resource
{
    /** pending, approved, denied or expired. */
    public function status(): string
    {
        return (string) $this->get('status');
    }

    public function isPending(): bool
    {
        return $this->status() === 'pending';
    }

    /** Only an explicit approval counts; pending, denied and expired requests do not. */
    public function isApproved(): bool
    {
        return $this->status() === 'approved';
    }

    /** The user the request was made for. Compare it with the user who is signing in. */
    public function userId(): string
    {
        return (string) $this->get('external_user_id');
    }

    /** The number to show on the login page. Only in the answer to the request itself. */
    public function code(): ?string
    {
        $code = $this->get('code');

        return $code === null ? null : (string) $code;
    }
}
