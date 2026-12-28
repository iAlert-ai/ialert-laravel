<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

final class SentNotification extends Resource
{
    /** scheduled, queued, processing, completed or canceled. */
    public function status(): string
    {
        return (string) $this->get('status');
    }

    /** Every delivery has an outcome. It does not say that every device received the message. */
    public function isCompleted(): bool
    {
        return $this->status() === 'completed';
    }

    public function isCanceled(): bool
    {
        return $this->status() === 'canceled';
    }

    public function targeted(): int
    {
        return (int) $this->get('stats.targeted', 0);
    }

    /**
     * Deliveries by the furthest stage there is evidence for: queued, sending, deferred, inbox,
     * sent, accepted, delivered, read, clicked, failed.
     *
     * @return array<string, int>
     */
    public function stages(): array
    {
        return array_map(intval(...), (array) $this->get('stats.stages', []));
    }

    /** Devices that confirmed the message. "accepted" is only the provider's word, so it is not counted. */
    public function delivered(): int
    {
        $stages = $this->stages();

        return ($stages['delivered'] ?? 0) + ($stages['read'] ?? 0) + ($stages['clicked'] ?? 0);
    }
}
