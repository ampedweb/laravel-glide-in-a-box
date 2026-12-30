<?php

namespace AmpedWeb\GlideInABox\Controller;

use Closure;
use Exception;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use League\Glide\Filesystem\FileNotFoundException;
use League\Glide\Signatures\SignatureException;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Services\GlideSignatureValidationService;
use AmpedWeb\GlideInABox\Interfaces\SignatureValidationServiceInterface;

class GlideImageController extends Controller
{

    protected ?Closure $signatureFailedCallback = null;

    protected ?Closure $fileNotFoundCallback = null;

    public function __construct(
        private readonly ServerDefinitions         $serverDefinitions,
        private readonly ServerFactoryInterface    $glideServerFactory,
        private readonly SignatureFactoryInterface $signatureFactory,
    )
    {
    }


    /**
     * No native return type: subclasses override this method, and an untyped override of a typed parent is fatal.
     *
     * @return mixed The image response, or whatever the file-not-found callback returns, or a response from the
     *               signature-failed callback.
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
            $serverDefinition = $this->requestedServerDefinition();
        } catch (UnknownServerException $e) {
            return $this->imageNotFound($e);
        }

        // The URL builder signs the path with its leading slash, so the same path is validated. Glide's own
        // signature trims it and never showed the difference; an app's own signature might not.
        $signedPath = '/' . ltrim($path, '/');

        $validated = $this->signatureValidationFromDefinition($serverDefinition)
                          ->validate($signedPath, $this->asSent($params), $this->signatureFailedCallback);

        if ($validated instanceof Response) {
            return $validated;
        }

        $glideServer = $this->glideServerFactory->fromServerDefinition($serverDefinition);

        try {
            return $glideServer->getImageResponse($path, $params);
        } catch (FileNotFoundException | Exception $e) {
            return $this->imageNotFound($e);
        }
    }

    /**
     * Middleware can change query values before they get here, as Laravel's own does when it trims them, but the
     * signature was made from the values in the URL. Only the check needs those: the image is made from the changed ones,
     * so a limit an app's middleware sets is kept.
     *
     * PHP reads no more than max_input_vars of the values in the URL. If the web server gave the request more, a value past
     * that limit would reach the image unchecked, so the check then gets the values the image is made from.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function asSent(array $params): array
    {
        $queryString = request()->server->get('QUERY_STRING');
        if (!is_string($queryString) || self::holdsMoreValuesThanPhpReads($queryString)) {
            return $params;
        }

        // PHP warns when it drops a value nested too deep, and Laravel makes that an exception, so a visitor could cause a 500.
        @parse_str($queryString, $sent);

        return array_replace($params, array_intersect_key($sent, $params));
    }

    private static function holdsMoreValuesThanPhpReads(string $queryString): bool
    {
        $separators = str_split((string) ini_get('arg_separator.input'));
        $separatorCount = strlen($queryString) - strlen(str_replace($separators, '', $queryString));

        // PHP has already warned at startup about a value it cannot read whole. Repeated here, it would fail every request.
        return $separatorCount + 1 > @ini_parse_quantity((string) ini_get('max_input_vars'));
    }

    private function signatureValidationFromDefinition(ServerDefinition $serverDefinition): SignatureValidationServiceInterface
    {
        return new GlideSignatureValidationService(
            $this->signatureFactory->forServer($serverDefinition)
        );
    }

    /**
     * @return ServerDefinition The server named by the request's server parameter, or the default when it names none.
     */
    private function requestedServerDefinition(): ServerDefinition
    {
        $key = request()->query('server');

        if (!is_string($key) && $key !== null) {
            throw UnknownServerException::forNonStringKey($key);
        }

        return $this->serverDefinitions->fromServerKey($key);
    }

    private function imageNotFound(Exception $e): mixed
    {
        $callback = $this->fileNotFoundCallback;

        if (is_callable($callback)) {
            return $callback($e);
        }

        abort(404);
    }


    /**
     * @param (Closure(SignatureException): mixed)|null $signatureFailedCallback Return true to serve the image anyway, or
     *                                                                           a response to send. Anything else is a 403.
     */
    public function setSignatureFailedCallback(?Closure $signatureFailedCallback = null): void
    {
        $this->signatureFailedCallback = $signatureFailedCallback;
    }


    public function setFileNotFoundCallback(?Closure $fileNotFoundCallback = null): void
    {
        $this->fileNotFoundCallback = $fileNotFoundCallback;
    }
}
