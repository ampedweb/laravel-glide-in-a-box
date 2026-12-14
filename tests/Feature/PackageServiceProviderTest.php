<?php


namespace AmpedWeb\GlideInABox\Tests\Feature;


use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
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

        $server = app(ServerResolverInterface::class)->resolve()->glide();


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

    public function test_a_default_disk_without_get_driver_throws_a_logic_exception(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        $this->expectException(LogicException::class);

        app(ServerResolverInterface::class)->resolve()->glide();
    }
}