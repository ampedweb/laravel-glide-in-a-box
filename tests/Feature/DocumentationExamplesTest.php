<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\Support\DocumentationPage;
use AmpedWeb\GlideInABox\Tests\TestCase;
use BackedEnum;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The builder lives in another package, so an upgrade of it can break the README and docs site with nothing in src
 * changing. Version 4 did.
 */
class DocumentationExamplesTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // The servers the multiple image servers example defines.
        Config::set('glideinabox.servers', [
            ['server_key' => 'default', 'is_default' => true],
            ['server_key' => 'avatars'],
        ]);
    }

    #[DataProvider('urlExamples')]
    public function test_a_documented_glide_url_example_builds_a_url(string $code): void
    {
        // The one variable the examples leave for the reader to supply.
        $pathToYourImageFile = 'photo.png';

        $url = eval($code);

        self::assertIsString($url);
        self::assertStringStartsWith('http://localhost/', $url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlExamples(): iterable
    {
        foreach (DocumentationPage::all() as $page) {
            yield from $page->urlExamples();
        }
    }

    #[DataProvider('enumCases')]
    public function test_a_documented_enum_case_exists_with_the_value_given_beside_it(string $code, ?string $value): void
    {
        $case = eval($code);

        self::assertInstanceOf(BackedEnum::class, $case);
        self::assertSame($value ?? $case->value, $case->value);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function enumCases(): iterable
    {
        foreach (DocumentationPage::all() as $page) {
            yield from $page->enumCases();
        }
    }
}
