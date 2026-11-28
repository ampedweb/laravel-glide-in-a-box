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
        Config::set('glideinabox.signature_key', false);

        self::assertSame('', GlideConfig::signatureKey());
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

    public function test_signature_key_returns_the_configured_string(): void
    {
        Config::set('glideinabox.signature_key', '12345');

        self::assertSame('12345', GlideConfig::signatureKey());
    }

    public function test_signature_key_defaults_to_null(): void
    {
        Config::set('glideinabox.signature_key', null);

        self::assertNull(GlideConfig::signatureKey());
    }

    public function test_source_path_returns_the_configured_string(): void
    {
        Config::set('glideinabox.source', '/srv/images');

        self::assertSame('/srv/images', GlideConfig::sourcePath());
    }

    public function test_source_path_defaults_to_public_storage_when_null(): void
    {
        Config::set('glideinabox.source', null);

        self::assertSame(public_path('storage'), GlideConfig::sourcePath());
    }

    public function test_watermarks_returns_a_filesystem_adapter_unchanged(): void
    {
        $adapter = $this->createStub(FilesystemAdapter::class);
        Config::set('glideinabox.watermarks', $adapter);

        self::assertSame($adapter, GlideConfig::watermarks());
    }

    public function test_watermarks_returns_a_configured_path(): void
    {
        Config::set('glideinabox.watermarks', 'watermarks');

        self::assertSame('watermarks', GlideConfig::watermarks());
    }

    public function test_watermarks_defaults_to_null(): void
    {
        Config::set('glideinabox.watermarks', null);

        self::assertNull(GlideConfig::watermarks());
    }
}
