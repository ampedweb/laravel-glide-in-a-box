<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Support;

use InvalidArgumentException;

/**
 * The name of an image server. It is also a folder in the cache path, so it is limited to characters that cannot
 * leave the cache prefix.
 */
final readonly class ServerKey
{
    private function __construct(public string $value)
    {
    }

    /**
     * @param string $configPath The full config path named in the exception.
     */
    public static function fromConfig(string $configPath, mixed $value): self
    {
        if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf(
                "Config value %s must contain only letters, digits, '-' and '_', %s given.",
                $configPath,
                is_string($value) ? "'" . $value . "'" : get_debug_type($value)
            ));
        }

        if ($value === '0') {
            throw new InvalidArgumentException(sprintf(
                "Config value %s must not be '0': Glide takes it for an empty cache prefix.",
                $configPath
            ));
        }

        return new self($value);
    }
}
