<?php

declare(strict_types=1);

namespace AmpedWeb\GlideInABox\Tests\Feature;

use AmpedWeb\GlideInABox\Tests\ImageTestCase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * With an empty base_url, which tests/TestCase.php sets, the image route sits at the site root and is registered before
 * the app's own routes. It must take only paths that can name an image.
 */
class EmptyBaseUrlTest extends ImageTestCase
{
    public function test_the_apps_own_home_page_is_served(): void
    {
        Route::get('/', static fn (): string => 'home');

        $this->get('/')->assertOk()->assertContent('home');
    }

    public function test_the_home_page_is_a_404_when_the_app_has_none(): void
    {
        $this->get('/')->assertNotFound();
    }

    public function test_an_image_in_a_folder_is_served(): void
    {
        Storage::disk('public')->copy('cat.png', 'pets/small/cat.png');

        $this->get('/pets/small/cat.png?w=10')->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
