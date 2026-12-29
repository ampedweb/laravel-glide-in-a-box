<?php


namespace AmpedWeb\GlideInABox\Interfaces;

use Closure;
use League\Glide\Signatures\SignatureException;
use Symfony\Component\HttpFoundation\Response;

interface SignatureValidationServiceInterface
{
    /**
     * @param array<string, mixed>                     $params
     * @param (Closure(SignatureException): mixed)|null $callback Called when the signature is not valid.
     *
     * @return Response|true True to serve the image: the signature is valid, or the callback returned true. A response
     *                       the callback returned is sent in its place. Anything else it returns aborts with 403.
     */
    public function validate(string $path, array $params, ?Closure $callback = null): Response|true;
}
