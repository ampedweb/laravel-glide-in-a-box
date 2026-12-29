<?php

namespace AmpedWeb\GlideInABox\Factories;

use Closure;
use League\Glide\Server;
use League\Glide\ServerFactory as GlideServerFactory;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemOperator;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Flysystem\Local\LocalFilesystemAdapter;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;

readonly class ServerFactory implements ServerFactoryInterface
{

    /**
     * @param Closure(): ResponseFactory $responseFactory Called for each server, not once: a response factory answers
     *                                                    one request, and this object can outlive it.
     */
    public function __construct(
        private Closure            $responseFactory,
        private FilesystemOperator $cacheDriver,
        private string             $baseUrl,
    )
    {
    }

    public function fromServerDefinition(ServerDefinition $definition): Server
    {
        $serverConfig = [
                'response' => ($this->responseFactory)(),
                'source' => new Filesystem(new LocalFilesystemAdapter($definition->source)),
                'cache' => $this->cacheDriver,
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

        return GlideServerFactory::create($serverConfig);
    }
}