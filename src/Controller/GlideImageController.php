<?php

namespace AmpedWeb\GlideInABox\Controller;

use Closure;
use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\ServerResolverInterface;
use AmpedWeb\GlideInABox\Services\ImageServer;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use Exception;
use Illuminate\Routing\Controller;
use League\Glide\Filesystem\FileNotFoundException;

class GlideImageController extends Controller
{

    protected ?Closure $signatureFailedCallback = null;

    protected ?Closure $fileNotFoundCallback = null;

    public function __construct(protected readonly ServerResolverInterface $servers)
    {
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
            $server = $this->requestedServer();
        } catch (UnknownServerException $e) {
            return $this->imageNotFound($e);
        }

        // The URL builder signs the path with its leading slash, so the same path is validated. Glide's own
        // signature trims it and never showed the difference; an app's own signature might not.
        $signedPath = '/' . ltrim($path, '/');

        //If we don't pass validation this will "abort" or call our callback if we have one
        $server->signatureValidation()->validate($signedPath, $params, $this->signatureFailedCallback);

        // Built outside the try below: a server that cannot be built is a fault in the app, not a missing image.
        $glide = $server->glide();

        try {
            return $glide->getImageResponse($path, $params);
        } catch (FileNotFoundException | Exception $e) {
            return $this->imageNotFound($e);
        }
    }

    /**
     * @return ImageServer The server named by the request's server parameter, or the default when it names none.
     *
     * @throws UnknownServerException When the parameter names no configured server.
     */
    private function requestedServer(): ImageServer
    {
        $key = request()->query('server');
        if ($key === null || $key === '') {
            return $this->servers->resolve();
        }

        if (!is_string($key)) {
            throw UnknownServerException::forNonStringKey($key);
        }

        return $this->servers->resolve($key);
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
