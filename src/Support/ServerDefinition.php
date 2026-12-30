<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Support;

use InvalidArgumentException;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemException;
use League\Flysystem\WhitespacePathNormalizer;

/**
 * One image server's settings, read from a glideinabox config entry.
 */
final readonly class ServerDefinition
{
    /**
     * Options handed to Glide's ServerFactory as they are, unchecked.
     */
    private const array PASS_THROUGH_OPTIONS = [
        'defaults' => [],
        'presets' => [],
        'driver' => 'gd',
        'group_cache_in_folders' => true,
        'max_image_size' => null,
    ];

    /**
     * Settings read by name in fromArray(), as opposed to the options passed through to Glide.
     */
    private const array OWN_SETTINGS = [
        'server_key',
        'is_default',
        'signature_key',
        'source',
        'watermarks',
        'watermarks_path_prefix',
        'cache_path_prefix',
    ];

    /**
     * @param array<string, mixed> $glideOptions
     */
    private function __construct(
        public ServerKey $key,
        public bool $isDefault,
        public ?string $signatureKey,
        public string $source,
        public FilesystemAdapter|string|null $watermarks,
        public mixed $watermarksPathPrefix,
        private ?string $configuredCachePathPrefix,
        private array $glideOptions,
    ) {
    }

    /**
     * @param array<mixed> $config      One server's settings, with its server_key and is_default.
     * @param string       $configPath  Where those settings live, for error messages: glideinabox.servers.0.
     */
    public static function fromArray(array $config, string $configPath): self
    {
        self::rejectUnknownSettings($config, $configPath);

        $glideOptions = [];
        foreach (self::PASS_THROUGH_OPTIONS as $option => $default) {
            $glideOptions[$option] = array_key_exists($option, $config) ? $config[$option] : $default;
        }

        return new self(
            key: ServerKey::fromConfig($configPath . '.server_key', $config['server_key'] ?? null),
            isDefault: ($config['is_default'] ?? false) === true,
            signatureKey: GlideConfig::signatureKeyValue(
                $configPath . '.signature_key',
                $config['signature_key'] ?? null
            ),
            source: GlideConfig::nullableString($configPath . '.source', $config['source'] ?? null)
                ?? public_path('storage'),
            watermarks: GlideConfig::watermarksValue($configPath . '.watermarks', $config['watermarks'] ?? null),
            watermarksPathPrefix: array_key_exists('watermarks_path_prefix', $config)
                ? $config['watermarks_path_prefix']
                : '.watermarks',
            configuredCachePathPrefix: array_key_exists('cache_path_prefix', $config)
                ? GlideConfig::nullableString($configPath . '.cache_path_prefix', $config['cache_path_prefix'])
                : '.cache',
            glideOptions: $glideOptions,
        );
    }

    /**
     * Ignoring a misspelt setting would leave, for example, signing off unnoticed. A base_url is let through because
     * every server gets the shared one, so it changes nothing.
     *
     * @param array<mixed> $config
     */
    private static function rejectUnknownSettings(array $config, string $configPath): void
    {
        foreach (array_keys($config) as $setting) {
            if (!in_array($setting, [...self::settingNames(), 'base_url'], true)) {
                throw new InvalidArgumentException(sprintf(
                    'Config value %s.%s is not a server setting. The settings are: %s.',
                    $configPath,
                    $setting,
                    implode(', ', self::settingNames())
                ));
            }
        }
    }

    /**
     * @return list<string> Every setting a server entry can hold.
     */
    public static function settingNames(): array
    {
        return [...self::OWN_SETTINGS, ...array_keys(self::PASS_THROUGH_OPTIONS)];
    }

    /**
     * Glide's cache key leaves out the source root, so servers sharing a prefix would share cached images. The
     * default server keeps the prefix as configured so caches written before multiple servers stay valid.
     */
    public function cachePathPrefix(): ?string
    {
        if ($this->isDefault) {
            return $this->configuredCachePathPrefix;
        }

        $prefix = rtrim($this->configuredCachePathPrefix ?? '', '/');

        return $prefix === '' ? $this->key->value : $prefix . '/' . $this->key->value;
    }

    /**
     * The cache folder in one spelling, to compare with another server's. In lower case, because disks on macOS and
     * Windows ignore case by default.
     *
     * @return string|null Null for a path Flysystem refuses. Nothing can be cached there, so it is shared with nobody.
     */
    public function comparableCacheFolder(): ?string
    {
        try {
            return mb_strtolower((new WhitespacePathNormalizer())->normalizePath($this->cachePathPrefix() ?? ''));
        } catch (FilesystemException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function glideOptions(): array
    {
        return $this->glideOptions;
    }
}
