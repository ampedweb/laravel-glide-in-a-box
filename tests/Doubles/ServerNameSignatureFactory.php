<?php

namespace AmpedWeb\GlideInABox\Tests\Doubles;

use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Glide\Signatures\SignatureException;
use League\Glide\Signatures\SignatureInterface;

/**
 * An app's own signature factory: every server signs with, and accepts only, s=signed-for-<server_key>. Nothing
 * like Glide's signature, so a test can tell which one was used.
 */
final class ServerNameSignatureFactory implements SignatureFactoryInterface
{
    public function forServer(ServerDefinition $definition): SignatureInterface
    {
        return new class ('signed-for-' . $definition->key->value) implements SignatureInterface {
            public function __construct(private readonly string $expected)
            {
            }

            public function addSignature(string $path, array $params): array
            {
                return $params + ['s' => $this->expected];
            }

            public function validateRequest(string $path, array $params): void
            {
                if (($params['s'] ?? null) !== $this->expected) {
                    throw new SignatureException('Signature is not valid.');
                }
            }
        };
    }
}
