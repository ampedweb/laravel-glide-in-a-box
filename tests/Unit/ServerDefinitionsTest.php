<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Signatures\AlwaysValidSignature;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Tests\TestCase;
use InvalidArgumentException;
use League\Glide\Signatures\Signature;
use League\Glide\Urls\UrlBuilderFactory;
use PHPUnit\Framework\Attributes\DataProvider;

class ServerDefinitionsTest extends TestCase
{
    public function test_flat_config_gives_one_default_server_keyed_default(): void
    {
        $definitions = ServerDefinitions::fromConfig([
            'signature_key' => 'secret',
            'source' => '/srv/images',
            'cache_path_prefix' => '.cache',
            'max_image_size' => 100,
            'presets' => ['small' => ['w' => 10]],
        ]);

        $default = $definitions->default();

        self::assertSame('default', $default->key->value);
        self::assertSame('secret', $default->signatureKey);
        self::assertSame('/srv/images', $default->source);
        self::assertSame('.cache', $default->cachePathPrefix());
        self::assertSame(100, $default->glideOptions()['max_image_size']);
        self::assertSame(['small' => ['w' => 10]], $default->glideOptions()['presets']);
    }

    public function test_flat_config_without_a_cache_prefix_caches_under_dot_cache_as_before(): void
    {
        self::assertSame('.cache', ServerDefinitions::fromConfig([])->default()->cachePathPrefix());
        self::assertNull(ServerDefinitions::fromConfig(['cache_path_prefix' => null])->default()->cachePathPrefix());
    }

    /**
     * These are the defaults the provider's config() calls used before multiple servers.
     */
    public function test_flat_config_with_keys_absent_keeps_the_single_server_defaults(): void
    {
        $default = ServerDefinitions::fromConfig([])->default();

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

    public function test_flat_config_keys_set_to_null_reach_glide_as_null(): void
    {
        $default = ServerDefinitions::fromConfig([
            'driver' => null,
            'presets' => null,
            'watermarks_path_prefix' => null,
        ])->default();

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

    public function test_a_server_signs_only_when_it_has_a_signature_key(): void
    {
        $definitions = ServerDefinitions::fromConfig(['servers' => [
            ['server_key' => 'main', 'is_default' => true, 'signature_key' => null],
            ['server_key' => 'zero', 'signature_key' => '0'],
            ['server_key' => 'signed', 'signature_key' => 'secret'],
        ]]);

        self::assertInstanceOf(AlwaysValidSignature::class, $definitions->get('main')->signature());
        self::assertInstanceOf(Signature::class, $definitions->get('zero')->signature());
        self::assertInstanceOf(Signature::class, $definitions->get('signed')->signature());
        self::assertSame(
            (new Signature('secret'))->generateSignature('cat.png', ['w' => '10']),
            $definitions->get('signed')->signature()->addSignature('cat.png', ['w' => '10'])['s']
        );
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

    /**
     * The provider built its UrlBuilder this way before multiple servers; URLs must not change.
     */
    #[DataProvider('urlBuilderCases')]
    public function test_a_servers_url_builder_matches_the_single_server_builder(string $baseUrl, ?string $key): void
    {
        $definition = ServerDefinitions::fromConfig(['signature_key' => $key])->default();

        self::assertSame(
            UrlBuilderFactory::create('/' . $baseUrl . '/', $key)->getUrl('cat.png', ['w' => '10']),
            $definition->urlBuilder($baseUrl)->getUrl('cat.png', ['w' => '10'])
        );
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function urlBuilderCases(): array
    {
        return [
            'signed with a base url' => ['img', 'secret'],
            'signed with no base url' => ['', 'secret'],
            'unsigned with a base url' => ['img', null],
            'unsigned with no base url' => ['', null],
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

    public function test_top_level_server_settings_are_ignored_when_a_servers_list_exists(): void
    {
        $definitions = ServerDefinitions::fromConfig(['signature_key' => 'secret', 'presets' => ['small' => []]]
            + self::twoServers());

        foreach (['main', 'otherserver'] as $key) {
            self::assertNull($definitions->get($key)->signatureKey);
            self::assertSame([], $definitions->get($key)->glideOptions()['presets']);
        }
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
            'server_key is empty' => [[['server_key' => '', 'is_default' => true]], 'glideinabox.servers.0.server_key'],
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
