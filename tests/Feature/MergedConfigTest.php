<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Providers\PackageServiceProvider;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;

/**
 * An app as installed, with no config of its own set by the test base class.
 */
class MergedConfigTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PackageServiceProvider::class];
    }

    public function test_an_app_that_has_not_published_the_config_serves_one_default_server_under_img(): void
    {
        self::assertSame('img', config('glideinabox.base_url'));
        self::assertSame('default', app(ServerDefinitions::class)->default()->key->value);
        self::assertSame('img/{path}', Route::getRoutes()->getByName('glideinabox.image')?->uri());
        self::assertSame('/img/cat.png', parse_url(glide_url('cat.png')->url(), PHP_URL_PATH));
    }

    public function test_a_flat_config_published_before_the_servers_list_throws_where_it_is_first_used(): void
    {
        // The merge keeps an app's own top-level keys beside the shipped servers list.
        Config::set('glideinabox.signature_key', 'secret');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.signature_key is a server setting');

        glide_url('cat.png');
    }
}
