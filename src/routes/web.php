<?php

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use Illuminate\Support\Facades\Route;

Route::prefix(GlideConfig::baseUrl())->group(function () {
    Route::get('{path}', [config('glideinabox.imageController', GlideImageController::class), 'image'])
         // Not .*: with an empty base_url that also matches /, which is the app's home page and names no image.
         ->where('path', '.+')->name('glideinabox.image');
});