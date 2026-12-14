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
        if (!array_key_exists('servers', $glideinabox)) {
            $flat = ServerDefinition::fromArray(
                ['server_key' => 'default', 'is_default' => true] + $glideinabox,
                'glideinabox'
            );

            return new self([$flat->key->value => $flat], $flat);
        }

        return self::fromServersList($glideinabox['servers']);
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

        return new self($byKey, self::onlyDefault($byKey));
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

    public function get(string $key): ServerDefinition
    {
        return $this->byKey[$key] ?? throw UnknownServerException::forKey($key);
    }

    public function default(): ServerDefinition
    {
        return $this->default;
    }
}
