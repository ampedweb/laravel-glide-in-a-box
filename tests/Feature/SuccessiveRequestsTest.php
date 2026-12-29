<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Tests\ImageTestCase;

/**
 * One application can answer many requests: a feature test does, and so can Laravel Octane when something resolves
 * the server factory as the worker starts. Each response must answer its own request.
 */
class SuccessiveRequestsTest extends ImageTestCase
{
    public function test_a_visitor_without_a_cached_image_gets_it_after_one_who_had_it_cached(): void
    {
        $this->get('/cat.png?w=10', self::imageCachedHeader())->assertStatus(304);

        $this->get('/cat.png?w=10')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_a_visitor_with_a_cached_image_gets_304_when_the_server_factory_was_resolved_before_the_request(): void
    {
        app(ServerFactoryInterface::class);

        $this->get('/cat.png?w=10', self::imageCachedHeader())->assertStatus(304);
    }

    /**
     * @return array<string, string>
     */
    private static function imageCachedHeader(): array
    {
        return ['If-Modified-Since' => gmdate('D, d M Y H:i:s', time() + 60) . ' GMT'];
    }
}
