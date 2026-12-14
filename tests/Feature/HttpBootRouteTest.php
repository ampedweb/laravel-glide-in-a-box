<?php

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Providers\PackageServiceProvider;
use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

use function Orchestra\Testbench\default_skeleton_path;

/**
 * Boots a plain application through the HTTP kernel, as a web request does. Testbench boots through the console
 * kernel, which loads deferred providers, so it cannot show whether the route exists before anything is resolved.
 */
class HttpBootRouteTest extends TestCase
{
    private string $servicesManifest;

    protected function setUp(): void
    {
        parent::setUp();

        // Kept out of the skeleton's bootstrap/cache, which other test runs share.
        $this->servicesManifest = sys_get_temp_dir() . '/glideinabox-services-' . getmypid() . '.php';
        $this->setManifestPath($this->servicesManifest);
    }

    protected function tearDown(): void
    {
        @unlink($this->servicesManifest);
        $this->setManifestPath(null);

        RegisterProviders::flushState();
        HandleExceptions::flushState($this);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    public function test_a_request_matches_the_image_route_before_any_package_service_is_resolved(): void
    {
        $app = Application::configure(basePath: default_skeleton_path())
            ->withProviders([PackageServiceProvider::class])
            // Discovered dev packages resolve the exception handler while they register, as in a real app.
            ->withExceptions()
            ->create();

        $app->make(Kernel::class)->bootstrap();

        $request = Request::create('/img/cat.png');
        $matched = array_find(
            $app->make(Router::class)->getRoutes()->getRoutes(),
            static fn (Route $route): bool => $route->matches($request)
        );

        self::assertSame('glideinabox.image', $matched?->getName());
    }

    private function setManifestPath(?string $path): void
    {
        if ($path === null) {
            putenv('APP_SERVICES_CACHE');
            unset($_ENV['APP_SERVICES_CACHE'], $_SERVER['APP_SERVICES_CACHE']);

            return;
        }

        putenv('APP_SERVICES_CACHE=' . $path);
        $_ENV['APP_SERVICES_CACHE'] = $path;
        $_SERVER['APP_SERVICES_CACHE'] = $path;
    }
}
