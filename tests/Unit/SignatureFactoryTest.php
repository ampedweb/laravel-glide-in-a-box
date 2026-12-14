<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Signatures\AlwaysValidSignature;
use AmpedWeb\GlideInABox\Signatures\SignatureFactory;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;
use AmpedWeb\GlideInABox\Tests\TestCase;
use League\Glide\Signatures\Signature;

class SignatureFactoryTest extends TestCase
{
    public function test_a_server_with_no_key_gets_a_signature_that_adds_and_checks_nothing(): void
    {
        $signature = (new SignatureFactory())->forServer(self::serverWithKey(null));

        self::assertInstanceOf(AlwaysValidSignature::class, $signature);
        self::assertSame(['w' => '10'], $signature->addSignature('cat.png', ['w' => '10']));
    }

    public function test_a_server_with_a_key_signs_as_glide_does_with_that_key(): void
    {
        $signature = (new SignatureFactory())->forServer(self::serverWithKey('secret'));

        self::assertSame(
            (new Signature('secret'))->addSignature('cat.png', ['w' => '10']),
            $signature->addSignature('cat.png', ['w' => '10'])
        );
    }

    public function test_a_key_of_zero_is_a_key(): void
    {
        self::assertInstanceOf(Signature::class, (new SignatureFactory())->forServer(self::serverWithKey('0')));
    }

    private static function serverWithKey(?string $key): ServerDefinition
    {
        return ServerDefinitions::fromConfig([
            'servers' => [['server_key' => 'main', 'is_default' => true, 'signature_key' => $key]],
        ])->default();
    }
}
