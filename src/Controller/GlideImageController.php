<?php

namespace AmpedWeb\GlideInABox\Controller;

use Closure;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;
use AmpedWeb\GlideInABox\Support\GlideConfig;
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

        //If we don't pass validation this will "abort" or call our callback if we have one
        $this->signatureValidation->validate($path, $params, $this->signatureFailedCallback);

        try {
            return $this->server->getImageResponse($path, $params);
        } catch (FileNotFoundException | Exception $e) {
            $callback = $this->fileNotFoundCallback;

            if (is_callable($callback)) {
                return $callback($e);
            }

            abort(404);
        }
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
