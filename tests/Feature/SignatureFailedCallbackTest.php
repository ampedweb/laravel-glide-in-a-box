<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What an app's callback returns decides what a request with a bad signature gets. Anything but a clear yes must
 * block the image, so that a mistake in a callback cannot serve it.
 */
class SignatureFailedCallbackTest extends ImageTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Config::set('glideinabox.servers.0.signature_key', 'secret');
    }

    #[DataProvider('refusals')]
    public function test_a_callback_that_does_not_return_true_or_a_response_gives_403(Closure $callback): void
    {
        $this->useSignatureFailedCallback($callback);

        $this->get('/cat.png?w=10')->assertForbidden();
    }

    /**
     * @return array<string, array{Closure}>
     */
    public static function refusals(): array
    {
        return [
            'false' => [static fn (): bool => false],
            'nothing' => [static function (): void {
            }],
            'a truthy value that is not true' => [static fn (): string => 'yes'],
        ];
    }

    public function test_a_response_from_the_callback_is_sent_in_place_of_the_image(): void
    {
        $this->useSignatureFailedCallback(static fn (): RedirectResponse => new RedirectResponse('/sign-in'));

        $this->get('/cat.png?w=10')->assertRedirect('/sign-in');
    }

    public function test_a_callback_that_returns_true_serves_the_image(): void
    {
        $this->useSignatureFailedCallback(static fn (): bool => true);

        $this->get('/cat.png?w=10')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_a_request_with_a_valid_signature_never_reaches_the_callback(): void
    {
        $this->useSignatureFailedCallback(static fn (): bool => false);

        $this->get(glide_url('cat.png')->custom(['w' => 10]))->assertOk();
    }

    private function useSignatureFailedCallback(Closure $callback): void
    {
        app()->afterResolving(
            GlideImageController::class,
            static fn (GlideImageController $controller) => $controller->setSignatureFailedCallback($callback)
        );
    }
}
