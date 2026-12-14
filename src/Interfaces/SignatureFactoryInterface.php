<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Interfaces;

use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Glide\Signatures\SignatureInterface;

/**
 * Bind your own implementation to replace how every server signs its URLs and validates its requests.
 */
interface SignatureFactoryInterface
{
    /**
     * The one signature a server uses both to sign URLs and to validate requests, so the two use one algorithm and
     * one key. Both calls get the same path, with base_url and a leading slash (/img/cat.png). The parameters differ
     * in type: addSignature() gets them as the caller wrote them, validateRequest() gets them as strings from the
     * query, so compare them as strings, as http_build_query() does.
     */
    public function forServer(ServerDefinition $definition): SignatureInterface;
}
