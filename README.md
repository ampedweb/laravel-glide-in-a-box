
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
Always remember to call the `->url()` method when you are done configuring your image.

Configuration
============

`config/glideinabox.php` has two settings outside the server list, and a `servers` list that holds everything else:

```php
return [
    //'imageController' => YourImageController::class,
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

* `base_url` is the route prefix, shared by every server because there is one route. Slashes around it are ignored. With `'base_url' => ''` the
  image route matches every GET path and is registered before your app's own routes, so it takes them over. Keep a
  prefix unless the app serves nothing else.
* Every other setting belongs to a server. A server setting placed outside the `servers` list throws
  `InvalidArgumentException` naming it, because it would otherwise reach no server.
* An entry can hold only `server_key`, `is_default`, `signature_key`, `source`, `watermarks`, `watermarks_path_prefix`,
  `cache_path_prefix`, `defaults`, `presets`, `driver`, `group_cache_in_folders` and `max_image_size`. Any other name
  throws, so that a misspelt `signature_key` cannot leave signing off. The one exception is `base_url`, which is
  ignored there. To set another Glide option, bind your own `ServerFactoryInterface`.

Signing
-------

A server signs its URLs, and checks the signature on requests, when its `signature_key` is a string. `null` turns
signing off for that server, and is the shipped value. An empty string throws `InvalidArgumentException`, so a
blank value in `.env` cannot leave a server unsigned by accident:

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

Building a server's objects yourself
--------

The package binds no Glide class of its own. Build what you need for one server from its factories:

```php
// No argument, or null, gives the default server.
$definition = app(ServerDefinitions::class)->fromServerKey('avatars');

app(ServerFactoryInterface::class)->fromServerDefinition($definition);  // League\Glide\Server
app(FluentUrlBuilderFactory::class)->fromServerKey('avatars');          // what glide_url() returns
app(SignatureFactoryInterface::class)->forServer($definition);          // signs URLs and checks requests
```

To change how Glide servers are built, bind your own `AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface` in a
service provider.

Your own signature
--------

Glide signs with `md5`. To sign another way, for example with an HMAC or with an expiry time, bind your own
`AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface` in a service provider. It returns the one
`League\Glide\Signatures\SignatureInterface` a server uses both to sign URLs and to check requests, and it applies to
every server:

```php
$this->app->bind(SignatureFactoryInterface::class, MySignatureFactory::class);
```

Both calls get the same path, with `base_url` and a leading slash, such as `/img/cat.png`. The parameters differ in
type: `addSignature()` gets them as your code wrote them (`['w' => 200]`), and `validateRequest()` gets them as
strings from the query, as they were sent (`['w' => '200']`). Compare them as strings, as `http_build_query()` does.

```php
final class MySignatureFactory implements SignatureFactoryInterface
{
    public function forServer(ServerDefinition $definition): SignatureInterface
    {
        // Keep null meaning "signing off", as the package's own factory does.
        return $definition->signatureKey === null
            ? new AlwaysValidSignature()
            : new MyHmacSignature($definition->signatureKey);
    }
}
```

Your own controller
--------

If you would like to use your own image controller but still use the base functionality from the package then you will need to extend:

```php
AmpedWeb\GlideInABox\Controller\GlideImageController;
```

and name it in the config: `'imageController' => YourImageController::class`.

* The controller's constructor takes `ServerDefinitions`, `ServerFactoryInterface` and `SignatureFactoryInterface`.
  If your controller has its own constructor, pass all three to `parent::__construct()`.
* If your controller overrides `image()`, call `parent::image()` to keep multiple-server selection.

Answering a refused or missing image
--------

By default a request with a bad signature gets a 403, and one for a missing image or an unknown server gets a 404. To
answer in another way, give the controller a callback, for example in the `register()` method of a service provider:

```php
$this->app->afterResolving(GlideImageController::class, function (GlideImageController $controller) {
    $controller->setSignatureFailedCallback(fn (SignatureException $e) => redirect('/sign-in'));
    $controller->setFileNotFoundCallback(fn (Exception $e) => response()->file(public_path('missing.png')));
});
```

* What the signature-failed callback returns decides what happens. A response is sent in place of the image. `true`
  serves the image although the signature is wrong. Anything else, including `false` or nothing, gives a 403.
* What the file-not-found callback returns is the response.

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

