<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Services;

use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideUrl\FluentUrlBuilder;
use Closure;
use Illuminate\Support\Str;
use League\Glide\Server;
use League\Glide\Signatures\SignatureInterface;
use League\Glide\Urls\UrlBuilder;

/**
 * One configured image server and the objects that serve it, each built the first time it is asked for.
 */
final class ImageServer
{
    private ?Server $glide = null;

    private ?GlideSignatureValidationService $signatureValidation = null;

    private ?UrlBuilder $urlBuilder = null;

    /**
     * @param SignatureInterface            $signature        Signs this server's URLs and validates its requests.
     * @param Closure(ServerDefinition): Server $buildGlideServer
     * @param string                        $baseUrl          The top-level base_url, which every server shares.
     */
    public function __construct(
        public readonly ServerDefinition $definition,
        private readonly SignatureInterface $signature,
        private readonly Closure $buildGlideServer,
        private readonly string $baseUrl,
    ) {
    }

    public function glide(): Server
    {
        return $this->glide ??= ($this->buildGlideServer)($this->definition);
    }

    public function signatureValidation(): GlideSignatureValidationService
    {
        return $this->signatureValidation ??= new GlideSignatureValidationService($this->signature);
    }

    public function urlBuilder(): UrlBuilder
    {
        return $this->urlBuilder ??= new UrlBuilder('/' . $this->baseUrl . '/', $this->signature);
    }

    /**
     * A new builder on every call, because a builder keeps the path and parameters it is given.
     */
    public function fluentUrlBuilder(): FluentUrlBuilder
    {
        return (new FluentUrlBuilder($this->urlBuilder()))
            ->setPathClosure(self::pathWithinSource(...))
            ->setUrlClosure($this->absoluteUrl(...));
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
    private function absoluteUrl(string $url): string
    {
        if ($this->definition->isDefault) {
            return url($url);
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return url($url . $separator . http_build_query(['server' => $this->definition->key->value]));
    }
}
