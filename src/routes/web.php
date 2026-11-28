<?php

use AmpedWeb\GlideInABox\Controller\GlideImageController;
use AmpedWeb\GlideInABox\Support\GlideConfig;
use Illuminate\Support\Facades\Route;

/**
 * @todo Add tests fot imageController override
 */
Route::prefix(GlideConfig::baseUrl())->group(function () {
    Route::get('{path}', [config('glideinabox.imageController', GlideImageController::class), 'image'])
         ->where('path', '.*')->name('glideinabox.image');
});