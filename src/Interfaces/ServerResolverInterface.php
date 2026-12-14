<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Interfaces;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use League\Glide\Server;

interface ServerResolverInterface
{
    /**
     * @throws UnknownServerException When no server is configured with that server_key.
     */
    public function resolveServerByKey(string $key): Server;
}
