<?php


namespace AmpedWeb\GlideInABox\Interfaces;

use Closure;
use League\Glide\Signatures\SignatureException;

interface SignatureValidationServiceInterface
{
    /**
     * @param array<string, mixed> $params
     * @param (Closure(SignatureException): (Closure|bool))|null $callback
     */
    public function validate(string $path, array $params, ?Closure $callback = null): Closure | bool;
}
