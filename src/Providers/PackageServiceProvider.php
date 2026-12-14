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
use League\Glide\Server;
use League\Glide\Urls\UrlBuilder;
use LogicException;
use AmpedWeb\GlideInABox\Signatures\AlwaysValidSignature;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;
use AmpedWeb\GlideInABox\Services\ServerResolver;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;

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

        $this->app->singleton(ServerDefinitions::class, function () {
            return ServerDefinitions::fromConfig((array) config('glideinabox'));
        });

        $this->app->singleton(ServerResolverInterface::class, function (Application $app) {
            return new ServerResolver(
                $app->make(ServerDefinitions::class),
                $app->make(ResponseFactory::class, ['request' => app('request')]),
                $this->cacheFilesystem($app->make(Filesystem::class)),
                GlideConfig::baseUrl()
            );
        });

        $this->app->singleton(Server::class, function (Application $app) {
            return $app->make(ServerResolverInterface::class)->resolveServerByKey($this->defaultServer()->key->value);
        });

        $this->app->singleton(Signature::class, function () {
            return new Signature($this->defaultServer()->signatureKey ?? '');
        });

        // Built from Signature::class rather than ServerDefinition::signature() so an app that rebinds Signature
        // still changes how the default server validates.
        $this->app->singleton(GlideSignatureValidationService::class, function () {

            $signature = empty($this->defaultServer()->signatureKey)
                ? new AlwaysValidSignature
                : $this->app->make(Signature::class);

            return new GlideSignatureValidationService($signature);
        });

        $this->app->singleton(UrlBuilder::class, function () {
            return $this->defaultServer()->urlBuilder(GlideConfig::baseUrl());
        });

        $this->app->bind(
            FluentUrlBuilder::class,
            function (Application $app) {
                return new FluentUrlBuilder($app->make(UrlBuilder::class));
            }
        );
    }

    private function defaultServer(): ServerDefinition
    {
        return $this->app->make(ServerDefinitions::class)->default();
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
            ServerResolverInterface::class,
            ServerDefinitions::class,
            FluentUrlBuilder::class,
            UrlBuilder::class,
            Signature::class,
            GlideSignatureValidationService::class,
        ];
    }
}
