<?php

declare(strict_types=1);

namespace IAlert\Laravel\Events;

use Illuminate\Support\Arr;

/**
 * A verified webhook. Types this version has no class for arrive as this one.
 */
class WebhookReceived
{
    /**
     * @param  array<string, mixed>  $data
     */
    final public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly array $data,
        public readonly ?string $createdAt = null,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->data, $key, $default);
    }
}
