<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Response\ResponseFactory;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An app can bind its own response factory to keep its images out of shared caches. Ignoring it would send them out as
 * public, with no error.
 */
class ResponseFactoryOverrideTest extends ImageTestCase
{
    public function test_an_apps_own_response_factory_makes_the_image_response(): void
    {
        app()->bind(ResponseFactory::class, PrivateResponseFactory::class);

        $response = $this->get('/cat.png?w=10')->assertOk();

        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }
}

class PrivateResponseFactory extends ResponseFactory
{
    public function create(FilesystemOperator $cache, $path): StreamedResponse
    {
        return parent::create($cache, $path)->setPrivate();
    }
}
