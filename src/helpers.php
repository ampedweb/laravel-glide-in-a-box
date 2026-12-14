<?php

use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideUrl\FluentUrlBuilder;

if (!function_exists('glide_url')) {

    /**
     * @param string|null $path
     * @param string|null $server The server_key of the server to serve from; null for the default server.
     *
     * @return FluentUrlBuilder
     *
     * @throws \AmpedWeb\GlideInABox\Exceptions\UnknownServerException When no server has that server_key.
     */
    function glide_url($path = null, ?string $server = null)
    {
        return app(ServerResolverInterface::class)
            ->resolve($server)
            ->fluentUrlBuilder()
            ->setPath($path ?? '');
    }

}
