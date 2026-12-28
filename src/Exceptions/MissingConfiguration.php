<?php

declare(strict_types=1);

namespace IAlert\Laravel\Exceptions;

use LogicException;

final class MissingConfiguration extends LogicException
{
    public static function key(string $name, string $variable): self
    {
        return new self("iAlert needs {$name}. Set {$variable} in your .env file.");
    }
}
