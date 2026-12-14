<?php

namespace AmpedWeb\GlideInABox\Tests\Doubles;

use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Glide\Signatures\SignatureException;
use League\Glide\Signatures\SignatureInterface;

/**
 * An app's own signature that hashes the path exactly as it is given. Glide's signature trims the path first, which
 * hides a difference between the path that is signed and the path that is validated; this one does not.
 */
final class PathBoundSignatureFactory implements SignatureFactoryInterface
{
    public function forServer(ServerDefinition $definition): SignatureInterface
    {
        return new class implements SignatureInterface {
            public function addSignature(string $path, array $params): array
            {
                return $params + ['s' => $this->sign($path, $params)];
            }

            public function validateRequest(string $path, array $params): void
            {
                if (($params['s'] ?? null) !== $this->sign($path, $params)) {
                    throw new SignatureException('Signature is not valid.');
                }
            }

            /**
             * @param array<string, mixed> $params
             */
            private function sign(string $path, array $params): string
            {
                unset($params['s']);
                ksort($params);

                return hash('sha256', $path . '?' . http_build_query($params));
            }
        };
    }
}
