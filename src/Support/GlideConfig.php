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
        return self::nullableString('base_url', config('glideinabox.base_url')) ?? '';
    }

    public static function signatureKey(): ?string
    {
        return self::nullableString('signature_key', config('glideinabox.signature_key'));
    }

    public static function sourcePath(): string
    {
        return self::nullableString('source', config('glideinabox.source')) ?? public_path('storage');
    }

    public static function watermarks(): FilesystemAdapter|string|null
    {
        $value = config('glideinabox.watermarks');

        if ($value instanceof FilesystemAdapter) {
            return $value;
        }

        return self::nullableString('watermarks', $value);
    }

    private static function nullableString(string $key, mixed $value): ?string
    {
        if ($value === null || is_string($value)) {
            return $value;
        }

        // Ints and floats worked at the old call sites through PHP's scalar coercion, so they keep working.
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw new InvalidArgumentException(sprintf(
            'Config value glideinabox.%s must be a string, %s given.',
            $key,
            get_debug_type($value)
        ));
    }
}
