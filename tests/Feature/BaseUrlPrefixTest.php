<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Illuminate\Support\Facades\Config;

class BaseUrlPrefixTest extends ImageTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // The parent resets base_url to '' after boot; the URL builder reads it lazily, so set it again.
        Config::set('glideinabox.base_url', 'img');
    }

    protected function defineEnvironment($app): void
    {
        // The route prefix is read when the provider boots, before setUp() runs.
        Config::set('glideinabox.base_url', 'img');
    }

    public function test_images_are_served_under_the_base_url_prefix(): void
    {
        $url = glide_url('cat.png')->url();

        self::assertSame('/img/cat.png', parse_url($url, PHP_URL_PATH));

        $this->get($url)->assertOk();
    }
}
