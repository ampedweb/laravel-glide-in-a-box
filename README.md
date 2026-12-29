
Laravel Glide In a Box
============  

[![Latest Stable Version](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/v)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box) [![License](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/license)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box) 

<!-- ![Build](https://ci.gorle.co.uk/job/laravel-glide-in-a-box/job/master/badge/icon) -->

Out of the box solution for [Glide PHP](https://glide.thephpleague.com/) for Laravel providing a fluent interface for the Glide API.

Full Docs & Examples are here: [https://ampedweb.github.io/laravel-glide-in-a-box/](https://ampedweb.github.io/laravel-glide-in-a-box/)

If you would like to use JUST the Fluent URL Builder in your project you can find that here: [https://github.com/ampedweb/glide-url-helper](https://github.com/ampedweb/glide-url-helper). Docs are currently a work in progress there...!

Requirements
------------  

* Laravel 12 or 13
* PHP >= 8.4 with the following extensions:
  * Fileinfo
  * Mbstring
  * GD **or** Imagick. GD is the default: to use Imagick, set `'driver' => 'imagick'` on each server
  * Exif (optional), to rotate images by their Exif orientation
* [league/glide](https://packagist.org/packages/league/glide) ^4.2, which Composer installs for you

Features
--------  

* Signed URLs from the `glide_url()` helper function. Signing is off by default: set a `signature_key` to turn it on, as
  [Signing](#signing) describes.
* A fluent interface for the [Glide image API](https://glide.thephpleague.com/4.0/api/quick-reference/), with presets.
* Several image servers in one app, each with its own source folder, signing key and presets.
* Your own signature, controller, or answer to a missing image, where you need one.

Installation
============  

```
composer require ampedweb/laravel-glide-in-a-box
```

Publish the config file:

```bash
php artisan vendor:publish --tag=glideinabox  
```

Create the storage link, if your app does not have it yet:

```bash
php artisan storage:link
```

By default, images are read from `public/storage`, which this command links to `storage/app/public`. Without the link,
every image is a 404. You do not need it if you set `source` to another folder.

Basic Usage
============  

The base url "out of the box" for all glide image url requests is "/img/".  You can adjust this in the glideinabox.php config file once you have published it.


Using the `glide_url()` helper function should make building your image urls simple.

The path is relative to the server's `source`. A URL from `Storage::url()` or `Storage::disk('public')->url()` works too.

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

There are also enum cases if you prefer using those rather than strings, e.g:

```php
use AmpedWeb\GlideUrl\Enums\Filter;

glide_url($pathToYourImageFile)->preset('medium')->filter(Filter::Sepia)->url();
```

You can also build a completely custom image with no preset.
Below is a 200x100 px cropped webp image at 50% quality:

```php
use AmpedWeb\GlideUrl\Enums\Fit;

glide_url($pathToYourImageFile)->size(200,100)->fit(Fit::Crop)->webp(50)->url();
```
Call `->url()` where you need a real string, for example to store the URL. In Blade you can leave it out.

Configuration
============

`config/glideinabox.php` has two settings outside the server list, and a `servers` list that holds everything else:

```php
return [
    //'imageController' => \App\Http\Controllers\ImageController::class,
    'base_url' => 'img',

    'servers' => [
        [
            'server_key'        => 'default',
            'is_default'        => true,
            'signature_key'     => null,
            'cache_path_prefix' => '.cache',
            'source'            => public_path('storage'),
            'max_image_size'    => 2000 * 2000,
            'presets'           => [
                'small'  => ['w' => 200, 'h' => 200, 'fit' => 'crop'],
                'medium' => ['w' => 600, 'h' => 400, 'fit' => 'crop'],
            ],
        ],
    ],
];
```

The package merges its own copy of this file under yours, so an app that has not published the config gets the
server above, under `/img`.

* `base_url` is the route prefix, shared by every server because there is one route. Slashes around it are ignored. With
  `'base_url' => ''` the image route matches every GET path except `/` and is registered before your app's own routes, so it
  takes them over. Keep a prefix unless the app serves nothing else.
* Every other setting belongs to a server. Any other name outside the `servers` list throws `InvalidArgumentException`
  naming it, because it would otherwise reach no server.
* Your `servers` list replaces the shipped one whole. An entry that leaves out `max_image_size` has no size limit.

Every setting and its default is in the [configuration docs](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#server-settings).

Signing
-------

**Turn signing on in production.** Without it, anyone can request any size and effect of every image. Each one takes
processing time and is stored in the cache, so a script can keep the server busy and fill its disk.

Create a key for each server:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Put it in `.env`, as `GLIDE_KEY=` followed by the key, and read it in the config:

```php
'servers' => [
    [
        'server_key'    => 'default',
        'is_default'    => true,
        // GLIDE_KEY unset gives null, which is signing off. GLIDE_KEY= with no value gives '', which throws.
        'signature_key' => env('GLIDE_KEY'),
    ],
],
```

`glide_url()` then signs every URL, and a request with a missing or wrong signature gets a 403. Changing the key makes every
URL signed with the old one stop working, including stored ones.

Good to know
------------

* **The cache keeps old versions.** Finished images are stored in `.cache` on your app's default filesystem disk, and browsers
  keep them for a year. An image saved again under the same name keeps its old versions until you
  [clear them](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#the-image-cache).
* **Watermarks need a prefix.** Files are looked for in a `.watermarks` folder inside `watermarks`, unless you set
  `watermarks_path_prefix`. A missing watermark gives no error: see [Watermarks](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#watermarks).
* **Images are read from a local folder.** To use S3 or another disk, see
  [Changing how servers are built](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#changing-how-servers-are-built).
* **A 404 can mean more than a missing file.** An image that cannot be made is a 404 too, and
  [the reason is not logged](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#images-that-do-not-appear) by default.

Multiple image servers
============

You can define several image servers, for example one per storage folder, each with its own source, cache prefix,
signature key and presets. Add an entry to the `servers` list for each:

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
* A `server_key` can contain only letters, digits, `-` and `_`, and cannot be `0` alone.
* Each entry holds all of its own settings. A `base_url` inside an entry is ignored: Glide gets the shared one.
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

`glide_url()` adds `server=` in the builder's URL closure. If you replace that closure with `setUrlClosure()`, append
the `server` parameter yourself.

With `group_cache_in_folders` on, a folder in the default server's source named like another server's key shares
cache folders with that server. No wrong image is served, but Glide's `Server::deleteCache()` clears both. The package
itself never calls `deleteCache()`.

Extension
============

The docs have a complete example of each:

* [Build a server's Glide objects yourself](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#building-a-servers-objects-yourself)
* [Change how servers are built](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#changing-how-servers-are-built), for example to read images from S3
* [Sign URLs in your own way](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#your-own-signature), for example with an HMAC or an expiry time
* [Use your own image controller](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#your-own-controller)
* [Answer a refused or missing image yourself](https://ampedweb.github.io/laravel-glide-in-a-box/configuration#answering-a-refused-or-missing-image), for example with a redirect or a
  placeholder

Upgrading from 2.x
============

1. Run `php artisan clear-compiled`. The package's service provider is no longer deferred, and a compiled
   `bootstrap/cache/services.php` keeps treating it as deferred until it is rebuilt.
2. Move your server settings into the `servers` list. In 2.x they sat at the top level of
   `config/glideinabox.php`. Add a `servers` list holding one entry with `'server_key' => 'default'` and
   `'is_default' => true`, and move every setting except `base_url` and `imageController` into that entry. Until you
   do, the first image request or `glide_url()` call throws `InvalidArgumentException` naming the setting to move. A
   setting the package does not know, such as a misspelt one, throws too. The URLs and cached images of that server do
   not change.
3. Check each `signature_key`. An empty string now throws. Use `null` to turn signing off, or set a real key.
4. If you never published the config, you now get the shipped settings. Images are served under `/img`, not the
   site root. An image of more than 4,000,000 pixels (2000 by 2000) is scaled down to that size, where there was no
   limit. The presets `small` and `medium` exist. Publish the config to change any of these. To keep your old URLs, set
   `'base_url' => ''`, and read the warning about it under Configuration first.
5. If your controller extends `GlideImageController` and has its own constructor, change it to take
   `ServerDefinitions`, `ServerFactoryInterface` and `SignatureFactoryInterface`, and pass them to the parent. The
   `$server` and `$signatureValidation` properties are gone: build what you need from those three.
6. If you call `setSignatureFailedCallback()`, check what your callback returns. Only `true` serves the image now.
   Before, `false` served it as well.
7. Search your app for code that takes `League\Glide\Server`, `League\Glide\Signatures\Signature`,
   `GlideSignatureValidationService`, `League\Glide\Urls\UrlBuilder` or `AmpedWeb\GlideUrl\FluentUrlBuilder` from
   the container. The package no longer binds them. The first three now throw `BindingResolutionException`. The
   last two do not throw: Laravel builds one with no base URL and no signature, so its URLs are wrong. Use
   `ServerFactoryInterface` for a `Server`, `glide_url()` or `FluentUrlBuilderFactory` for a URL builder, and
   `SignatureFactoryInterface` for a signature.
8. Search your app for code that binds its own version of any of those five classes. **The package no longer uses it, and
   nothing throws.** If your version refused requests, they are now served until you replace it:
   * For `GlideSignatureValidationService` or `Signature`, bind a `SignatureFactoryInterface`. The signature it returns
     refuses a request by throwing `League\Glide\Signatures\SignatureException`.
   * For `Server`, bind a `ServerFactoryInterface`.
   * For `UrlBuilder` or `FluentUrlBuilder`, bind a `SignatureFactoryInterface` if you changed how URLs are signed, or
     your own `FluentUrlBuilderFactory` for anything else.
9. If a class of yours extends `GlideSignatureValidationService` or implements `SignatureValidationServiceInterface`,
   change the return type of `validate()` to `Symfony\Component\HttpFoundation\Response|true`. The old type is a fatal
   error.
10. Last, if you cache config or routes, rebuild both: `php artisan config:cache`, then `php artisan route:cache`. A
    cache built before the steps above holds the old settings.

Running Tests:
--------  

```bash
php vendor/bin/phpunit
```

