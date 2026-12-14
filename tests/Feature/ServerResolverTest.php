<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use League\Glide\Api\Api;
use League\Glide\Manipulators\Size;
use League\Glide\Server;
use League\Glide\Signatures\SignatureException;
use League\Glide\Signatures\SignatureInterface;
use League\Glide\Urls\UrlBuilderFactory;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

class ServerResolverTest extends TestCase
{
    private const string OTHER_KEY = 'other-secret';

    private string $otherSource;

    public function setUp(): void
    {
        parent::setUp();

        $this->otherSource = storage_path('framework/testing/glide-other-source');
        File::ensureDirectoryExists($this->otherSource);
        File::put($this->otherSource . '/only-other.txt', 'other');

        Config::set('glideinabox.base_url', 'img');
        Config::set('glideinabox.servers', [
            ['server_key' => 'main', 'is_default' => true, 'cache_path_prefix' => '.cache'],
            [
                'server_key' => 'otherserver',
                'source' => $this->otherSource,
                'signature_key' => self::OTHER_KEY,
                'cache_path_prefix' => '.cache',
                'max_image_size' => 123,
            ],
        ]);
    }

    public function tearDown(): void
    {
        File::deleteDirectory($this->otherSource);

        parent::tearDown();
    }

    public function test_it_builds_a_glide_server_from_the_named_servers_settings(): void
    {
        $server = $this->resolver()->resolve('otherserver')->glide();

        self::assertTrue($server->getSource()->fileExists('only-other.txt'));
        self::assertSame('.cache/otherserver', $server->getCachePathPrefix());
        self::assertSame(123, $this->maxImageSize($server));
    }

    public function test_every_server_strips_the_shared_base_url(): void
    {
        self::assertSame('img', $this->resolver()->resolve('otherserver')->glide()->getBaseUrl());
    }

    public function test_it_builds_each_server_once(): void
    {
        $resolver = $this->resolver();

        self::assertSame($resolver->resolve('otherserver'), $resolver->resolve('otherserver'));
        self::assertSame($resolver->resolve('otherserver')->glide(), $resolver->resolve('otherserver')->glide());
        self::assertSame($resolver->resolve('otherserver')->urlBuilder(), $resolver->resolve('otherserver')->urlBuilder());
        self::assertNotSame($resolver->resolve('main'), $resolver->resolve('otherserver'));
    }

    public function test_no_key_means_the_default_server(): void
    {
        self::assertSame($this->resolver()->resolve('main'), $this->resolver()->resolve());
        self::assertSame('main', $this->resolver()->resolve()->definition->key->value);
    }

    public function test_an_unknown_key_throws_unknown_server(): void
    {
        $this->expectException(UnknownServerException::class);

        $this->resolver()->resolve('nope');
    }

    public function test_the_server_binding_is_the_default_server(): void
    {
        self::assertSame($this->resolver()->resolve('main')->glide(), app(Server::class));
    }

    /**
     * Building a URL must not need the cache disk: glide_url() runs where no image is ever served.
     */
    public function test_the_cache_disk_is_read_only_when_a_glide_server_is_built(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        $server = $this->resolver()->resolve('main');

        self::assertSame('/img/cat.png?w=10', $server->urlBuilder()->getUrl('cat.png', ['w' => '10']));

        $this->expectException(LogicException::class);

        $server->glide();
    }

    public function test_a_url_from_a_servers_builder_passes_that_servers_validation(): void
    {
        $server = $this->resolver()->resolve('otherserver');

        $params = $this->queryOf($server->urlBuilder()->getUrl('cat.png', ['w' => '10']));

        self::assertArrayHasKey('s', $params);
        self::assertTrue($server->signatureValidation()->validate('/img/cat.png', $params));
    }

    public function test_a_tampered_url_fails_that_servers_validation(): void
    {
        $server = $this->resolver()->resolve('otherserver');

        $params = ['w' => '11'] + $this->queryOf($server->urlBuilder()->getUrl('cat.png', ['w' => '10']));

        self::assertFalse($server->signatureValidation()->validate(
            '/img/cat.png',
            $params,
            static fn (SignatureException $e): bool => false
        ));
    }

    /**
     * An app replaces Glide's signature by binding its own factory, and it applies to signing and to validating.
     */
    public function test_a_custom_signature_factory_signs_and_validates_every_server(): void
    {
        app()->instance(SignatureFactoryInterface::class, self::factorySigningWithTheServerKey());

        foreach (['main', 'otherserver'] as $key) {
            $server = $this->resolver()->resolve($key);

            $params = $this->queryOf($server->urlBuilder()->getUrl('cat.png', ['w' => '10']));

            self::assertSame('signed-for-' . $key, $params['s']);
            self::assertTrue($server->signatureValidation()->validate('/img/cat.png', $params));
            self::assertFalse($server->signatureValidation()->validate(
                '/img/cat.png',
                ['s' => 'signed-for-nobody'] + $params,
                static fn (SignatureException $e): bool => false
            ));
        }
    }

    public function test_each_call_gives_a_new_fluent_url_builder(): void
    {
        $server = $this->resolver()->resolve('main');

        $first = $server->fluentUrlBuilder()->setPath('hero.png')->custom(['w' => 900]);
        $second = $server->fluentUrlBuilder();

        self::assertNotSame($server->fluentUrlBuilder(), $second);
        self::assertStringContainsString('/img/hero.png?w=900', $first);
        self::assertSame([], $second->getParams());
    }

    public function test_a_fluent_url_for_the_default_server_has_no_server_parameter(): void
    {
        $url = $this->resolver()->resolve('main')->fluentUrlBuilder()->setPath('/storage/a\\cat.png')->custom(['w' => 5]);

        self::assertSame('/img/a/cat.png', parse_url($url, PHP_URL_PATH));
        self::assertSame(['w' => '5'], $this->queryOf($url));
    }

    public function test_a_fluent_url_for_another_server_names_it_after_the_signature(): void
    {
        $url = $this->resolver()->resolve('otherserver')->fluentUrlBuilder()->setPath('cat.png')->custom(['w' => 5]);

        self::assertSame(['w', 's', 'server'], array_keys($this->queryOf($url)));
        self::assertSame('otherserver', $this->queryOf($url)['server']);
    }

    /**
     * The provider built its UrlBuilder with Glide's factory before servers had their own; URLs must not change.
     */
    #[DataProvider('urlBuilderCases')]
    public function test_a_servers_url_builder_gives_the_urls_glides_factory_gave(string $baseUrl, ?string $key): void
    {
        Config::set('glideinabox.base_url', $baseUrl);
        Config::set('glideinabox.servers', [['server_key' => 'main', 'is_default' => true, 'signature_key' => $key]]);

        self::assertSame(
            UrlBuilderFactory::create('/' . $baseUrl . '/', $key)->getUrl('cat.png', ['w' => '10']),
            $this->resolver()->resolve()->urlBuilder()->getUrl('cat.png', ['w' => '10'])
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

    private function resolver(): ServerResolverInterface
    {
        return app(ServerResolverInterface::class);
    }

    private static function factorySigningWithTheServerKey(): SignatureFactoryInterface
    {
        return new class implements SignatureFactoryInterface {
            public function forServer(ServerDefinition $definition): SignatureInterface
            {
                return new class ('signed-for-' . $definition->key->value) implements SignatureInterface {
                    public function __construct(private readonly string $expected)
                    {
                    }

                    public function addSignature(string $path, array $params): array
                    {
                        return $params + ['s' => $this->expected];
                    }

                    public function validateRequest(string $path, array $params): void
                    {
                        if (($params['s'] ?? null) !== $this->expected) {
                            throw new SignatureException('Signature is not valid.');
                        }
                    }
                };
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return array_filter($query, 'is_string', ARRAY_FILTER_USE_KEY);
    }

    private function maxImageSize(Server $server): ?int
    {
        $api = $server->getApi();
        self::assertInstanceOf(Api::class, $api);

        foreach ($api->getManipulators() as $manipulator) {
            if ($manipulator instanceof Size) {
                return $manipulator->getMaxImageSize();
            }
        }

        self::fail('The server has no Size manipulator.');
    }
}
