<?php

use AmpedWeb\GlideUrl\FluentUrlBuilder;
use AmpedWeb\GlideInABox\Factories\FluentUrlBuilderFactory;
use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;

if (!function_exists('glide_url')) {

    /**
     * @param string|null $path
     * @param string|null $server The server_key of the server to serve from; null for the default server.
     *
     * @return FluentUrlBuilder
     *
     * @throws UnknownServerException When no server has that server_key.
     */
    function glide_url($path = null, ?string $server = null): FluentUrlBuilder
    {

        return app(FluentUrlBuilderFactory::class)
            ->fromServerKey($server)
            ->setPath($path ?? '');

    }

}
