<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Exceptions;

use InvalidArgumentException;

final class UnknownServerException extends InvalidArgumentException
{
    public static function forKey(string $key): self
    {
        return new self(sprintf("No image server is configured with the server_key '%s'.", $key));
    }

    public static function forNonStringKey(mixed $value): self
    {
        return new self(sprintf(
            'The server query parameter must be a server_key string, %s given.',
            get_debug_type($value)
        ));
    }
}
