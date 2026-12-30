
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
    //'controller' => \App\Http\Controllers\ImageController::class,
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
* A server other than the default caches under `<cache_path_prefix>/<server_key>`, so servers can share a
  `cache_path_prefix`. The default server uses its `cache_path_prefix` as it is.
* Two servers with the same cache folder would serve each other's images, so that throws `InvalidArgumentException` naming
  both. It happens when the default server's prefix is another server's folder, such as `.cache/avatars` beside a server
  `avatars` on `.cache`. It also happens when two servers share a prefix, neither is the default, and their keys differ only
  in case, such as `Avatars` and `avatars`, because disks on macOS and Windows ignore case by default.
* A request for an unknown `server` returns 404, or calls your file-not-found callback.
  `glide_url($path, 'unknown')` throws `AmpedWeb\GlideInABox\Exceptions\UnknownServerException`.
* `server` is the package's own parameter name. Do not add one of yours to a URL, for example with `custom()`: the request
  looks for an image server of that name, or fails the signature check.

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

Upgrading from 1.x
============

Do these steps, then those under "Upgrading from 2.x". The config and route caches are rebuilt once, at the very end. Read step 1
before you start, because getting it wrong gives no error.

1. **Keep signing on.** The 1.x config came with signing on, and the shipped config now has it off. Edit your published
   `config/glideinabox.php`. Do not replace it with the new file, for example with `vendor:publish --force`: your
   `signature_key` would go, and with it the check on every image request.
2. **Replace the key if it is the one that came with the package**, which starts with `9e83e05b`. It is public. The package
   now refuses it, so images stop until you do. If you read the new key with `env()`, set the variable on every machine
   before you deploy. Where it is missing, signing is off and nothing throws.
3. Your app needs PHP 8.4 or later.
4. In presets, `defaults` and calls to `custom()`, change the format `jpeg` to `jpg`. An unknown format is now a 404, where
   1.x gave a JPEG. Create stored URLs that hold `fm=jpeg` again with `glide_url()`. Editing one breaks its signature.
5. Rename the builder's constants. The classes in `AmpedWeb\GlideUrl\Interfaces` are now enums in `AmpedWeb\GlideUrl\Enums`,
   so `Interfaces\Fit::CROP` becomes `Enums\Fit::Crop`. The `$MARKPOS_*` and `$ORIENTATION_*` properties are now `Position`
   and `Rotate` cases.
6. `markPos()` with no argument now gives Glide's default, bottom right, where 1.x put the watermark in the centre. For the
   centre, use `markPos('center')`.
7. The callbacks for `setSignatureFailedCallback()` and `setFileNotFoundCallback()` must be a `Closure`. An array such as
   `[$this, 'method']` throws `TypeError`: use `$this->method(...)`. In 1.x the image was served whatever the
   signature-failed callback returned. Now only `true` serves it.
8. If you override `GlideSignatureValidationService::validate()`, its parameters are now
   `validate(string $path, array $params = [], ?Closure $callback = null)`.
9. If your app lists the package's four service providers by name, replace them with
   `AmpedWeb\GlideInABox\Providers\PackageServiceProvider`.
10. A `driver` that names a class written for Intervention Image 3 must name one written for Intervention Image 4. `gd` and
    `imagick` need no change.

The [URL builder's changelog](https://github.com/ampedweb/glide-url-helper/blob/v4.0.0/CHANGELOG.md) lists every other
change to its methods, under 3.0.0 and 4.0.0.

Upgrading from 2.x
============

1. Your app needs Laravel 12 or 13. Install the new version:
   `composer require ampedweb/laravel-glide-in-a-box:^3.0 --with-all-dependencies`.
2. Run `php artisan clear-compiled`. The package's service provider is no longer deferred, and a compiled
   `bootstrap/cache/services.php` keeps treating it as deferred until it is rebuilt.
3. Move your server settings into the `servers` list. In 2.x they sat at the top level of
   `config/glideinabox.php`. Add a `servers` list holding one entry with `'server_key' => 'default'` and
   `'is_default' => true`, and move every setting except `base_url` and `imageController` into that entry. Until you
   do, the first image request or `glide_url()` call throws `InvalidArgumentException` naming the setting to move. The
   URLs and cached images of that server do not change, unless your config has no `base_url`. Then add `'base_url' => ''`,
   or the images move to `/img` and nothing throws.
   * If you set `imageController`, rename it to `controller`. **Do not delete it.** Without it the package's own controller
     serves the images, so any access checks in yours are skipped and nothing throws.
   * Any other name the package does not know throws too, wherever it is: delete it.
4. Check each `signature_key`:
   * An empty string now throws. Use `null` to turn signing off, or set a real key.
   * The key that starts with `9e83e05b` now throws. The package's own config held it up to 1.0.0, and the 2.0.0 docs
     showed it as an example, so anyone can sign URLs with it. Create a new one, as Signing under Configuration shows.
     URLs signed with the old key stop working, including those stored in a database, an email or a cached page.
   * If you read the key with `env()`, a machine without that variable has signing off, and nothing throws. After you
     deploy, open an image URL with no `s` parameter: it must give a 403.
5. Search your app for `config('glideinabox.` followed by a server setting, such as
   `config('glideinabox.signature_key')`. **It now gives `null`, and nothing throws.** Read
   `app(\AmpedWeb\GlideInABox\Support\ServerDefinitions::class)->fromServerKey()->signatureKey` instead, or take the
   value from where your config gets it.
6. If you never published the config, you now get the shipped settings. Images are served under `/img`, not the
   site root. An image of more than 4,000,000 pixels (2000 by 2000) is scaled down to that size, where there was no
   limit. The presets `small` and `medium` exist. Publish the config to change any of these. To keep your old URLs, set
   `'base_url' => ''`, and read the warning about it under Configuration first.
7. If your app's default filesystem disk is a custom one, registered with `Storage::extend()`, it must return an
   `Illuminate\Filesystem\FilesystemAdapter`. Any other now throws `LogicException` when an image is requested.
8. If your controller extends `GlideImageController`, the `$server` and `$signatureValidation` properties are gone. If it
   has its own constructor, change it to take `ServerDefinitions`, `ServerFactoryInterface` and
   `SignatureFactoryInterface`, and pass them to the parent. Build what you need from those three.
9. If you call `setSignatureFailedCallback()`, check what your callback returns. Only `true` serves the image now.
   Before, `false` served it as well.
10. Search your app for code that takes `League\Glide\Server`, `League\Glide\Signatures\Signature`,
    `GlideSignatureValidationService`, `League\Glide\Urls\UrlBuilder` or `AmpedWeb\GlideUrl\FluentUrlBuilder` from
    the container. The package no longer binds them. The first three now throw `BindingResolutionException`. The
    last two do not throw: Laravel builds one with no base URL and no signature, so its URLs are wrong. Use
    `ServerFactoryInterface` for a `Server`, `glide_url()` or `FluentUrlBuilderFactory` for a URL builder, and
    `SignatureFactoryInterface` for a signature.
11. Search your app for code that replaces or changes any of those five classes in the container, with `bind()`,
    `singleton()`, `instance()`, `extend()`, `resolving()` or `afterResolving()`. **The package no longer uses it, and
    nothing throws.** If your code refused requests, they are now served until you replace it:
    * For `GlideSignatureValidationService` or `Signature`, bind a `SignatureFactoryInterface`. The signature it returns
      refuses a request by throwing `League\Glide\Signatures\SignatureException`.
    * For `Server`, bind or extend `ServerFactoryInterface`.
    * For `UrlBuilder` or `FluentUrlBuilder`, bind a `SignatureFactoryInterface` if you changed how URLs are signed, or
      your own `FluentUrlBuilderFactory` for anything else.
12. If a class of yours extends `GlideSignatureValidationService` or implements `SignatureValidationServiceInterface`,
    change the return type of `validate()` to `Symfony\Component\HttpFoundation\Response|true`. The old type is a fatal
    error.
13. If your app adds a parameter of its own called `server` to image URLs, for example with `custom()`, give it another name.
    2.x ignored it. Now it names an image server, so such a URL gives a 404, or a 403 if it is signed. Only an unsigned URL
    that happens to name one of your servers still gives an image. Create stored URLs again with the new name.
14. Last, if you cache config or routes, rebuild both: `php artisan config:cache`, then `php artisan route:cache`. A
    cache built before the steps above holds the old settings. If you cached routes on the new version before you renamed
    `imageController`, the package's own controller serves the images until you rebuild them, and nothing throws.

Running Tests:
--------  

```bash
php vendor/bin/phpunit
```

