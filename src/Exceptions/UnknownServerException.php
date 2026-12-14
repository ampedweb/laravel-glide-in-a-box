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
}
