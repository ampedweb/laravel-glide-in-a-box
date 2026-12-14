<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Tests\Concerns\ConfiguresTwoServers;
use AmpedWeb\GlideInABox\Tests\Doubles\PathBoundSignatureFactory;
use AmpedWeb\GlideInABox\Tests\Doubles\ServerNameSignatureFactory;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Config;
use League\Glide\Signatures\Signature;
use League\Glide\Urls\UrlBuilderFactory;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

class GlideUrlServerTest extends ImageTestCase
{
    use ConfiguresTwoServers;

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoServers();
    }

    public function tearDown(): void
    {
        $this->tearDownTwoServers();
        parent::tearDown();
    }

    public function test_a_url_for_another_server_names_it_after_the_signature(): void
    {
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: 'other-secret');

        $query = $this->queryOf(glide_url('only-other.png', 'otherserver')->custom(['w' => 10]));

        self::assertSame('otherserver', $query['server']);
        self::assertSame(
            (new Signature('other-secret'))->generateSignature('only-other.png', ['w' => '10']),
            $query['s']
        );
    }

    public function test_a_url_for_the_default_server_has_no_server_parameter(): void
    {
        self::assertArrayNotHasKey('server', $this->queryOf(glide_url('cat.png', 'main')->custom(['w' => 10])));
        self::assertArrayNotHasKey('server', $this->queryOf(glide_url('cat.png')->custom(['w' => 10])));
    }

    /**
     * Before, glide_url() signed with Glide's own signature whatever the app had bound.
     */
    public function test_a_custom_signature_factory_signs_urls_for_every_server_and_they_are_served(): void
    {
        app()->instance(SignatureFactoryInterface::class, new ServerNameSignatureFactory());

        $default = glide_url('cat.png')->custom(['w' => 10]);
        $other = glide_url('only-other.png', 'otherserver')->custom(['w' => 10]);

        self::assertSame('signed-for-main', $this->queryOf($default)['s'] ?? null);
        self::assertSame('signed-for-otherserver', $this->queryOf($other)['s'] ?? null);
        $this->get($default)->assertOk();
        $this->get($other)->assertOk();
    }

    /**
     * The URL builder signs /cat.png. A request must be validated against that same path, slash included.
     */
    public function test_a_signature_that_reads_the_path_as_given_accepts_the_urls_it_signed(): void
    {
        app()->instance(SignatureFactoryInterface::class, new PathBoundSignatureFactory());

        $this->get(glide_url('cat.png')->custom(['w' => 10]))->assertOk();
        $this->get(glide_url('only-other.png', 'otherserver')->custom(['w' => 10]))->assertOk();
    }

    #[DefineEnvironment('usesImgBaseUrl')]
    public function test_a_signature_that_reads_the_path_as_given_accepts_its_urls_under_a_base_url(): void
    {
        app()->instance(SignatureFactoryInterface::class, new PathBoundSignatureFactory());

        $this->get(glide_url('cat.png')->custom(['w' => 10]))->assertOk();
        $this->get(glide_url('only-other.png', 'otherserver')->custom(['w' => 10]))->assertOk();
    }

    public function test_each_call_gives_a_builder_that_shares_nothing_with_the_last(): void
    {
        $hero = glide_url('hero.png')->preset('small', ['w' => 900]);
        $thumb = glide_url('thumb.png');

        self::assertNotSame($hero, $thumb);
        self::assertSame([], $thumb->getParams());
        self::assertSame('/hero.png', parse_url($hero->url(), PHP_URL_PATH));
        self::assertSame('/thumb.png', parse_url($thumb->url(), PHP_URL_PATH));
    }

    /**
     * URLs are built in places that never serve an image, such as a queued mail.
     */
    public function test_a_url_is_built_without_the_cache_disk(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        self::assertSame('/cat.png', parse_url(glide_url('cat.png')->custom(['w' => 10]), PHP_URL_PATH));
        self::assertSame(
            '/only-other.png',
            parse_url(glide_url('only-other.png', 'otherserver')->custom(['w' => 10]), PHP_URL_PATH)
        );
    }

    /**
     * The URL glide_url() built before multiple servers, for the same config.
     */
    #[DataProvider('signatureKeys')]
    public function test_a_default_server_url_is_unchanged(?string $key): void
    {
        $this->configureServers(defaultSignatureKey: $key, otherSignatureKey: null);
        $expected = url(UrlBuilderFactory::create('//', $key)->getUrl('cat.png', ['w' => 5]));

        self::assertSame($expected, glide_url('cat.png')->custom(['w' => 5]));
        self::assertSame($expected, glide_url('cat.png', 'main')->custom(['w' => 5]));
    }

    public function test_an_unknown_server_throws_where_the_url_is_built(): void
    {
        $this->expectException(UnknownServerException::class);

        glide_url('cat.png', 'nope');
    }

    public function test_an_unsigned_url_with_no_manipulations_starts_the_query_with_the_server(): void
    {
        self::assertStringEndsWith('/only-other.png?server=otherserver', glide_url('only-other.png', 'otherserver')->url());
    }

    #[DataProvider('signatureKeys')]
    public function test_a_preset_url_for_another_server_is_served_from_its_source(?string $key): void
    {
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: $key);

        $this->get(glide_url('only-other.png', 'otherserver')->preset('small'))->assertOk();
    }

    #[DataProvider('signatureKeys')]
    public function test_a_custom_url_for_another_server_is_served_from_its_source(?string $key): void
    {
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: $key);

        $this->get(glide_url('only-other.png', 'otherserver')->custom(['w' => 20]))->assertOk();
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function signatureKeys(): array
    {
        return ['signed' => ['other-secret'], 'unsigned' => [null]];
    }

    #[DefineEnvironment('usesImgBaseUrl')]
    #[DataProvider('signatureKeys')]
    public function test_a_url_for_another_server_is_served_under_the_base_url(?string $key): void
    {
        Config::set('glideinabox.base_url', 'img');
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: $key);

        $url = glide_url('only-other.png', 'otherserver')->custom(['w' => 20]);

        self::assertStringContainsString('/img/only-other.png?', $url);
        $this->get($url)->assertOk();
    }

    protected function usesImgBaseUrl(Application $app): void
    {
        // The route prefix is read when the provider boots, before setUp() runs.
        Config::set('glideinabox.base_url', 'img');
    }

    /**
     * @return array<int|string, mixed>
     */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
