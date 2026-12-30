<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Support;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use InvalidArgumentException;

/**
 * Every image server the glideinabox config defines.
 */
final readonly class ServerDefinitions
{
    private const string SERVERS_PATH = 'glideinabox.servers';

    private const array TOP_LEVEL_SETTINGS = ['base_url', 'controller', 'servers'];

    /**
     * @param array<string, ServerDefinition> $byKey
     */
    private function __construct(private array $byKey, private ServerDefinition $default)
    {
    }

    /**
     * @param array<mixed> $glideinabox The whole glideinabox config.
     */
    public static function fromConfig(array $glideinabox): self
    {
        self::rejectTopLevelServerSettings($glideinabox);
        self::rejectRenamedController($glideinabox);
        self::rejectUnknownSettings($glideinabox);

        return self::fromServersList($glideinabox['servers'] ?? null);
    }

    /**
     * A server setting outside the servers list reaches no server. Ignoring it would leave, for example, a
     * signature_key unused and signing off, so it is refused.
     *
     * @param array<mixed> $glideinabox
     */
    private static function rejectTopLevelServerSettings(array $glideinabox): void
    {
        foreach (ServerDefinition::settingNames() as $setting) {
            if (array_key_exists($setting, $glideinabox)) {
                throw new InvalidArgumentException(sprintf(
                    'Config value glideinabox.%s is a server setting: move it into an entry of %s. '
                    . 'Only base_url and controller are set outside that list.',
                    $setting,
                    self::SERVERS_PATH
                ));
            }
        }
    }

    /**
     * As an unknown name it would be refused too, but with a message that invites deleting it. Without it, the package's
     * own controller serves the images, and any access checks in the app's are skipped.
     *
     * @param array<mixed> $glideinabox
     */
    private static function rejectRenamedController(array $glideinabox): void
    {
        if (array_key_exists('imageController', $glideinabox)) {
            throw new InvalidArgumentException(
                'Config value glideinabox.imageController is now called glideinabox.controller. '
                . 'Rename it and keep its value.'
            );
        }
    }

    /**
     * The shipped config is merged under the app's, so with 'servers' misspelt the app would get the shipped server,
     * which does not sign.
     *
     * @param array<mixed> $glideinabox
     */
    private static function rejectUnknownSettings(array $glideinabox): void
    {
        foreach (array_keys($glideinabox) as $name) {
            if (!in_array($name, self::TOP_LEVEL_SETTINGS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Config value glideinabox.%s is not a setting of this package. The names it can hold are: %s.',
                    $name,
                    implode(', ', self::TOP_LEVEL_SETTINGS)
                ));
            }
        }
    }

    private static function fromServersList(mixed $servers): self
    {
        if (!is_array($servers) || !array_is_list($servers)) {
            throw new InvalidArgumentException(sprintf(
                'Config value %s must be a list of server arrays, %s given.',
                self::SERVERS_PATH,
                get_debug_type($servers)
            ));
        }

        $byKey = [];
        foreach ($servers as $index => $server) {
            $definition = self::definitionAt($index, $server);
            if (array_key_exists($definition->key->value, $byKey)) {
                throw new InvalidArgumentException(sprintf(
                    "Config value %s.%d.server_key '%s' is already used by another server.",
                    self::SERVERS_PATH,
                    $index,
                    $definition->key->value
                ));
            }
            $byKey[$definition->key->value] = $definition;
        }

        $default = self::onlyDefault($byKey);
        self::rejectSharedCacheFolders($byKey);

        return new self($byKey, $default);
    }

    /**
     * Glide's cache key leaves out the source, so servers with one folder would serve each other's images.
     *
     * @param array<string, ServerDefinition> $byKey
     */
    private static function rejectSharedCacheFolders(array $byKey): void
    {
        $serverKeys = [];
        foreach ($byKey as $definition) {
            $folder = $definition->comparableCacheFolder();
            if ($folder === null) {
                continue;
            }
            if (isset($serverKeys[$folder])) {
                throw new InvalidArgumentException(sprintf(
                    "Config value %s gives '%s' and '%s' the same cache folder, '%s', so they would serve each other's "
                    . 'images. Change the cache_path_prefix of one.',
                    self::SERVERS_PATH,
                    $serverKeys[$folder],
                    $definition->key->value,
                    $definition->cachePathPrefix()
                ));
            }
            $serverKeys[$folder] = $definition->key->value;
        }
    }

    private static function definitionAt(int $index, mixed $server): ServerDefinition
    {
        $path = self::SERVERS_PATH . '.' . $index;
        if (!is_array($server)) {
            throw new InvalidArgumentException(sprintf(
                'Config value %s must be an array, %s given.',
                $path,
                get_debug_type($server)
            ));
        }

        return ServerDefinition::fromArray($server, $path);
    }

    /**
     * @param array<string, ServerDefinition> $byKey
     */
    private static function onlyDefault(array $byKey): ServerDefinition
    {
        $defaults = array_values(array_filter($byKey, fn(ServerDefinition $definition) => $definition->isDefault));
        if (count($defaults) !== 1) {
            throw new InvalidArgumentException(sprintf(
                "Config value %s must mark exactly one server with 'is_default' => true, %d marked.",
                self::SERVERS_PATH,
                count($defaults)
            ));
        }

        return $defaults[0];
    }


    public function fromServerKey(?string $key = null): ServerDefinition
    {
        return $key === null || $key === '' ? $this->default() : $this->get($key);
    }

    public function get(string $key): ServerDefinition
    {
        return $this->byKey[$key] ?? throw UnknownServerException::forKey($key);
    }

    public function default(): ServerDefinition
    {
        return $this->default;
    }
}
