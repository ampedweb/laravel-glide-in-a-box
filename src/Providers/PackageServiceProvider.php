<?php

namespace AmpedWeb\GlideInABox\Providers;

use League\Glide\Signatures\Signature;
use AmpedWeb\GlideUrl\FluentUrlBuilder;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Foundation\Application;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem as LeagueFilesSystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Glide\Server;
use League\Glide\ServerFactory;
use League\Glide\Urls\UrlBuilder;
use League\Glide\Urls\UrlBuilderFactory;
use LogicException;
use AmpedWeb\GlideInABox\Signatures\AlwaysValidSignature;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;

class PackageServiceProvider extends ServiceProvider implements DeferrableProvider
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

        $this->app->singleton(Signature::class, function () {
            return new Signature(GlideConfig::signatureKey() ?? '');
        });

        $this->app->singleton(GlideSignatureValidationService::class, function () {

            $signature = empty(GlideConfig::signatureKey()) ? new AlwaysValidSignature : $this->app->make(Signature::class);

            return new GlideSignatureValidationService($signature);
        });


        $this->app->singleton(UrlBuilder::class, function () {
            return UrlBuilderFactory::create(
                '/' . GlideConfig::baseUrl() . '/',
                GlideConfig::signatureKey()
            );
        });

        $this->app->bind(
            FluentUrlBuilder::class,
            function (Application $app) {
                return new FluentUrlBuilder($app->make(UrlBuilder::class));
            }
        );

        $this->app->singleton(
            Server::class,
            function (Application $app) {
                $sourceFileSystem = new LeagueFilesSystem(
                    new LocalFilesystemAdapter(GlideConfig::sourcePath())
                );

                $serverConfig = [
                    'response' => $app->make(
                        ResponseFactory::class,
                        ['request' => app('request')]
                    ),
                    'source' => $sourceFileSystem,
                    'cache' => $this->cacheFilesystem($app->make(Filesystem::class)),
                    'cache_path_prefix' => config('glideinabox.cache_path_prefix', '.cache'),
                    'base_url' => config('glideinabox.base_url', 'img'),
                    'defaults' => config('glideinabox.defaults', []),
                    'presets' => config('glideinabox.presets', []),
                    'driver' => config('glideinabox.driver', 'gd'),
                    'group_cache_in_folders' => config('glideinabox.group_cache_in_folders', true),
                    'max_image_size' => config('glideinabox.max_image_size', null),
                ];

                $watermarkFilesystemPath = GlideConfig::watermarks();
                if ($watermarkFilesystemPath !== null) {
                    if ($watermarkFilesystemPath instanceof FilesystemAdapter) {
                        $serverConfig['watermarks'] = new LeagueFilesSystem($watermarkFilesystemPath);
                    } else {
                        $serverConfig['watermarks'] = new LeagueFilesSystem(new LocalFilesystemAdapter($watermarkFilesystemPath));
                    }
                    $serverConfig['watermarks_path_prefix'] = config(
                        'glideinabox.watermarks_path_prefix',
                        '.watermarks'
                    );
                }

                return ServerFactory::create($serverConfig);
            }
        );


    }

    /**
     * The disk contract has no getDriver(); checking for the method rather than a class keeps custom disks
     * registered with Storage::extend() working.
     */
    private function cacheFilesystem(Filesystem $disk): mixed
    {
        if (!method_exists($disk, 'getDriver')) {
            throw new LogicException(
                'The default filesystem disk must provide getDriver() to be used as the Glide cache.'
            );
        }

        return $disk->getDriver();
    }

    /**
     * Get the services provided by the provider.
     *
     * @return list<class-string>
     */
    public function provides(): array
    {
        return [
            Server::class,
            FluentUrlBuilder::class,
            UrlBuilder::class,
            Signature::class,
            GlideSignatureValidationService::class,
        ];
    }
}
