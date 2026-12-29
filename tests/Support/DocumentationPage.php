<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Support;

use Closure;
use PhpToken;

/**
 * The PHP examples on one Markdown page of the README and docs site, as code eval() can run.
 *
 * The examples are fragments, often without a semicolon, so they are found by token and not by statement.
 */
final readonly class DocumentationPage
{
    private const string ROOT = __DIR__ . '/../../';

    /**
     * @param list<PhpToken> $tokens The page's PHP, without whitespace. Each token's line is its line on the page.
     */
    private function __construct(private string $name, private array $tokens)
    {
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        $names = ['README.md'];
        foreach (['docs/static-site/*.md', 'docs/static-site/*/*.md'] as $pattern) {
            foreach (glob(self::ROOT . $pattern) ?: [] as $path) {
                $names[] = substr($path, strlen(self::ROOT));
            }
        }

        return array_map(self::fromFile(...), $names);
    }

    private static function fromFile(string $name): self
    {
        $tokens = PhpToken::tokenize('<?php ' . self::phpOf((string) file_get_contents(self::ROOT . $name)));

        return new self($name, array_values(array_filter($tokens, static fn (PhpToken $token) => !$token->is(T_WHITESPACE))));
    }

    /**
     * Lines outside a php fence are left empty, not removed, so that line numbers still match the page. Blade comments
     * become PHP ones, because an apostrophe in one would otherwise open a string.
     */
    private static function phpOf(string $markdown): string
    {
        $inPhp = false;
        $lines = [];
        foreach (explode("\n", $markdown) as $line) {
            $isFence = str_starts_with(trim($line), '```');
            $lines[] = $inPhp && !$isFence ? $line : '';
            $inPhp = $isFence ? trim($line) === '```php' : $inPhp;
        }

        return str_replace(['{{--', '--}}'], ['/*', '*/'], implode("\n", $lines));
    }

    /**
     * @return iterable<string, array{string}> Code that returns the URL of each glide_url() example, by page and line.
     */
    public function urlExamples(): iterable
    {
        foreach ($this->examples($this->urlCallAt(...)) as $index => $code) {
            yield $this->locationOf($index) => [$code];
        }
    }

    /**
     * @return iterable<string, array{string, ?string}> Code that returns each enum case the page names, with the value
     *                                                  its "same as" comment gives, by page, line and case.
     */
    public function enumCases(): iterable
    {
        foreach ($this->examples($this->enumCaseAt(...)) as $index => $code) {
            yield $this->locationOf($index) . ' ' . $this->enumCaseAt($index) => [$code, $this->commentedValueAt($index + 3)];
        }
    }

    /**
     * Each example gets only the imports shown on the page before it, as a reader who copies it does.
     *
     * @param Closure(int): ?string $expressionAt
     *
     * @return iterable<int, string>
     */
    private function examples(Closure $expressionAt): iterable
    {
        $imports = [];
        foreach (array_keys($this->tokens) as $index) {
            $import = $this->importAt($index);
            if ($import !== null) {
                $imports[$import] = "use $import; ";
            }

            $expression = $expressionAt($index);
            if ($expression !== null) {
                yield $index => implode('', $imports) . "return $expression;";
            }
        }
    }

    private function importAt(int $index): ?string
    {
        return $this->matches($index, [T_USE, T_NAME_QUALIFIED]) ? $this->tokens[$index + 1]->text : null;
    }

    private function enumCaseAt(int $index): ?string
    {
        return $this->matches($index, [T_STRING, T_DOUBLE_COLON, T_STRING]) && !$this->matches($index + 3, ['('])
            ? $this->textBetween($index, $index + 3)
            : null;
    }

    private function urlCallAt(int $index): ?string
    {
        if (!$this->matches($index, ['glide_url', '('])) {
            return null;
        }

        $end = $this->afterArguments($index + 1);
        while ($this->matches($end, [T_OBJECT_OPERATOR, T_STRING, '('])) {
            $end = $this->afterArguments($end + 2);
        }

        return '(string) ' . $this->textBetween($index, $end);
    }

    /**
     * @param int $index The index of an opening bracket.
     */
    private function afterArguments(int $index): int
    {
        $depth = 0;
        do {
            $depth += match ($this->tokens[$index]->text) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $index++;
        } while ($depth > 0 && isset($this->tokens[$index]));

        return $index;
    }

    private function commentedValueAt(int $index): ?string
    {
        $isComment = $this->matches($index, [T_COMMENT]);

        return $isComment && preg_match('/same as (["\'])(.+?)\1/', $this->tokens[$index]->text, $match) === 1
            ? $match[2]
            : null;
    }

    /**
     * @param list<int|string> $kinds
     */
    private function matches(int $index, array $kinds): bool
    {
        foreach ($kinds as $offset => $kind) {
            if (!isset($this->tokens[$index + $offset]) || !$this->tokens[$index + $offset]->is($kind)) {
                return false;
            }
        }

        return true;
    }

    private function textBetween(int $start, int $end): string
    {
        return implode('', array_column(array_slice($this->tokens, $start, $end - $start), 'text'));
    }

    private function locationOf(int $index): string
    {
        return $this->name . ':' . $this->tokens[$index]->line;
    }
}
