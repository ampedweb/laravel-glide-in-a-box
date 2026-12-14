
Laravel Glide In a Box
============  

[![Latest Stable Version](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/v)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box) [![License](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/license)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box) 

<!-- ![Build](https://ci.gorle.co.uk/job/laravel-glide-in-a-box/job/master/badge/icon) -->

Out of the box solution for [Glide PHP](https://glide.thephpleague.com/) for Laravel providing a fluent interface for the Glide API.

Full Docs & Examples are here: [https://ampedweb.github.io/laravel-glide-in-a-box/](https://ampedweb.github.io/laravel-glide-in-a-box/)

If you would like to use JUST the Fluent URL Builder in your project you can find that here: [https://github.com/ampedweb/glide-url-helper](https://github.com/ampedweb/glide-url-helper). Docs are currently a work in progress there...!

Requirements
------------  

* PHP >= 7.3 with the following extensions:
  * Exif
  * GD  **or** ImageMagick
* league/glide-laravel": "^1.6",

Features
--------  

* Automatically signed urls when using the `glide_url()` helper  function.
* A fluent interface for all glide image api see here: [https://glide.thephpleague.com](https://glide.thephpleague.com/1.0/api/quick-reference/)



Installation
============  

```
composer require ampedweb/laravel-glide-in-a-box
```

Publish the config file:

```bash
php artisan vendor:publish --tag=glideinabox  
```

Basic Usage
============  

The base url "out of the box" for all glide image url requests is "/img/".  You can adjust this in the glideinabox.php config file once you have published it.


Using the `glide_url()` helper function should make building your image urls simple.

An example using a preset as a base and then making a few alterations using the fluent methods:

```php
glide_url($pathToYourImageFile)->preset('medium')->filter('sepia')->url();

// You can also cast the FluentUrlBuilder to a string:

$url = (string)glide_url($pathToYourImageFile)->preset('medium')->filter('sepia'); 

// Or print it:

print glide_url($pathToYourImageFile)->preset('medium')->filter('sepia');

// Or use it directly in your blade templates:

{{ glide_url($pathToYourImageFile)->preset('medium')->filter('sepia') }}
```

There are also predefined constants if you prefer using those rather than strings, e.g:

```php
use AmpedWeb\GlideUrl\Interfaces\Filter;

glide_url($pathToYourImageFile)->preset('medium')->filter(Filter::SEPIA)->url();
```

You can also build a completely custom image with no preset.
Below is a 200x100 px cropped webp image at 50% quality:

```php
use AmpedWeb\GlideUrl\Interfaces\Fit;

glide_url($pathToYourImageFile)->size(200,100)->fit(Fit::CROP)->webp(50)->url();
```
Always remember to call the `->url()` method when you are done configuring your image.

Multiple image servers
============

You can define several image servers, for example one per storage folder, each with its own source, cache prefix,
signature key and presets. Add a `servers` list to `config/glideinabox.php`:

```php
'servers' => [
    [
        'server_key'    => 'default',
        'is_default'    => true,
        'signature_key' => env('GLIDE_KEY'),
        'source'        => public_path('storage'),
        'presets'       => ['small' => ['w' => 200, 'h' => 200, 'fit' => 'crop']],
    ],
    [
        'server_key'    => 'avatars',
        'signature_key' => env('GLIDE_AVATARS_KEY'),
        'source'        => storage_path('app/avatars'),
        'presets'       => ['small' => ['w' => 64, 'h' => 64, 'fit' => 'crop']],
    ],
],
```

Pass the server's key as the second argument to `glide_url()`:

```php
glide_url('jane.png', 'avatars')->preset('small')->url();
// https://example.com/img/jane.png?p=small&s=...&server=avatars
```

The rules:

* Exactly one server has `'is_default' => true`. `glide_url()` without a second argument, and any request without a
  `server` parameter, use it.
* A `server_key` can contain only letters, digits, `-` and `_`.
* Each entry holds all of its own settings. When `servers` is present, the server settings at the top level of the
  file are ignored. `base_url` and `imageController` stay at the top level, because every server shares one route,
  and a `base_url` inside an entry has no effect.
* Without a `servers` list, the top-level settings form one server keyed `default`, so existing config files keep
  working.
* A server other than the default caches under `<cache_path_prefix>/<server_key>`, so servers that share a
  `cache_path_prefix` never serve each other's cached images. The default server uses its `cache_path_prefix` as it
  is, so do not give the default server a prefix of the form `<another server's prefix>/<that server's key>`, such as
  `.cache/avatars` beside a server `avatars` on `.cache`, because the two then share cached images.
* A request for an unknown `server` returns 404, or calls your file-not-found callback.
  `glide_url($path, 'unknown')` throws `AmpedWeb\GlideInABox\Exceptions\UnknownServerException`.

The `server` parameter is added after the URL is signed, so it is not part of the signature. Give each server its own
`signature_key`: if two servers share a key, a signed URL for one also works for the other by changing `server=`. An
unsigned server whose `source` overlaps a signed server's source lets anyone request any manipulation of the shared
files, so keep an unsigned server's source apart from signed ones.

A server other than the default validates signatures with a plain `GlideSignatureValidationService` built from its
own `signature_key`. If you rebind `GlideSignatureValidationService` or `Signature`, or pass your own validation
service to a controller subclass, for example to add expiry checks, those checks apply to the default server only.

For a server other than the default, `glide_url()` builds its own `FluentUrlBuilder` rather than resolving one from
the container, and it adds `server=` in the URL closure. If you replace that closure with `setUrlClosure()`, append
the `server` parameter yourself.

With `group_cache_in_folders` on, a folder in the default server's source named like another server's key shares
cache folders with that server. No wrong image is served, but Glide's `Server::deleteCache()` clears both. The package
itself never calls `deleteCache()`.

Extension
============  
If you would like to use your own image controller but still use the base functionality from the package then you will need to extend:

```php
AmpedWeb\GlideInABox\Controller\GlideImageController;
```

If your controller overrides `image()`, call `parent::image()` to keep multiple-server selection.

Running Tests:
--------  

```bash
php vendor/bin/phpunit
```

