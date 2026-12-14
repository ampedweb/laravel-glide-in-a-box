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
     * The one signature a server uses both to sign URLs and to validate requests, so the two cannot disagree.
     */
    public function forServer(ServerDefinition $definition): SignatureInterface;
}
