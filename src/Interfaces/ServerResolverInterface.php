<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Interfaces;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Services\ImageServer;

interface ServerResolverInterface
{
    /**
     * @param string|null $key A server_key, or null for the default server.
     *
     * @throws UnknownServerException When no server is configured with that server_key.
     */
    public function resolve(?string $key = null): ImageServer;
}
