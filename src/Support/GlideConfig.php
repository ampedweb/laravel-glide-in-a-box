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
    public static function baseUrl(): string
    {
        return self::nullableString('glideinabox.base_url', config('glideinabox.base_url')) ?? '';
    }

    public static function signatureKey(): ?string
    {
        return self::nullableString('glideinabox.signature_key', config('glideinabox.signature_key'));
    }

    public static function sourcePath(): string
    {
        return self::nullableString('glideinabox.source', config('glideinabox.source')) ?? public_path('storage');
    }

    public static function watermarks(): FilesystemAdapter|string|null
    {
        return self::watermarksValue('glideinabox.watermarks', config('glideinabox.watermarks'));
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
