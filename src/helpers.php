<?php

use AmpedWeb\GlideInABox\Support\GlideConfig;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideUrl\FluentUrlBuilder;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;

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

        $parsedPathClosure = function (string $path): Stringable {
            $parsedPath = $path;
            if (Str::startsWith($parsedPath, '/storage/')) {
                $parsedPath = Str::replaceFirst('/storage/', '', $parsedPath);
            }
            return Str::of($parsedPath)->replace('\\', '/');
        };

        $urlClosure = function (string $url): string {
          return url($url);
        };

        $definition = $server === null ? null : app(ServerDefinitions::class)->get($server);

        if ($definition === null || $definition->isDefault) {
            $fluentUrlBuilder = app(FluentUrlBuilder::class);
        } else {
            $fluentUrlBuilder = new FluentUrlBuilder($definition->urlBuilder(GlideConfig::baseUrl()));
            // The builder has already signed the URL, so the server parameter stays out of the signature.
            $urlClosure = function (string $url) use ($definition): string {
                $separator = str_contains($url, '?') ? '&' : '?';

                return url($url . $separator . http_build_query(['server' => $definition->key->value]));
            };
        }

        return $fluentUrlBuilder
                ->setPath($path ?? '')
                ->setPathClosure($parsedPathClosure)
                ->setUrlClosure($urlClosure);
    }

}
