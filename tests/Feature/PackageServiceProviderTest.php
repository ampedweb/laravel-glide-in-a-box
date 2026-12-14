<?php


namespace AmpedWeb\GlideInABox\Tests\Feature;


use League\Glide\Urls\UrlBuilder;
use League\Glide\Signatures\Signature;
use AmpedWeb\GlideInABox\Providers\PackageServiceProvider;
use AmpedWeb\GlideInABox\Tests\TestCase;
use AmpedWeb\GlideUrl\FluentUrlBuilder;
use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Support\Facades\Config;
use League\Flysystem\Filesystem;
use LogicException;
use League\Glide\Api\Api;
use League\Glide\Manipulators\Watermark;
use League\Glide\Server;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;

class PackageServiceProviderTest extends TestCase
{
    public function testWatermarksConfigurationIsParsed(): void
    {
        $watermarkPath = 'foo';
        $watermarkPathPrefix = 'bar';

        Config::set('glideinabox.watermarks', $watermarkPath);
        Config::set('glideinabox.watermarks_path_prefix', $watermarkPathPrefix);

        $server = app(Server::class);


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

    public function testMakeFluentUrlBuilderBinding(): void
    {
        $glideUrl = app(FluentUrlBuilder::class);

        $this->assertInstanceOf(FluentUrlBuilder::class, $glideUrl);
    }

    public function testServiceProvidesServer(): void
    {
        $service = new PackageServiceProvider(app());

        $expected = [
            Server::class,
            ServerResolverInterface::class,
            ServerDefinitions::class,
            FluentUrlBuilder::class,
            UrlBuilder::class,
            Signature::class,
            GlideSignatureValidationService::class,
        ];

        $this->assertEqualsCanonicalizing($expected, $service->provides());
    }

    public function test_with_a_servers_list_the_default_bindings_use_the_default_entrys_key(): void
    {
        Config::set('glideinabox.signature_key', 'top-level-ignored');
        Config::set('glideinabox.servers', [
            ['server_key' => 'other', 'signature_key' => 'other-secret'],
            ['server_key' => 'main', 'is_default' => true, 'signature_key' => 'main-secret'],
        ]);

        $expected = (new Signature('main-secret'))->generateSignature('cat.png', ['w' => '1']);

        self::assertSame($expected, app(Signature::class)->generateSignature('cat.png', ['w' => '1']));
        self::assertStringContainsString('s=' . $expected, app(UrlBuilder::class)->getUrl('cat.png', ['w' => '1']));
    }

    public function test_an_app_rebinding_signature_changes_how_the_default_server_validates(): void
    {
        Config::set('glideinabox.signature_key', 'configured');
        app()->instance(Signature::class, new Signature('rebound'));

        $params = (new Signature('rebound'))->addSignature('cat.png', ['w' => '1']);

        self::assertTrue(app(GlideSignatureValidationService::class)->validate('cat.png', $params));
    }

    public function test_a_default_disk_without_get_driver_throws_a_logic_exception(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        $this->expectException(LogicException::class);

        app(Server::class);
    }
}