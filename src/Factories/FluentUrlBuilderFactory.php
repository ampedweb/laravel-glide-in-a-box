<?php

namespace AmpedWeb\GlideInABox\Factories;

use Illuminate\Support\Str;
use League\Glide\Urls\UrlBuilder;
use AmpedWeb\GlideUrl\FluentUrlBuilder;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;

readonly class FluentUrlBuilderFactory
{
    public function __construct(
        private ServerDefinitions         $definitions,
        private SignatureFactoryInterface $signatures,
        private string                    $baseUrl,
    )
    {
    }

    private function makeUrlBuilder(ServerDefinition $definition): UrlBuilder
    {
        return new UrlBuilder('/' . $this->baseUrl . '/', $this->signatures->forServer($definition));
    }

    public function fromServerKey(?string $key = null): FluentUrlBuilder
    {
        $definition = $this->definitions->fromServerKey($key);

        return (new FluentUrlBuilder($this->makeUrlBuilder($definition)))
            ->setPathClosure(self::pathWithinSource(...))
            ->setUrlClosure(static fn (string $url): string => self::absoluteUrl($url, $definition));
    }

    /**
     * Storage::url() gives /storage/... on the default disk and APP_URL/storage/... on the public one, and Windows gives
     * backslashes; the source wants none of them. A URL on another host is not this app's, so it is left alone.
     */
    private static function pathWithinSource(string $path): string
    {
        $appUrl = config('app.url');
        $publicDiskUrl = (is_string($appUrl) ? rtrim($appUrl, '/') : '') . '/storage/';

        return str_replace('\\', '/', Str::chopStart($path, [$publicDiskUrl, '/storage/']));
    }

    /**
     * The builder has already signed the URL, so the server parameter stays out of the signature.
     */
    private static function absoluteUrl(string $url, ServerDefinition $definition): string
    {
        if ($definition->isDefault) {
            return url($url);
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return url($url . $separator . http_build_query(['server' => $definition->key->value]));
    }
}
