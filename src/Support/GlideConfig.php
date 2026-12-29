<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Support;

use InvalidArgumentException;
use League\Flysystem\FilesystemAdapter;

/**
 * Typed reads of the glideinabox config, so each call site gets the type it needs without its own checks.
 */
final class GlideConfig
{
    /**
     * Without the slashes around it: each place that uses it adds the ones it needs.
     */
    public static function baseUrl(): string
    {
        return trim(self::nullableString('glideinabox.base_url', config('glideinabox.base_url')) ?? '', '/');
    }

    /**
     * @param string $configPath The full config path named in the exception, for example glideinabox.source.
     */
    public static function watermarksValue(string $configPath, mixed $value): FilesystemAdapter|string|null
    {
        if ($value instanceof FilesystemAdapter) {
            return $value;
        }

        return self::nullableString($configPath, $value);
    }

    /**
     * Only null turns signing off. An empty key would sign URLs with nothing secret, so it is refused.
     *
     * @param string $configPath The full config path named in the exception.
     */
    public static function signatureKeyValue(string $configPath, mixed $value): ?string
    {
        $key = self::nullableString($configPath, $value);

        if ($key === '') {
            throw new InvalidArgumentException(sprintf(
                'Config value %s must not be an empty string. Use null to turn signing off.',
                $configPath
            ));
        }

        return $key;
    }

    /**
     * @param string $configPath The full config path named in the exception, for example glideinabox.source.
     */
    public static function nullableString(string $configPath, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // PHP's coercion made every scalar work at the old call sites (false to '', true to '1'), so it still does.
        if (is_scalar($value)) {
            return (string) $value;
        }

        throw new InvalidArgumentException(sprintf(
            'Config value %s must be a string, %s given.',
            $configPath,
            get_debug_type($value)
        ));
    }
}
