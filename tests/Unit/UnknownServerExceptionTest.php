<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Unit;

use AmpedWeb\GlideInABox\Exceptions\UnknownServerException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The key can come from the URL of a request, and an app can log the message.
 */
class UnknownServerExceptionTest extends TestCase
{
    public function test_an_ordinary_key_is_named_as_it_is(): void
    {
        self::assertSame(
            "No image server is configured with the server_key 'avatars_2-old'.",
            UnknownServerException::forKey('avatars_2-old')->getMessage()
        );
    }

    #[DataProvider('unsafeKeys')]
    public function test_the_message_for_an_unsafe_key_is_one_short_line_of_plain_text(string $key): void
    {
        $message = UnknownServerException::forKey($key)->getMessage();

        self::assertMatchesRegularExpression('/^[\x20-\x7E]+$/D', $message);
        self::assertLessThan(400, strlen($message));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeKeys(): array
    {
        return [
            'a line break' => ["x\n[2026-12-30 00:00:00] production.ERROR: forged"],
            'a carriage return' => ["x\rforged"],
            'a terminal escape' => ["x\e[2Jforged"],
            'a unicode line separator' => ["x\u{2028}forged"],
            'bytes that are not UTF-8' => ["x\xFF\x85forged"],
            'a long key' => [str_repeat('a', 5000)],
            // Their display width is none, so a limit on width lets them all through.
            'many line breaks' => [str_repeat("\n", 5000)],
        ];
    }
}
