<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use League\Glide\Api\Api;
use League\Glide\Manipulators\Size;
use League\Glide\Server;

class ServerResolverTest extends TestCase
{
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

    public function test_it_builds_a_server_from_the_named_servers_settings(): void
    {
        $server = $this->resolver()->resolveServerByKey('otherserver');

        self::assertTrue($server->getSource()->fileExists('only-other.txt'));
        self::assertSame('.cache/otherserver', $server->getCachePathPrefix());
        self::assertSame(123, $this->maxImageSize($server));
    }

    public function test_every_server_strips_the_shared_base_url(): void
    {
        self::assertSame('img', $this->resolver()->resolveServerByKey('otherserver')->getBaseUrl());
    }

    public function test_it_builds_each_server_once(): void
    {
        $resolver = $this->resolver();

        self::assertSame($resolver->resolveServerByKey('otherserver'), $resolver->resolveServerByKey('otherserver'));
        self::assertNotSame($resolver->resolveServerByKey('main'), $resolver->resolveServerByKey('otherserver'));
    }

    public function test_an_unknown_key_throws_unknown_server(): void
    {
        $this->expectException(UnknownServerException::class);

        $this->resolver()->resolveServerByKey('nope');
    }

    public function test_the_server_binding_is_the_default_server(): void
    {
        self::assertSame($this->resolver()->resolveServerByKey('main'), app(Server::class));
    }

    private function resolver(): ServerResolverInterface
    {
        return app(ServerResolverInterface::class);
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
