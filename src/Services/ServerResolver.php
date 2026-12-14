<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Services;

use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Glide\Server;
use League\Glide\ServerFactory;

/**
 * Builds each configured Glide server the first time it is asked for. The cache is per instance, not static: a
 * static cache would outlive the application and keep serving one request's response factory and config.
 */
final class ServerResolver implements ServerResolverInterface
{
    /**
     * @var array<string, Server>
     */
    private array $servers = [];

    /**
     * @param mixed  $cache   The default disk's Flysystem driver, shared by every server.
     * @param string $baseUrl The top-level base_url, which every server strips from the request path.
     */
    public function __construct(
        private readonly ServerDefinitions $definitions,
        private readonly ResponseFactory $responseFactory,
        private readonly mixed $cache,
        private readonly string $baseUrl,
    ) {
    }

    public function resolveServerByKey(string $key): Server
    {
        return $this->servers[$key] ??= $this->build($this->definitions->get($key));
    }

    private function build(ServerDefinition $definition): Server
    {
        $serverConfig = [
            'response' => $this->responseFactory,
            'source' => new Filesystem(new LocalFilesystemAdapter($definition->source)),
            'cache' => $this->cache,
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
