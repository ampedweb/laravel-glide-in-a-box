<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use Illuminate\Support\Facades\Config;
use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class GlideImageControllerTest extends TestCase
{
    #[Test]
    public function it_throws_a_403_when_signature_validation_fails(): void
    {
        // Arrange
        Config::set('glideinabox.servers.0.signature_key', 'secret');
        $controller = app(GlideImageController::class);

        // Act
        try {
            $controller->image('foo');
            self::fail('An unsigned request was not refused.');
        } catch (HttpException $e) {
            // Assert
            self::assertSame(403, $e->getStatusCode());
        }
    }

    #[Test]
    public function it_accepts_a_callback_to_handle_failed_signature_verification(): void
    {
        // Arrange
        Config::set('glideinabox.servers.0.signature_key', 'secret');
        $controller = app(GlideImageController::class);
        $controller->setSignatureFailedCallback(function () {return true;});

        // Assert
        // If we "disable" the signature validation, then we should fall through to the next exception.
        $this->expectException(NotFoundHttpException::class);

        // Act
        $controller->image('foo');
    }

    #[Test]
    public function it_throws_a_404_by_default_when_image_not_found(): void
    {
        // Arrange
        $controller = app(GlideImageController::class);
        $controller->setSignatureFailedCallback(function () {return true;});

        // Assert
        // We should get a 404 exception.
        $this->expectException(NotFoundHttpException::class);

        // Act
        $controller->image('foo');
    }

    #[Test]
    public function it_accepts_a_callback_to_handle_file_not_found(): void
    {
        // Arrange
        $controller = app(GlideImageController::class);
        $controller->setSignatureFailedCallback(function () {return true;});
        $controller->setFileNotFoundCallback(function () {return 'hello foo!';});

        // Act
        $response = $controller->image('foo');

        // Assert
        $this->assertEquals('hello foo!', $response);
    }
}
