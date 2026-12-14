<?php

namespace AmpedWeb\GlideInABox\Tests;

use Orchestra\Testbench\Attributes\WithConfig;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use AmpedWeb\GlideInABox\Providers\PackageServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

/**
 * Not deferred, so it applies before the provider registers, as an app's published config does: the merge keeps
 * this base_url over the shipped img, and a test's #[DefineEnvironment] can still change it before the route is
 * registered.
 */
#[WithConfig('glideinabox.base_url', '', defer: false)]
class TestCase extends OrchestraTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Artisan::call('storage:link');

        Config::set('glideinabox.servers.0.max_image_size', 50 * 50);
    }

    protected function getPackageProviders($app): array
    {
        return [PackageServiceProvider::class];
    }
}
