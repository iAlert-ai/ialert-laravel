<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

final class Device extends Resource
{
    public function platform(): string
    {
        return (string) $this->get('platform');
    }

    public function userId(): ?string
    {
        $id = $this->get('external_user_id');

        return $id === null ? null : (string) $id;
    }

    public function isSubscribed(): bool
    {
        return (bool) $this->get('subscribed');
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    public function tags(): array
    {
        return (array) $this->get('tags', []);
    }
}
