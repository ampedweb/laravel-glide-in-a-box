<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Factories\FluentUrlBuilderFactory;
use AmpedWeb\GlideInABox\Signatures\SignatureFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use League\Glide\Urls\UrlBuilderFactory;
use PHPUnit\Framework\Attributes\DataProvider;

class FluentUrlBuilderFactoryTest extends TestCase
{
    #[DataProvider('pathsToTheSameImage')]
    public function test_a_path_is_made_relative_to_the_source(string $path): void
    {
        $url = $this->factory('img', null)->fromServerKey()->setPath($path)->custom(['w' => 5]);

        self::assertSame(url('/img/a/cat.png?w=5'), $url);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pathsToTheSameImage(): array
    {
        return [
            'relative' => ['a/cat.png'],
            'from Storage::url()' => ['/storage/a/cat.png'],
            'with a Windows separator' => ['/storage/a\\cat.png'],
        ];
    }

    /**
     * Laravel's public disk gives absolute URLs, built from APP_URL.
     */
    #[DataProvider('appUrls')]
    public function test_a_url_from_the_public_disk_is_made_relative_to_the_source(string $appUrl): void
    {
        Config::set('app.url', $appUrl);
        Config::set('filesystems.disks.public.url', rtrim($appUrl, '/') . '/storage');
        Storage::forgetDisk('public');
        $disk = Storage::disk('public');
        self::assertInstanceOf(FilesystemAdapter::class, $disk);

        $url = $this->factory('img', null)->fromServerKey()->setPath($disk->url('a/cat.png'))->url();

        self::assertSame(url('/img/a/cat.png'), $url);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function appUrls(): array
    {
        return [
            'a host' => ['https://example.com'],
            'a host with a slash' => ['https://example.com/'],
            'a host with a path' => ['https://example.com/shop'],
        ];
    }

    public function test_a_storage_url_on_another_host_is_not_taken_for_a_local_path(): void
    {
        Config::set('app.url', 'https://example.com');

        $url = $this->factory('img', null)->fromServerKey()->setPath('https://example.com.test/storage/cat.png')->url();

        self::assertStringContainsString('example.com.test/storage/cat.png', $url);
    }

    /**
     * The provider built its UrlBuilder with Glide's factory before servers had their own; URLs must not change.
     */
    #[DataProvider('urlBuilderCases')]
    public function test_a_default_server_url_is_the_one_glides_factory_gave(string $baseUrl, ?string $key): void
    {
        self::assertSame(
            url(UrlBuilderFactory::create('/' . $baseUrl . '/', $key)->getUrl('cat.png', ['w' => '10'])),
            $this->factory($baseUrl, $key)->fromServerKey()->setPath('cat.png')->custom(['w' => 10])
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

    private function factory(string $baseUrl, ?string $signatureKey): FluentUrlBuilderFactory
    {
        $definitions = ServerDefinitions::fromConfig([
            'servers' => [['server_key' => 'main', 'is_default' => true, 'signature_key' => $signatureKey]],
        ]);

        return new FluentUrlBuilderFactory($definitions, new SignatureFactory(), $baseUrl);
    }
}
