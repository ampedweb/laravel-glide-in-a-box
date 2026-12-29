<?php

namespace AmpedWeb\GlideInABox\Providers;

use AmpedWeb\GlideInABox\Support\GlideConfig;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Foundation\Application;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\FilesystemOperator;
use LogicException;
use AmpedWeb\GlideInABox\Services\ServerResolver;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Signatures\SignatureFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;

class PackageServiceProvider extends ServiceProvider
{

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [
                    __DIR__ . '/../config/glideinabox.php' => config_path('glideinabox.php'),
                ],
                'glideinabox'
            );
        }
    }

    /**
     * Register services.
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/glideinabox.php', 'glideinabox');

        $this->app->singleton(ServerDefinitions::class, function () {
            return ServerDefinitions::fromConfig((array) config('glideinabox'));
        });

        // bindIf and singletonIf: these two are what an app replaces, and it can register its own before this.
        $this->app->bindIf(SignatureFactoryInterface::class, SignatureFactory::class);

        $this->app->singletonIf(ServerResolverInterface::class, function (Application $app) {
            return new ServerResolver(
                $app->make(ServerDefinitions::class),
                $app->make(SignatureFactoryInterface::class),
                $app->make(ResponseFactory::class, ['request' => app('request')]),
                fn (): mixed => $this->cacheFilesystem($app->make(Filesystem::class)),
                GlideConfig::baseUrl()
            );
        });
    }

    /**
     * The disk contract has no getDriver(); checking for the method rather than a class keeps custom disks
     * registered with Storage::extend() working.
     */
    private function cacheFilesystem(Filesystem $disk): FilesystemOperator
    {
        if (! $disk instanceof FilesystemAdapter) {
            throw new LogicException(
                'The default filesystem disk must provide getDriver() to be used as the Glide cache.'
            );
        }

        return $disk->getDriver();
    }
}
