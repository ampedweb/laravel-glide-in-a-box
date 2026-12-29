<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;

class BaseUrlPrefixTest extends ImageTestCase
{
    protected function defineEnvironment($app): void
    {
        // The route prefix is read when the provider boots, before setUp() runs.
        Config::set('glideinabox.base_url', $this->providedData()[0] ?? 'img');
    }

    public function test_images_are_served_under_the_base_url_prefix(): void
    {
        $url = glide_url('cat.png')->url();

        self::assertSame('/img/cat.png', parse_url($url, PHP_URL_PATH));

        $this->get($url)->assertOk();
    }

    /**
     * The slashes used to reach the URL: /img gave //img/cat.png, which a browser reads as a host called img.
     */
    #[DataProvider('baseUrlsWithSlashes')]
    public function test_slashes_around_the_base_url_change_neither_the_url_nor_its_signature(string $baseUrl): void
    {
        Config::set('glideinabox.servers.0.signature_key', 'secret');

        $url = glide_url('cat.png')->custom(['w' => 10]);

        self::assertStringStartsWith('http://localhost/img/cat.png?', $url);
        $this->get($url)->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function baseUrlsWithSlashes(): array
    {
        return ['leading' => ['/img'], 'trailing' => ['img/'], 'both' => ['/img/']];
    }
}
