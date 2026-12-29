<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Middleware changes the query before the controller reads it: Laravel's own trims values and turns empty ones into
 * null. The signature was made from the values as they were sent, and the image must be made from the changed ones.
 */
class SignedQueryTest extends ImageTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Config::set('glideinabox.servers.0.signature_key', 'secret');
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('valuesLaravelChanges')]
    public function test_a_signed_url_is_served_when_laravel_changes_its_values(array $params): void
    {
        $this->get(glide_url('cat.png')->custom($params))->assertOk();
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('valuesLaravelChanges')]
    public function test_those_urls_are_refused_with_another_signature(array $params): void
    {
        $url = glide_url('cat.png')->custom($params);

        $this->get(str_replace('&s=', '&s=0', $url))->assertForbidden();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function valuesLaravelChanges(): array
    {
        return [
            'an empty value' => [['w' => '']],
            'a padded value' => [['w' => 10, 'markpad' => ' 5 ']],
        ];
    }

    public function test_a_parameter_added_to_a_signed_url_is_refused_even_when_laravel_empties_it(): void
    {
        $this->get(glide_url('cat.png')->custom(['w' => 10]) . '&h=%20')->assertForbidden();
    }

    public function test_a_limit_the_apps_middleware_puts_on_a_signed_url_is_kept(): void
    {
        $this->useImageMiddleware(static fn (Request $request) => $request->query->set('w', '3'));

        self::assertSame(3, $this->widthOf(glide_url('cat.png')->custom(['w' => 9])));
    }

    public function test_a_parameter_the_apps_middleware_removes_is_not_part_of_the_check(): void
    {
        $this->useImageMiddleware(static fn (Request $request) => $request->query->remove('utm_source'));

        $this->get(glide_url('cat.png')->custom(['w' => 9]) . '&utm_source=mail')->assertOk();
    }

    public function test_an_unsigned_padded_value_still_makes_the_image_it_did(): void
    {
        Config::set('glideinabox.servers.0.signature_key', null);

        self::assertSame(5, $this->widthOf('/cat.png?w=%205%20'));
    }

    public function test_a_signed_url_with_more_parameters_than_php_reads_is_refused_without_an_error(): void
    {
        $extra = http_build_query(array_fill_keys(array_map(static fn (int $n): string => "x$n", range(1, 1100)), '1'));

        $this->get(glide_url('cat.png')->custom(['w' => 9]) . '&' . $extra)->assertForbidden();
    }

    /**
     * @param Closure(Request): void $change
     */
    private function useImageMiddleware(Closure $change): void
    {
        app()->instance('changes-the-query', new readonly class ($change) {
            /**
             * @param Closure(Request): void $change
             */
            public function __construct(private Closure $change)
            {
            }

            public function handle(Request $request, Closure $next): mixed
            {
                ($this->change)($request);

                return $next($request);
            }
        });
        Route::getRoutes()->getByName('glideinabox.image')?->middleware('changes-the-query');
    }

    private function widthOf(string $url): int
    {
        $size = getimagesizefromstring($this->get($url)->assertOk()->streamedContent());
        self::assertNotFalse($size);

        return $size[0];
    }
}
