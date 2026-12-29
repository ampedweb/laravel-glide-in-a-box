<?php


namespace AmpedWeb\GlideInABox\Services;


use League\Glide\Signatures\SignatureInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureValidationServiceInterface;
use Closure;
use League\Glide\Signatures\SignatureException;
use Symfony\Component\HttpFoundation\Response;

class GlideSignatureValidationService implements SignatureValidationServiceInterface
{

    protected SignatureInterface $signature;

    public function __construct(SignatureInterface $signature)
    {
        $this->signature = $signature;
    }


    /**
     * @param array<string, mixed>                     $params
     * @param (Closure(SignatureException): mixed)|null $callback
     */
    public function validate(string $path, array $params = [], ?Closure $callback = null): Response|true
    {

        try {
            // Validate HTTP signature
            $this->signature->validateRequest($path, $params);

        } catch (SignatureException $e) {

            $result = $callback instanceof Closure ? $callback($e) : null;

            if ($result === true || $result instanceof Response) {
                return $result;
            }

            abort(403);
        }

        return true;

    }

}
