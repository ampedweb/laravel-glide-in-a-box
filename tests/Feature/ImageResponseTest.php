<?php


namespace AmpedWeb\GlideInABox\Tests\Feature;


use Illuminate\Support\Facades\Config;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use AmpedWeb\GlideUrl\FluentUrlBuilder;

class ImageResponseTest extends ImageTestCase
{
    public function testCustomImageResponse(): void
    {
        $glideUrl = glide_url('/storage/cat.png')->custom(['w' => 200]);

        $imgResponse = $this->get($glideUrl);

        //Perform a few checks about the image
        $imgResponse->assertOk();
        $imgResponse->assertHeader('content-type', 'image/png');

    }

    public function testPresetImageResponse(): void
    {
        $glideUrl = glide_url('cat.png')->preset('large')->url();

        $imgResponse = $this->get($glideUrl);

        //Perform a few checks about the image
        $imgResponse->assertOk();
        $imgResponse->assertHeader('content-type', 'image/png');
    }

    public function testPresetImageResponseWithArray(): void
    {
        $glideUrl = glide_url('cat.png')->preset(['large'])->url();

        $imgResponse = $this->get($glideUrl);

        //Perform a few checks about the image
        $imgResponse->assertOk();
        $imgResponse->assertHeader('content-type', 'image/png');
    }

    public function testNoSignatureResponse(): void
    {
        Config::set('glideinabox.servers.0.signature_key', '12345');

        $glideUrl = glide_url('cat.png')->preset(['large'])->url();

        //Lets remove our signature from the URL
        $baseUrl = parse_url($glideUrl, PHP_URL_PATH);
        $query = parse_url($glideUrl, PHP_URL_QUERY);
        self::assertIsString($baseUrl);
        self::assertIsString($query);

        $queries = [];
        parse_str($query, $queries);

        unset($queries['s']);

        $noSigUrl = $baseUrl . '?' . http_build_query($queries);

        $imgResponse = $this->get($noSigUrl);

        //As we don't have a signature, make sure we are forbidden from this url
        $imgResponse->assertForbidden();
    }

    public function testUrlBuilderIsFluent(): void
    {
        $glideUrl = glide_url('cat.png')->build();

        $this->assertInstanceOf(FluentUrlBuilder::class, $glideUrl);

        $response = $this->get($glideUrl->url());

        $response->assertOk();
    }

    public function testUrlBuilderIsStringable(): void
    {
        $glideUrl = glide_url('cat.png')->build();

        $this->assertInstanceOf(FluentUrlBuilder::class, $glideUrl);

        $response = $this->get((string)$glideUrl);

        $response->assertOk();
    }
}