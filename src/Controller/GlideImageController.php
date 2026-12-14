<?php

namespace AmpedWeb\GlideInABox\Controller;

use Closure;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;
use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use Exception;
use Illuminate\Routing\Controller;
use League\Glide\Filesystem\FileNotFoundException;
use League\Glide\Server;

class GlideImageController extends Controller
{

    protected Server $server;

    protected GlideSignatureValidationService $signatureValidation;

    protected ?Closure $signatureFailedCallback = null;

    protected ?Closure $fileNotFoundCallback = null;

    public function __construct(Server $server, GlideSignatureValidationService $signatureValidation)
    {
        $this->server = $server;
        $this->signatureValidation = $signatureValidation;
    }


    /**
     * No native return type: subclasses override this method, and an untyped override of a typed parent is fatal.
     *
     * @return mixed The image response, or whatever the file-not-found callback returns.
     */
    public function image(string $path)
    {

        if ($pathPrefix = GlideConfig::baseUrl()) {
            $path = '/' . $pathPrefix . '/' . $path;
        }

        // Glide parameters are always named; integer keys can only come from a hand-made URL.
        $params = array_filter(request()->query->all(), 'is_string', ARRAY_FILTER_USE_KEY);
        // glide_url() appends the server parameter after signing, so it is never part of the signature.
        unset($params['server']);

        try {
            $definition = $this->requestedServer();
        } catch (UnknownServerException $e) {
            return $this->imageNotFound($e);
        }

        // The default server keeps the injected instances, so subclasses that pass their own still use them.
        [$server, $signatureValidation] = $definition === null
            ? [$this->server, $this->signatureValidation]
            : [
                app(ServerResolverInterface::class)->resolveServerByKey($definition->key->value),
                new GlideSignatureValidationService($definition->signature()),
            ];

        //If we don't pass validation this will "abort" or call our callback if we have one
        $signatureValidation->validate($path, $params, $this->signatureFailedCallback);

        try {
            return $server->getImageResponse($path, $params);
        } catch (FileNotFoundException | Exception $e) {
            return $this->imageNotFound($e);
        }
    }

    /**
     * @return ServerDefinition|null The server named by the request's server parameter, or null for the default.
     *
     * @throws UnknownServerException When the parameter names no configured server.
     */
    private function requestedServer(): ?ServerDefinition
    {
        $key = request()->query('server');
        if ($key === null || $key === '') {
            return null;
        }

        if (!is_string($key)) {
            throw UnknownServerException::forKey(get_debug_type($key));
        }

        $definition = app(ServerDefinitions::class)->get($key);

        return $definition->isDefault ? null : $definition;
    }

    private function imageNotFound(Exception $e): mixed
    {
        $callback = $this->fileNotFoundCallback;

        if (is_callable($callback)) {
            return $callback($e);
        }

        abort(404);
    }


    public function setSignatureFailedCallback(?Closure $signatureFailedCallback = null): void
    {
        $this->signatureFailedCallback = $signatureFailedCallback;
    }


    public function setFileNotFoundCallback(?Closure $fileNotFoundCallback = null): void
    {
        $this->fileNotFoundCallback = $fileNotFoundCallback;
    }
}
