<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Support\GlideConfig;
use AmpedWeb\GlideInABox\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use League\Flysystem\FilesystemAdapter;

class GlideConfigTest extends TestCase
{
    public function test_base_url_returns_the_configured_string(): void
    {
        Config::set('glideinabox.base_url', 'img');

        self::assertSame('img', GlideConfig::baseUrl());
    }

    public function test_base_url_defaults_to_an_empty_string_when_null(): void
    {
        Config::set('glideinabox.base_url', null);

        self::assertSame('', GlideConfig::baseUrl());
    }

    public function test_base_url_returns_an_integer_as_its_string_form(): void
    {
        Config::set('glideinabox.base_url', 5);

        self::assertSame('5', GlideConfig::baseUrl());
    }

    public function test_false_is_returned_as_an_empty_string(): void
    {
        // env('X') gives bool false for "false" in .env, and PHP used to coerce it to ''.
        self::assertSame('', GlideConfig::nullableString('glideinabox.signature_key', false));
    }

    public function test_true_is_returned_as_one(): void
    {
        Config::set('glideinabox.base_url', true);

        self::assertSame('1', GlideConfig::baseUrl());
    }

    public function test_a_value_of_the_wrong_type_throws_naming_the_key(): void
    {
        Config::set('glideinabox.base_url', ['img']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('glideinabox.base_url');

        GlideConfig::baseUrl();
    }

    public function test_a_string_is_returned_unchanged(): void
    {
        self::assertSame('12345', GlideConfig::nullableString('glideinabox.signature_key', '12345'));
    }

    public function test_null_is_returned_as_null(): void
    {
        self::assertNull(GlideConfig::nullableString('glideinabox.signature_key', null));
    }

    public function test_watermarks_returns_a_filesystem_adapter_unchanged(): void
    {
        $adapter = $this->createStub(FilesystemAdapter::class);

        self::assertSame($adapter, GlideConfig::watermarksValue('glideinabox.watermarks', $adapter));
    }

    public function test_watermarks_returns_a_configured_path(): void
    {
        self::assertSame('watermarks', GlideConfig::watermarksValue('glideinabox.watermarks', 'watermarks'));
    }

    public function test_watermarks_defaults_to_null(): void
    {
        self::assertNull(GlideConfig::watermarksValue('glideinabox.watermarks', null));
    }

    /**
     * Anyone can read this key in the package's history, so a URL signed with it proves nothing.
     */
    public function test_the_signing_key_this_package_published_is_refused_without_repeating_it(): void
    {
        $published = '9e83e05bbf9b5db17ac0deec3b7ce6cba983f6dc50531c7a919f28d5fb3696c3';

        try {
            GlideConfig::signatureKeyValue('glideinabox.servers.0.signature_key', $published);
            self::fail('The published key was accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('glideinabox.servers.0.signature_key', $e->getMessage());
            self::assertStringNotContainsString($published, $e->getMessage());
        }
    }
}
