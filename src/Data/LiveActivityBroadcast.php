<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

final class LiveActivityBroadcast extends Resource
{
    /** scheduled, sending, sent, failed or canceled. */
    public function status(): string
    {
        return (string) $this->get('status');
    }
}
