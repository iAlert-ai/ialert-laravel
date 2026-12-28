<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

final class LiveActivityChannel extends Resource
{
    /** The channel your iOS app passes to ActivityKit; null for an Android-only channel. */
    public function channelId(): ?string
    {
        $id = $this->get('channel_id');

        return $id === null ? null : (string) $id;
    }
}
