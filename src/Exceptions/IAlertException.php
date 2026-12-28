<?php

declare(strict_types=1);

namespace IAlert\Laravel\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Something kept a request from succeeding. $errorCode is stable (see the API reference); the message is for people.
 */
final class IAlertException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors  Messages per field of a refused request.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 0,
        public readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** The same request may succeed later: no connection, a rate limit or a server error. */
    public function isRetryable(): bool
    {
        return $this->status === 0 || $this->status === 429 || $this->status >= 500;
    }

    /** The monthly quota is used up and the balance is too low. */
    public function isQuotaExceeded(): bool
    {
        return $this->errorCode === 'quota_exceeded';
    }

    /**
     * @return array{error_code: string, status: int, errors: array<string, list<string>>}
     */
    public function context(): array
    {
        return ['error_code' => $this->errorCode, 'status' => $this->status, 'errors' => $this->errors];
    }
}
