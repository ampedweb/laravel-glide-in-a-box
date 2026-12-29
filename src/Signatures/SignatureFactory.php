<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Signatures;

use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Glide\Signatures\SignatureInterface;
use League\Glide\Signatures\SignatureFactory as GlideSignatureFactory;

/**
 * Glide's own signature for a server with a signature_key, and no signing for a server without one.
 */
final class SignatureFactory implements SignatureFactoryInterface
{
    public function forServer(ServerDefinition $definition): SignatureInterface
    {
        return $definition->signatureKey === null
            ? new AlwaysValidSignature()
            : GlideSignatureFactory::create($definition->signatureKey);
    }
}
