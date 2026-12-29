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
     * Storage::url() gives /storage/... paths, and Windows gives backslashes; the source wants neither.
     */
    private static function pathWithinSource(string $path): string
    {
        $withoutStorage = Str::startsWith($path, '/storage/') ? Str::replaceFirst('/storage/', '', $path) : $path;

        return str_replace('\\', '/', $withoutStorage);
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
