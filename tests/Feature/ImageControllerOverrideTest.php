<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Config;

class ImageControllerOverrideTest extends TestCase
{
    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        // The route takes its controller when the provider boots, before setUp() runs.
        Config::set('glideinabox.imageController', AppImageController::class);
    }

    public function test_the_image_route_uses_the_controller_named_in_the_config(): void
    {
        $this->get('/cat.png')->assertOk()->assertContent('cat.png from the app');
    }
}

class AppImageController extends GlideImageController
{
    public function image(string $path)
    {
        return $path . ' from the app';
    }
}
