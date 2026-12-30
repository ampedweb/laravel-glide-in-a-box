<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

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
     * PHP reads only the first max_input_vars values, so the check saw the signed width and the image got the later one.
     */
    public function test_a_width_added_after_more_values_than_php_reads_is_refused_when_the_server_reads_them_all(): void
    {
        $url = glide_url('cat.png')->custom(['w' => 9]) . str_repeat('&0', 1000);

        $this->getReadInFull($url, ['w' => '30'])->assertForbidden();
    }

    public function test_a_signed_url_followed_by_more_unnamed_values_than_php_reads_is_served_as_signed(): void
    {
        $url = glide_url('cat.png')->custom(['w' => 9]) . str_repeat('&0', 1000);

        $size = getimagesizefromstring($this->getReadInFull($url)->assertOk()->streamedContent());

        self::assertSame(9, $size === false ? null : $size[0]);
    }

    /**
     * PHP warns about such a value only with display_errors off, as Laravel sets it outside tests, and Laravel turns the
     * warning into an exception. PHP drops the value, so the image is still the signed one.
     */
    public function test_a_value_nested_deeper_than_php_reads_is_not_an_error(): void
    {
        $displayErrors = (string) ini_set('display_errors', '0');

        try {
            self::assertSame(9, $this->widthOf(glide_url('cat.png')->custom(['w' => 9]) . '&x' . str_repeat('[a]', 70) . '=1'));
        } finally {
            ini_set('display_errors', $displayErrors);
        }
    }

    /**
     * A request as a server would give it that does not limit the query to max_input_vars. PHP itself always does.
     *
     * @param array<string, string> $added Values after those in the URL.
     *
     * @return TestResponse<Response>
     */
    private function getReadInFull(string $url, array $added = []): TestResponse
    {
        $queryString = (string) parse_url($url, PHP_URL_QUERY);
        parse_str(str_replace('&0', '', $queryString), $named);
        $request = Request::create((string) parse_url($url, PHP_URL_PATH));
        foreach ([...$named, ...$added] as $name => $value) {
            $request->query->set((string) $name, $value);
        }
        $request->server->set('QUERY_STRING', $added === [] ? $queryString : $queryString . '&' . http_build_query($added));

        return TestResponse::fromBaseResponse(app(Kernel::class)->handle($request));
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
