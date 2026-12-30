<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Exceptions;

use InvalidArgumentException;

final class UnknownServerException extends InvalidArgumentException
{
    private const int MAX_KEY_BYTES = 64;

    public static function forKey(string $key): self
    {
        return new self(sprintf("No image server is configured with the server_key '%s'.", self::loggable($key)));
    }

    public static function forNonStringKey(mixed $value): self
    {
        return new self(sprintf(
            'The server query parameter must be a server_key string, %s given.',
            get_debug_type($value)
        ));
    }

    /**
     * The key can come from a request's URL and the message can go to a log, where a line break in it would start a line
     * the visitor wrote.
     */
    private static function loggable(string $key): string
    {
        $shown = strlen($key) > self::MAX_KEY_BYTES ? substr($key, 0, self::MAX_KEY_BYTES) . '...' : $key;

        return addcslashes($shown, "\0..\37\177..\377");
    }
}
