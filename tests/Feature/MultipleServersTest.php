<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Tests\Concerns\ConfiguresTwoServers;
use AmpedWeb\GlideInABox\Tests\Doubles\ServerNameSignatureFactory;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use League\Glide\Urls\UrlBuilderFactory;
use LogicException;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MultipleServersTest extends ImageTestCase
{
    private const string OTHER_KEY = 'other-secret';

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

    public function test_the_server_parameter_serves_from_that_servers_source(): void
    {
        $this->get('/only-other.png?w=10&server=otherserver')->assertOk();
    }

    public function test_without_the_server_parameter_the_default_server_serves(): void
    {
        $this->get('/only-other.png?w=10')->assertNotFound();
    }

    public function test_a_url_signed_with_the_servers_key_validates_with_server_appended(): void
    {
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: self::OTHER_KEY);

        $this->get($this->signedUrl(self::OTHER_KEY, 'only-other.png', ['w' => '10']) . '&server=otherserver')
            ->assertOk();
    }

    public function test_a_tampered_url_for_a_signed_server_is_forbidden(): void
    {
        $this->configureServers(defaultSignatureKey: null, otherSignatureKey: self::OTHER_KEY);

        $url = $this->signedUrl(self::OTHER_KEY, 'only-other.png', ['w' => '10']);

        $this->get(str_replace('w=10', 'w=11', $url) . '&server=otherserver')->assertForbidden();
    }

    public function test_a_signature_key_of_zero_is_checked_on_every_server(): void
    {
        $this->configureServers(defaultSignatureKey: '0', otherSignatureKey: '0');

        $this->get('/cat.png?w=10')->assertForbidden();
        $this->get('/only-other.png?w=10&server=otherserver')->assertForbidden();
        $this->get($this->signedUrl('0', 'cat.png', ['w' => '10']))->assertOk();
    }

    /**
     * Before every server's signature came from the factory, an app's own signature reached the default server only by
     * rebinding Signature, and never reached the others.
     */
    public function test_a_custom_signature_factory_governs_requests_to_every_server(): void
    {
        app()->instance(SignatureFactoryInterface::class, new ServerNameSignatureFactory());

        $this->get('/cat.png?w=10')->assertForbidden();
        $this->get('/cat.png?w=10&s=signed-for-main')->assertOk();
        $this->get('/only-other.png?w=10&server=otherserver')->assertForbidden();
        $this->get('/only-other.png?w=10&s=signed-for-otherserver&server=otherserver')->assertOk();
    }

    /**
     * A server that cannot be built is a fault in the app, so it must not be reported as a missing image.
     */
    public function test_a_cache_disk_that_cannot_be_used_is_an_error_and_not_a_404(): void
    {
        app()->instance(FilesystemContract::class, $this->createStub(FilesystemContract::class));

        $this->expectException(LogicException::class);

        $this->withoutExceptionHandling()->get('/cat.png?w=10');
    }

    /**
     * @param array<string, mixed> $server
     */
    #[DataProvider('unknownServers')]
    public function test_an_unknown_server_is_not_found(array $server): void
    {
        $this->get('/cat.png?' . http_build_query($server))->assertNotFound();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unknownServers(): array
    {
        return [
            'an unconfigured key' => [['server' => 'nope']],
            'an array' => [['server' => ['x']]],
        ];
    }

    public function test_an_unknown_server_is_not_found_before_its_signature_is_checked(): void
    {
        $this->configureServers(defaultSignatureKey: 'default-secret', otherSignatureKey: self::OTHER_KEY);

        $this->get('/cat.png?server=nope')->assertNotFound();
    }

    public function test_an_unknown_server_goes_to_the_file_not_found_callback(): void
    {
        request()->query->set('server', 'nope');
        $controller = app(GlideImageController::class);
        $controller->setFileNotFoundCallback(fn(\Throwable $e) => 'not found: ' . $e::class);

        $result = $controller->image('cat.png');

        self::assertIsString($result);
        self::assertSame('not found: ' . UnknownServerException::class, $result);
    }

    public function test_an_unknown_server_cannot_start_a_line_of_its_own_in_a_log_the_callback_writes(): void
    {
        $log = storage_path('logs/unknown-server.log');
        Config::set('logging.default', 'single');
        Config::set('logging.channels.single', ['driver' => 'single', 'path' => $log]);
        $this->app?->afterResolving(
            GlideImageController::class,
            static fn (GlideImageController $controller) => $controller->setFileNotFoundCallback(static function (\Throwable $e) {
                report($e);

                return response('', 404);
            })
        );

        try {
            $this->get('/cat.png?server=' . rawurlencode("x\nproduction.ERROR: forged"))->assertNotFound();

            $written = (string) file_get_contents($log);
            self::assertStringContainsString('production.ERROR: forged', $written);
            self::assertDoesNotMatchRegularExpression('/^production\.ERROR: forged/m', $written);
        } finally {
            @unlink($log);
        }
    }

    public function test_a_server_parameter_that_is_not_a_string_goes_to_the_callback_saying_so(): void
    {
        request()->query->set('server', ['x']);
        $controller = app(GlideImageController::class);
        $controller->setFileNotFoundCallback(fn(\Throwable $e) => $e->getMessage());

        $result = $controller->image('cat.png');

        self::assertSame('The server query parameter must be a server_key string, array given.', $result);
    }

    public function test_an_unknown_server_without_a_callback_aborts_with_404(): void
    {
        request()->query->set('server', 'nope');

        $this->expectException(NotFoundHttpException::class);

        app(GlideImageController::class)->image('cat.png');
    }

    /**
     * Regression check: ConvertEmptyStringsToNull already turns server= into null, which http_build_query drops from
     * the signature, so this passed before multiple servers too.
     */
    public function test_an_empty_server_parameter_means_the_default_server(): void
    {
        $this->configureServers(defaultSignatureKey: 'default-secret', otherSignatureKey: null);

        $this->get($this->signedUrl('default-secret', 'cat.png', ['w' => '10']) . '&server=')->assertOk();
    }

    public function test_each_server_caches_its_own_image_for_the_same_path(): void
    {
        $default = $this->get('/cat.png?w=7')->assertOk()->streamedContent();
        $other = $this->get('/cat.png?w=7&server=otherserver')->assertOk()->streamedContent();

        self::assertNotSame($default, $other);
        self::assertSame([7, 3], array_slice((array) getimagesizefromstring($other), 0, 2));
        self::assertNotEmpty(Storage::allFiles('.cache/otherserver'));
    }

    #[DefineEnvironment('usesImgBaseUrl')]
    public function test_a_non_default_server_serves_under_the_base_url(): void
    {
        Config::set('glideinabox.base_url', 'img');

        $this->get('/img/only-other.png?w=10&server=otherserver')->assertOk();
    }

    protected function usesImgBaseUrl(Application $app): void
    {
        // The route prefix is read when the provider boots, before setUp() runs.
        Config::set('glideinabox.base_url', 'img');
    }


    /**
     * @param array<string, string> $params
     */
    private function signedUrl(string $key, string $path, array $params): string
    {
        return UrlBuilderFactory::create('/', $key)->getUrl($path, $params);
    }

}
