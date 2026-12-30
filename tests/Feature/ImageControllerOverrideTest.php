<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/**
 * The route takes its controller when the provider boots, before setUp() runs, so each test sets it before that.
 */
class ImageControllerOverrideTest extends TestCase
{
    #[DefineEnvironment('nameTheController')]
    public function test_the_image_route_uses_the_controller_named_in_the_config(): void
    {
        $this->get('/cat.png')->assertOk()->assertContent('cat.png from the app');
    }

    /**
     * The app's controller can hold its access checks, so the package's own must not serve images in its place.
     */
    #[DefineEnvironment('nameTheControllerAsIn2x')]
    public function test_an_image_request_throws_when_the_controller_has_its_2x_name(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.imageController is now called glideinabox.controller');

        $this->get('/cat.png');
    }

    /**
     * @param Application $app
     */
    protected function nameTheController($app): void
    {
        Config::set('glideinabox.controller', AppImageController::class);
    }

    /**
     * @param Application $app
     */
    protected function nameTheControllerAsIn2x($app): void
    {
        Config::set('glideinabox.imageController', AppImageController::class);
    }
}

class AppImageController extends GlideImageController
{
    public function image(string $path)
    {
        return $path . ' from the app';
    }
}
