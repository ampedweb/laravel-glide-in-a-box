<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class ServerDefinitionsTest extends TestCase
{
    public function test_the_shipped_config_is_one_unsigned_default_server_cached_as_before(): void
    {
        $config = require __DIR__ . '/../../src/config/glideinabox.php';
        self::assertIsArray($config);

        $default = ServerDefinitions::fromConfig($config)->default();

        self::assertSame('img', $config['base_url']);
        self::assertSame('default', $default->key->value);
        self::assertNull($default->signatureKey);
        self::assertSame(public_path('storage'), $default->source);
        self::assertSame('.cache', $default->cachePathPrefix());
        self::assertSame(2000 * 2000, $default->glideOptions()['max_image_size']);
        self::assertSame(['small', 'medium'], array_keys((array) $default->glideOptions()['presets']));
    }

    /**
     * A setting left at the top level was ignored once a servers list existed, which left signing off unnoticed.
     */
    #[DataProvider('serverSettings')]
    public function test_a_server_setting_at_the_top_level_throws_naming_it(string $setting): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.' . $setting . ' is a server setting');

        ServerDefinitions::fromConfig([$setting => null] + self::twoServers());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function serverSettings(): array
    {
        $settings = [
            'server_key', 'is_default', 'signature_key', 'source', 'watermarks', 'watermarks_path_prefix',
            'cache_path_prefix', 'defaults', 'presets', 'driver', 'group_cache_in_folders', 'max_image_size',
        ];

        return array_combine($settings, array_map(static fn (string $setting): array => [$setting], $settings));
    }

    public function test_a_config_without_a_servers_list_throws_naming_it(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.servers must be a list of server arrays, null given');

        ServerDefinitions::fromConfig(['base_url' => 'img']);
    }

    public function test_a_server_without_a_cache_prefix_caches_under_dot_cache(): void
    {
        self::assertSame('.cache', self::onlyServer([])->cachePathPrefix());
        self::assertNull(self::onlyServer(['cache_path_prefix' => null])->cachePathPrefix());
    }

    public function test_a_server_with_settings_absent_gets_the_defaults(): void
    {
        $default = self::onlyServer([]);

        self::assertNull($default->signatureKey);
        self::assertSame(public_path('storage'), $default->source);
        self::assertNull($default->watermarks);
        self::assertSame('.watermarks', $default->watermarksPathPrefix);
        self::assertSame([
            'defaults' => [],
            'presets' => [],
            'driver' => 'gd',
            'group_cache_in_folders' => true,
            'max_image_size' => null,
        ], $default->glideOptions());
    }

    public function test_settings_set_to_null_reach_glide_as_null(): void
    {
        $default = self::onlyServer([
            'driver' => null,
            'presets' => null,
            'watermarks_path_prefix' => null,
        ]);

        self::assertNull($default->glideOptions()['driver']);
        self::assertNull($default->glideOptions()['presets']);
        self::assertNull($default->watermarksPathPrefix);
    }

    public function test_an_array_cache_prefix_throws_naming_its_path(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.servers.0.cache_path_prefix ');

        ServerDefinitions::fromConfig(['servers' => [
            ['server_key' => 'main', 'is_default' => true, 'cache_path_prefix' => ['.cache']],
        ]]);
    }

    public function test_a_servers_list_gives_one_definition_per_entry(): void
    {
        $definitions = ServerDefinitions::fromConfig(self::twoServers());

        self::assertSame('/srv/other', $definitions->get('otherserver')->source);
        self::assertSame('/srv/main', $definitions->get('main')->source);
        self::assertSame('main', $definitions->default()->key->value);
    }

    public function test_a_non_default_server_caches_in_a_folder_named_after_its_key(): void
    {
        $definitions = ServerDefinitions::fromConfig(self::twoServers());

        self::assertSame('.cache', $definitions->get('main')->cachePathPrefix());
        self::assertSame('.cache/otherserver', $definitions->get('otherserver')->cachePathPrefix());
    }

    public function test_a_non_default_server_with_no_cache_prefix_caches_in_a_folder_named_after_its_key(): void
    {
        $definitions = ServerDefinitions::fromConfig(['servers' => [
            ['server_key' => 'main', 'is_default' => true, 'cache_path_prefix' => null],
            ['server_key' => 'other', 'cache_path_prefix' => ''],
            ['server_key' => 'third', 'cache_path_prefix' => '.cache/'],
        ]]);

        self::assertNull($definitions->get('main')->cachePathPrefix());
        self::assertSame('other', $definitions->get('other')->cachePathPrefix());
        self::assertSame('.cache/third', $definitions->get('third')->cachePathPrefix());
    }

    /**
     * An empty key used to sign URLs while nothing checked them. Only null turns signing off.
     */
    #[DataProvider('emptySignatureKeys')]
    public function test_an_empty_signature_key_throws_naming_its_path(mixed $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.servers.0.signature_key must not be an empty string');

        ServerDefinitions::fromConfig(['servers' => [
            ['server_key' => 'main', 'is_default' => true, 'signature_key' => $key],
        ]]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptySignatureKeys(): array
    {
        return [
            'an empty string' => [''],
            'false, which is cast to an empty string' => [false],
        ];
    }

    public function test_a_wrongly_typed_value_in_a_server_entry_names_its_path(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.servers.0.signature_key ');

        ServerDefinitions::fromConfig(['servers' => [
            ['server_key' => 'main', 'is_default' => true, 'signature_key' => ['secret']],
        ]]);
    }

    public function test_a_missing_or_empty_server_key_means_the_default_server(): void
    {
        $definitions = ServerDefinitions::fromConfig(self::twoServers());

        self::assertSame('main', $definitions->fromServerKey()->key->value);
        self::assertSame('main', $definitions->fromServerKey('')->key->value);
        self::assertSame('otherserver', $definitions->fromServerKey('otherserver')->key->value);
    }

    public function test_an_unknown_server_key_throws_unknown_server(): void
    {
        $this->expectException(UnknownServerException::class);
        $this->expectExceptionMessage("'nope'");

        ServerDefinitions::fromConfig(self::twoServers())->get('nope');
    }

    /**
     * @param array<mixed> $servers
     */
    #[DataProvider('invalidServers')]
    public function test_an_invalid_servers_list_throws_naming_the_config_path(mixed $servers, string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($path . ' ');

        ServerDefinitions::fromConfig(['servers' => $servers]);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidServers(): array
    {
        return [
            'servers is not a list' => ['main', 'glideinabox.servers'],
            'an entry is not an array' => [['main'], 'glideinabox.servers.0'],
            'no server_key' => [[['is_default' => true]], 'glideinabox.servers.0.server_key'],
            'server_key escapes the cache folder' => [
                [['server_key' => '../x', 'is_default' => true]],
                'glideinabox.servers.0.server_key',
            ],
            'server_key ends in a line break' => [
                [['server_key' => "files\n", 'is_default' => true]],
                'glideinabox.servers.0.server_key',
            ],
            'server_key is empty' => [[['server_key' => '', 'is_default' => true]], 'glideinabox.servers.0.server_key'],
            'signature_key is the published one' => [
                [['server_key' => 'a', 'is_default' => true, 'signature_key' => '9e83e05bbf9b5db17ac0deec3b7ce6cba983f6dc50531c7a919f28d5fb3696c3']],
                'glideinabox.servers.0.signature_key',
            ],
            // Glide reads a cache prefix of '0' as none, so this server could share the default server's images.
            'server_key is 0' => [[['server_key' => '0', 'is_default' => true]], 'glideinabox.servers.0.server_key'],
            'duplicate server_key' => [
                [['server_key' => 'a', 'is_default' => true], ['server_key' => 'a']],
                'glideinabox.servers.1.server_key',
            ],
            'no default' => [[['server_key' => 'a'], ['server_key' => 'b']], 'glideinabox.servers'],
            'two defaults' => [
                [['server_key' => 'a', 'is_default' => true], ['server_key' => 'b', 'is_default' => true]],
                'glideinabox.servers',
            ],
            'an empty list' => [[], 'glideinabox.servers'],
        ];
    }

    /**
     * Glide's cache key leaves out the source, so with one folder each server gave the other's image of the same name.
     */
    #[DataProvider('sharedCacheFolders')]
    public function test_two_servers_with_the_same_cache_folder_throw_naming_both(string $first, string $second, mixed $servers): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("glideinabox.servers gives '$first' and '$second' the same cache folder");

        ServerDefinitions::fromConfig(['servers' => $servers]);
    }

    /**
     * @return array<string, array{string, string, mixed}>
     */
    public static function sharedCacheFolders(): array
    {
        return [
            "the default server's prefix is the other's folder" => ['main', 'other', self::mainBesideOther('.cache/other', '.cache')],
            'the same folder spelt another way' => ['main', 'other', self::mainBesideOther('.cache/./other/', '.cache')],
            'the same folder with a backslash' => ['main', 'other', self::mainBesideOther('.cache\\other', '.cache')],
            'the other server has no prefix' => ['main', 'other', self::mainBesideOther('other', null)],
            // Disks on macOS and Windows ignore case by default.
            'the same folder in another case' => ['main', 'other', self::mainBesideOther('.CACHE/Other', '.cache')],
            'server keys that differ only in case' => ['Thumbs', 'thumbs', [
                ['server_key' => 'main', 'is_default' => true],
                ['server_key' => 'Thumbs'],
                ['server_key' => 'thumbs'],
            ]],
        ];
    }

    #[DataProvider('separateCacheFolders')]
    public function test_servers_with_separate_cache_folders_are_accepted(mixed $servers): void
    {
        self::assertSame('main', ServerDefinitions::fromConfig(['servers' => $servers])->default()->key->value);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function separateCacheFolders(): array
    {
        return [
            'one prefix' => [self::mainBesideOther('.cache', '.cache')],
            'no prefixes' => [self::mainBesideOther(null, null)],
            'empty prefixes' => [self::mainBesideOther('', '')],
            // It gives no images, but the other server's still work.
            'a prefix no disk accepts' => [self::mainBesideOther('../x', '.cache')],
            'two prefixes no disk accepts' => [self::mainBesideOther('../x/other', '../x')],
            "a key like the default server's" => [[
                ['server_key' => 'main', 'is_default' => true],
                ['server_key' => 'Main'],
            ]],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function mainBesideOther(?string $mainPrefix, ?string $otherPrefix): array
    {
        return [
            ['server_key' => 'main', 'is_default' => true, 'cache_path_prefix' => $mainPrefix],
            ['server_key' => 'other', 'cache_path_prefix' => $otherPrefix],
        ];
    }

    public function test_a_server_key_of_digits_other_than_a_lone_zero_is_accepted(): void
    {
        $definitions = ServerDefinitions::fromConfig([
            'servers' => [['server_key' => '10', 'is_default' => true], ['server_key' => '00']],
        ]);

        self::assertSame('10', $definitions->default()->key->value);
        self::assertSame('00', $definitions->fromServerKey('00')->key->value);
    }

    /**
     * The shipped config is merged under the app's, so 'server' in place of 'servers' gave an unsigned default server.
     */
    #[DataProvider('unknownTopLevelNames')]
    public function test_an_unknown_name_outside_the_servers_list_throws(int|string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.' . $name . ' is not a setting');

        ServerDefinitions::fromConfig([
            $name => 'secret',
            'servers' => [['server_key' => 'default', 'is_default' => true]],
        ]);
    }

    /**
     * @return array<string, array{int|string}>
     */
    public static function unknownTopLevelNames(): array
    {
        return [
            'servers misspelt' => ['server'],
            'signature_key misspelt' => ['signature_keys'],
            'a value with no name' => [0],
        ];
    }

    /**
     * The message for an unknown name would lead an app to delete the setting, and with it the app's own controller.
     */
    public function test_the_2x_name_of_the_controller_setting_throws_naming_the_new_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.imageController is now called glideinabox.controller');

        ServerDefinitions::fromConfig([
            'imageController' => 'App\\Http\\Controllers\\ImageController',
            'servers' => [['server_key' => 'default', 'is_default' => true]],
        ]);
    }

    public function test_every_setting_outside_the_servers_list_is_accepted(): void
    {
        $definitions = ServerDefinitions::fromConfig([
            'controller' => 'App\\Http\\Controllers\\ImageController',
            'base_url' => 'img',
            'servers' => [['server_key' => 'default', 'is_default' => true]],
        ]);

        self::assertSame('default', $definitions->default()->key->value);
    }

    /**
     * A misspelt signature_key was ignored, which left signing off with nothing to show for it.
     */
    #[DataProvider('unknownSettings')]
    public function test_an_unknown_setting_in_a_server_entry_throws_naming_it(int|string $setting, string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Config value ' . $path . ' is not a server setting');

        ServerDefinitions::fromConfig([
            'servers' => [['server_key' => 'main', 'is_default' => true, $setting => 'secret']],
        ]);
    }

    /**
     * @return array<string, array{int|string, string}>
     */
    public static function unknownSettings(): array
    {
        return [
            'a misspelt setting' => ['signature_keys', 'glideinabox.servers.0.signature_keys'],
            'a Glide option the package does not pass on' => ['temp_dir', 'glideinabox.servers.0.temp_dir'],
            'a value without a name' => [0, 'glideinabox.servers.0.0'],
        ];
    }

    public function test_a_server_entry_can_hold_every_server_setting_and_a_base_url(): void
    {
        $settings = array_fill_keys(ServerDefinition::settingNames(), null);

        $server = self::onlyServer(['base_url' => 'ignored'] + $settings);

        self::assertSame('main', $server->key->value);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function onlyServer(array $settings): ServerDefinition
    {
        return ServerDefinitions::fromConfig([
            'servers' => [['server_key' => 'main', 'is_default' => true] + $settings],
        ])->default();
    }

    /**
     * @return array<string, mixed>
     */
    private static function twoServers(): array
    {
        return [
            'base_url' => 'img',
            'servers' => [
                ['server_key' => 'otherserver', 'source' => '/srv/other', 'cache_path_prefix' => '.cache'],
                ['server_key' => 'main', 'is_default' => true, 'source' => '/srv/main', 'cache_path_prefix' => '.cache'],
            ],
        ];
    }
}
