<?php


namespace AmpedWeb\GlideInABox\Tests\Feature;


use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Providers\PackageServiceProvider;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Tests\Doubles\ServerNameSignatureFactory;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Support\Facades\Config;
use League\Flysystem\Filesystem;
use LogicException;
use League\Glide\Api\Api;
use League\Glide\Manipulators\Watermark;

class PackageServiceProviderTest extends TestCase
{
    public function testWatermarksConfigurationIsParsed(): void
    {
        $watermarkPath = 'foo';
        $watermarkPathPrefix = 'bar';

        Config::set('glideinabox.servers.0.watermarks', $watermarkPath);
        Config::set('glideinabox.servers.0.watermarks_path_prefix', $watermarkPathPrefix);

        $server = app(ServerFactoryInterface::class)->fromServerDefinition(app(ServerDefinitions::class)->default());


        // This is completely sketchy.  Server::getApi() returns an
        // instance of ApiInterface.  But we believe strongly that
        // it will always be an instance of Api.  Therefore we are
        // going to rely on concretions instead of abstractions.
        // I feel so dirty about this.

        $api = $server->getApi();

        // Still, at least we can assert its type.  Small consolation.
        $this->assertInstanceOf(Api::class, $api);

        $manipulators = $api->getManipulators();

        $watermarkManipulator = null;
        foreach ($manipulators as $key => $value) {
            if ($value instanceof Watermark) {
                $watermarkManipulator = $value;
            }
        }

        $this->assertInstanceOf(Watermark::class, $watermarkManipulator);

        $this->assertEquals($watermarkPathPrefix, $watermarkManipulator->getWatermarksPathPrefix());

        /** @var Filesystem $watermarksFlysystem */
        $watermarksFlysystem = $watermarkManipulator->getWatermarks();
        $this->assertInstanceOf(Filesystem::class, $watermarksFlysystem);

        /* Clean up created directory.  Yes, really. */
        rmdir(__DIR__ . '/../../foo');
    }

    /**
     * An app that registers this provider by hand, after its own, must not lose what it bound.
     */
    public function test_the_apps_own_signature_and_server_factories_survive_the_provider_registering_after_them(): void
    {
        $serverFactory = $this->createStub(ServerFactoryInterface::class);
        app()->bind(SignatureFactoryInterface::class, ServerNameSignatureFactory::class);
        app()->instance(ServerFactoryInterface::class, $serverFactory);

        (new PackageServiceProvider(app()))->register();

        self::assertInstanceOf(ServerNameSignatureFactory::class, app(SignatureFactoryInterface::class));
        self::assertSame($serverFactory, app(ServerFactoryInterface::class));
    }

    public function test_a_default_disk_without_get_driver_throws_a_logic_exception(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        $this->expectException(LogicException::class);

        app(ServerFactoryInterface::class);
    }
}