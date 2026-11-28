<?php

use AmpedWeb\GlideUrl\FluentUrlBuilder;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use League\Glide\Urls\UrlBuilder;

if (!function_exists('glide_url')) {

    /**
     * @param string|null $path
     *
     * @return FluentUrlBuilder
     */
    function glide_url($path = null)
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

       $fluentUrlBuilder = app(FluentUrlBuilder::class);

        return $fluentUrlBuilder
                ->setPath($path ?? '')
                ->setPathClosure($parsedPathClosure)
                ->setUrlClosure($urlClosure);
    }

}