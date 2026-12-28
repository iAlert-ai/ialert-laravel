<?php

declare(strict_types=1);

namespace IAlert\Laravel\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * An object the API answered. get() reads any field by its documented name, also ones added later.
 *
 * @implements Arrayable<string, mixed>
 */
abstract class Resource implements Arrayable
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    final public function __construct(protected readonly array $attributes) {}

    public function id(): string
    {
        return (string) $this->get('id');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->attributes, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }
}
