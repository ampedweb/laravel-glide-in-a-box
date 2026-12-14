<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Services;

use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use Closure;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Glide\Server;
use League\Glide\ServerFactory;

/**
 * Gives each configured server as one ImageServer, built the first time it is asked for. The cache is per instance,
 * not static: a static cache would outlive the application and keep serving one request's response factory and
 * config.
 */
final class ServerResolver implements ServerResolverInterface
{
    /**
     * @var array<string, ImageServer>
     */
    private array $servers = [];

    /**
     * @param Closure(): mixed $cacheDriver The default disk's Flysystem driver, shared by every server. It is
     *                                      asked for only when a Glide server is built, so building a URL never
     *                                      needs the disk.
     * @param string           $baseUrl     The top-level base_url, which every server strips from the request path.
     */
    public function __construct(
        private readonly ServerDefinitions $definitions,
        private readonly SignatureFactoryInterface $signatures,
        private readonly ResponseFactory $responseFactory,
        private readonly Closure $cacheDriver,
        private readonly string $baseUrl,
    ) {
    }

    public function resolve(?string $key = null): ImageServer
    {
        $definition = $key === null ? $this->definitions->default() : $this->definitions->get($key);

        return $this->servers[$definition->key->value] ??= new ImageServer(
            $definition,
            $this->signatures->forServer($definition),
            $this->buildGlideServer(...),
            $this->baseUrl,
        );
    }

    private function buildGlideServer(ServerDefinition $definition): Server
    {
        $serverConfig = [
            'response' => $this->responseFactory,
            'source' => new Filesystem(new LocalFilesystemAdapter($definition->source)),
            'cache' => ($this->cacheDriver)(),
            'cache_path_prefix' => $definition->cachePathPrefix(),
            'base_url' => $this->baseUrl,
        ] + $definition->glideOptions();

        if ($definition->watermarks !== null) {
            $serverConfig['watermarks'] = new Filesystem(
                $definition->watermarks instanceof FilesystemAdapter
                    ? $definition->watermarks
                    : new LocalFilesystemAdapter($definition->watermarks)
            );
            $serverConfig['watermarks_path_prefix'] = $definition->watermarksPathPrefix;
        }

        return ServerFactory::create($serverConfig);
    }
}
