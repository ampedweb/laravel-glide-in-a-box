<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Factories\ServerFactory;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Tests\TestCase;
use GdImage;
use Illuminate\Support\Facades\File;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Glide\Api\Api;
use League\Glide\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The source holds photo.png, 40 by 20 and white. The watermarks folder holds a red mark.png in .watermarks and a
 * blue one in its root, so a pixel shows which was used.
 */
class ServerFactoryTest extends TestCase
{
    private const int WHITE = 0xFFFFFF;
    private const int RED = 0xFF0000;
    private const int BLUE = 0x0000FF;

    private string $root;

    private Filesystem $cache;

    public function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/server-factory');
        $this->putPng('source/photo.png', 40, 20, self::WHITE);
        $this->putPng('watermarks/.watermarks/mark.png', 40, 20, self::RED);
        $this->putPng('watermarks/mark.png', 40, 20, self::BLUE);
        $this->cache = new Filesystem(new LocalFilesystemAdapter($this->root . '/cache'));
    }

    public function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_the_server_answers_a_request_under_the_base_url_with_an_image_from_its_source(): void
    {
        $response = $this->serverFor([])->getImageResponse('img/photo.png', ['w' => '10']);

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame([10, 5], $this->sizeOf($this->decode($this->contentOf($response))));
    }

    /**
     * Only the injected response factory knows the request, so only it can answer 304.
     */
    public function test_the_server_responds_through_the_injected_response_factory(): void
    {
        $request = Request::create('/img/photo.png');
        $request->headers->set('If-Modified-Since', gmdate('D, d M Y H:i:s', time() + 60) . ' GMT');

        $response = $this->serverFor([], new ResponseFactory($request))->getImageResponse('img/photo.png', []);

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(304, $response->getStatusCode());
    }

    public function test_the_default_server_caches_in_the_injected_filesystem_under_the_configured_prefix(): void
    {
        $path = $this->serverFor(['cache_path_prefix' => 'thumbs'])->makeImage('photo.png', ['w' => '10']);

        self::assertStringStartsWith('thumbs/photo.png/', $path);
        self::assertTrue($this->cache->fileExists($path));
    }

    /**
     * One factory builds every server on one cache disk, and Glide's cache key leaves out the source root.
     */
    public function test_servers_from_one_factory_do_not_serve_each_others_cached_images(): void
    {
        $this->putPng('other-source/photo.png', 40, 20, self::BLUE);
        $factory = $this->factory();

        $main = $factory->fromServerDefinition($this->definition([]));
        $other = $factory->fromServerDefinition($this->definition([
            'server_key' => 'other',
            'is_default' => false,
            'source' => $this->root . '/other-source',
        ]));

        self::assertSame(self::WHITE, $this->colourOf($this->render($main, ['w' => '10'])));
        self::assertSame(self::BLUE, $this->colourOf($this->render($other, ['w' => '10'])));
    }

    /**
     * @param array<string, mixed>  $settings
     * @param array<string, string> $params
     * @param array{int, int}       $expectedSize
     */
    #[DataProvider('sizeSettings')]
    public function test_a_setting_for_glide_changes_the_image(array $settings, array $params, array $expectedSize): void
    {
        self::assertSame($expectedSize, $this->sizeOf($this->render($this->serverFor($settings), $params)));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>, array{int, int}}>
     */
    public static function sizeSettings(): array
    {
        return [
            'presets' => [['presets' => ['tiny' => ['w' => 8]]], ['p' => 'tiny'], [8, 4]],
            'defaults' => [['defaults' => ['w' => 12]], [], [12, 6]],
            'max_image_size' => [['max_image_size' => 20 * 10], ['w' => '40'], [20, 10]],
        ];
    }

    public function test_group_cache_in_folders_can_be_turned_off(): void
    {
        $path = $this->serverFor(['group_cache_in_folders' => false])->makeImage('photo.png', []);

        self::assertStringStartsWith('.cache/', $path);
        self::assertStringNotContainsString('photo.png', $path);
    }

    public function test_the_configured_driver_is_used(): void
    {
        // A subclass, because naming Glide's default driver would pass even if the setting were lost.
        $driver = new class extends GdDriver {
        };

        $api = $this->serverFor(['driver' => $driver::class])->getApi();

        self::assertInstanceOf(Api::class, $api);
        $image = $api->decode(File::get($this->root . '/source/photo.png'), []);
        self::assertInstanceOf($driver::class, $image->driver());
    }

    /**
     * @param array<string, mixed> $prefixSetting
     */
    #[DataProvider('watermarkPrefixes')]
    public function test_a_watermarks_path_is_read_under_its_prefix(array $prefixSetting, int $expectedColour): void
    {
        $server = $this->serverFor(['watermarks' => $this->root . '/watermarks'] + $prefixSetting);

        self::assertSame($expectedColour, $this->colourOf($this->render($server, ['mark' => 'mark.png'])));
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function watermarkPrefixes(): array
    {
        return [
            'no prefix setting means .watermarks' => [[], self::RED],
            'a null prefix means the root' => [['watermarks_path_prefix' => null], self::BLUE],
        ];
    }

    public function test_a_watermarks_adapter_is_read_under_the_prefix(): void
    {
        $server = $this->serverFor(['watermarks' => new LocalFilesystemAdapter($this->root . '/watermarks')]);

        self::assertSame(self::RED, $this->colourOf($this->render($server, ['mark' => 'mark.png'])));
    }

    public function test_a_server_without_watermarks_serves_the_image_unmarked(): void
    {
        $server = $this->serverFor(['watermarks' => null]);

        self::assertSame(self::WHITE, $this->colourOf($this->render($server, ['mark' => 'mark.png'])));
    }

    /**
     * Creating a missing public/storage as a plain folder stops storage:link from ever making the link.
     */
    public function test_a_missing_source_or_watermarks_folder_is_not_created(): void
    {
        $source = $this->root . '/missing-source';
        $watermarks = $this->root . '/missing-watermarks';

        $server = $this->serverFor(['source' => $source, 'watermarks' => $watermarks]);

        self::assertFalse($server->sourceFileExists('photo.png'));
        self::assertDirectoryDoesNotExist($source);
        self::assertDirectoryDoesNotExist($watermarks);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function serverFor(array $settings, ResponseFactory $responseFactory = new ResponseFactory()): Server
    {
        return $this->factory($responseFactory)->fromServerDefinition($this->definition($settings));
    }

    private function factory(ResponseFactory $responseFactory = new ResponseFactory()): ServerFactory
    {
        return new ServerFactory(static fn (): ResponseFactory => $responseFactory, $this->cache, 'img');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function definition(array $settings): ServerDefinition
    {
        return ServerDefinition::fromArray(
            $settings + ['server_key' => 'main', 'is_default' => true, 'source' => $this->root . '/source'],
            'glideinabox.servers.0'
        );
    }

    /**
     * @param array<string, string> $params
     */
    private function render(Server $server, array $params): GdImage
    {
        return $this->decode($this->cache->read($server->makeImage('photo.png', $params)));
    }

    private function contentOf(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    private function decode(string $png): GdImage
    {
        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);

        return $image;
    }

    /**
     * @return array{int, int}
     */
    private function sizeOf(GdImage $image): array
    {
        return [imagesx($image), imagesy($image)];
    }

    private function colourOf(GdImage $image): int
    {
        // A resized image can be palette based, where imagecolorat() gives an index and not a colour.
        imagepalettetotruecolor($image);

        return imagecolorat($image, 0, 0) & 0xFFFFFF;
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function putPng(string $path, int $width, int $height, int $colour): void
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, $colour);

        File::ensureDirectoryExists(dirname($this->root . '/' . $path));
        imagepng($image, $this->root . '/' . $path);
    }
}
