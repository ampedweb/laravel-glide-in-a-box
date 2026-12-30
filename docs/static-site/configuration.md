---
layout: page 
title: Configuration 
permalink: /configuration 
nav_order: 2
---

# Configuration
{: .no_toc }

An image server's settings are a selection of the server factory settings in the [Glide PHP docs](https://glide.thephpleague.com/), plus the package's own.
{: .fs-6 .fw-300 }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

-------------------------

## The config file

To change the settings, publish the config file:

```bash
php artisan vendor:publish --tag=glideinabox  
```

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

### Server settings

Your `servers` list replaces the shipped one whole, so a setting you leave out gets the default below, not the value in the
shipped file:

| Setting | Default | What it does |
|---|---|---|
| `server_key` | none, you must set it | The server's name, for `glide_url($path, $serverKey)`. |
| `is_default` | `false` | Exactly one server has `true`. |
| `signature_key` | `null` | The key that signs URLs. `null` turns signing off: see [Signing](#signing). |
| `source` | `public_path('storage')` | The folder images are read from: see [Source images](#source-images). |
| `watermarks` | `null` | The folder watermarks are read from. `null` means no watermarks: see [Watermarks](#watermarks). |
| `watermarks_path_prefix` | `'.watermarks'` | A folder inside `watermarks`. |
| `cache_path_prefix` | `'.cache'` | The folder for finished images on the default disk: see [The image cache](#the-image-cache). |
| `group_cache_in_folders` | `true` | Keeps the cached versions of one image in a folder of their own. |
| `presets` | `[]` | Named sets of parameters: see [Presets]({{ '/glide-url-helper' | relative_url }}#presets). |
| `defaults` | `[]` | Parameters every image on the server gets, such as `['fm' => 'webp']`. A preset or a URL can replace them. |
| `driver` | `'gd'` | The image library. Set `'imagick'` to use Imagick. |
| `max_image_size` | `null` | The most pixels an image can have, as width times height. A larger one is scaled down. `null` means no limit. |

Any other name in an entry throws, so that a misspelt `signature_key` cannot leave signing off. The one exception is
`base_url`, which is ignored there. To set another Glide option, bind your own `ServerFactoryInterface`, as
[Changing how servers are built](#changing-how-servers-are-built) shows.

The settings are read once, when the first URL is built or the first image is requested. Changing them later with `config()`
has no effect.

### Signing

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

### Source images

`source` is a folder on the server's own disk. The default, `public/storage`, is the link `php artisan storage:link` makes to
`storage/app/public`. Images do not have to be public: a folder such as `storage_path('app/photos')` works too, and people
can then reach its images only through the image route.

To read images from another disk, such as S3, change the source on the server Glide gets, as
[Changing how servers are built](#changing-how-servers-are-built) shows.

### Watermarks

Set the folder that holds your watermarks. Set `watermarks_path_prefix` to `''` as well, or put the files in a folder called
`.watermarks` inside it, because that is where they are looked for by default:

```php
'watermarks'             => storage_path('app/watermarks'),
'watermarks_path_prefix' => '',
```

`logo.png` in that folder is then drawn with `mark('logo.png')`. A watermark that is not found is left out, with no error, and
the image without it is cached. If you add the file later, [clear the cache](#the-image-cache).

### The image cache

Each finished image is stored on your app's default filesystem disk (`FILESYSTEM_DISK`), in the `cache_path_prefix` folder. On
a new Laravel app that is `storage/app/private/.cache`. The default disk must be an `Illuminate\Filesystem\FilesystemAdapter`,
which every disk Laravel provides is.

Nothing is ever removed from it, and a source image saved again **under the same name keeps its old cached versions**. Saving a
changed image under a new name avoids this. Otherwise, clear the old versions of one image:

```php
use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;

$definition = app(ServerDefinitions::class)->fromServerKey();

app(ServerFactoryInterface::class)->fromServerDefinition($definition)->deleteCache('cat.png');
```

or every image that has this prefix:

```php
use Illuminate\Support\Facades\Storage;

Storage::deleteDirectory('.cache');
```

`deleteCache()` needs `group_cache_in_folders` to be on, which is the default.

Browsers and proxies keep an image for a year, and do not ask again for a URL they have. To make them fetch a changed image,
clear the server's copy and change the URL. A parameter Glide does not know does that and leaves the image as it is.
Use any name except `server`, which is the package's own:

```php
glide_url('cat.png')->preset('small', ['v' => 2])->url();
```

### Images that do not appear

An image that cannot be made is a 404, for example when the source is missing, is not an image, or is in a format the driver
cannot read or write. The reason is not logged. To log it, use the
[file-not-found callback](#answering-a-refused-or-missing-image).

A server that cannot be built is a 500 instead, and Laravel logs it. An example is `'driver' => 'imagick'` without the Imagick
extension.

## Multiple image servers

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

## Extension

Put the bindings below in the `register()` method of a service provider, such as `App\Providers\AppServiceProvider`. Copy the
`use` lines too. Without them PHP looks for the names in your provider's own namespace, and the binding does nothing, with
no error.

### Building a server's objects yourself

The package binds no Glide class of its own. Build what you need for one server from its factories:

```php
use AmpedWeb\GlideInABox\Factories\FluentUrlBuilderFactory;
use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinitions;

// No argument, or null, gives the default server.
$definition = app(ServerDefinitions::class)->fromServerKey('avatars');

app(ServerFactoryInterface::class)->fromServerDefinition($definition);  // League\Glide\Server
app(FluentUrlBuilderFactory::class)->fromServerKey('avatars');          // what glide_url() returns
app(SignatureFactoryInterface::class)->forServer($definition);          // signs URLs and checks requests
```

### Changing how servers are built

Wrap the package's `ServerFactoryInterface` to change each Glide server after it is built. This one reads images from the `s3`
disk:

```php
namespace App\Glide;

use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use Illuminate\Support\Facades\Storage;
use League\Glide\Server;

final class S3ServerFactory implements ServerFactoryInterface
{
    public function __construct(private readonly ServerFactoryInterface $servers)
    {
    }

    public function fromServerDefinition(ServerDefinition $definition): Server
    {
        $server = $this->servers->fromServerDefinition($definition);
        $server->setSource(Storage::disk('s3')->getDriver());

        return $server;
    }
}
```

```php
use AmpedWeb\GlideInABox\Interfaces\ServerFactoryInterface;
use App\Glide\S3ServerFactory;

$this->app->extend(ServerFactoryInterface::class, fn (ServerFactoryInterface $servers) => new S3ServerFactory($servers));
```

### Your own signature

Glide signs with `md5`. To sign another way, for example with an HMAC (a hash made with a secret key) or with an expiry time,
bind your own `SignatureFactoryInterface`. It returns the one signature a server uses both to sign URLs and to check requests,
and it applies to every server.

The signature itself adds an `s` parameter to the URL, and throws `SignatureException` for a request it refuses:

```php
namespace App\Glide;

use League\Glide\Signatures\SignatureException;
use League\Glide\Signatures\SignatureInterface;

final class HmacSignature implements SignatureInterface
{
    public function __construct(private readonly string $key)
    {
    }

    public function addSignature(string $path, array $params): array
    {
        return [...$params, 's' => $this->sign($path, $params)];
    }

    public function validateRequest(string $path, array $params): void
    {
        $signature = $params['s'] ?? null;

        if (!is_string($signature) || !hash_equals($this->sign($path, $params), $signature)) {
            throw new SignatureException('Signature is not valid.');
        }
    }

    private function sign(string $path, array $params): string
    {
        // A request brings its own signature along, which is not part of what was signed.
        unset($params['s']);
        ksort($params);

        return hash_hmac('sha256', $path . '?' . http_build_query($params), $this->key);
    }
}
```

The factory gives each server its signature:

```php
namespace App\Glide;

use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use AmpedWeb\GlideInABox\Signatures\AlwaysValidSignature;
use AmpedWeb\GlideInABox\Support\ServerDefinition;
use League\Glide\Signatures\SignatureInterface;

final class HmacSignatureFactory implements SignatureFactoryInterface
{
    public function forServer(ServerDefinition $definition): SignatureInterface
    {
        // Keep null meaning "signing off", as the package's own factory does.
        return $definition->signatureKey === null
            ? new AlwaysValidSignature()
            : new HmacSignature($definition->signatureKey);
    }
}
```

```php
use AmpedWeb\GlideInABox\Interfaces\SignatureFactoryInterface;
use App\Glide\HmacSignatureFactory;

$this->app->bind(SignatureFactoryInterface::class, HmacSignatureFactory::class);
```

Both methods get the same path, with `base_url` and a leading slash, such as `/img/cat.png`. The parameters differ in type:
`addSignature()` gets them as your code wrote them (`['w' => 200]`), and `validateRequest()` gets them as strings from the
query, as they were sent (`['w' => '200']`). Compare them as strings, as `http_build_query()` does.

### Your own controller

Extend the package's controller, and name yours in the config with its full class name:

```php
namespace App\Http\Controllers;

use AmpedWeb\GlideInABox\Controller\GlideImageController;

class ImageController extends GlideImageController
{
    public function image(string $path)
    {
        // Your own code here. The parent finds the server, checks the signature and makes the image.
        return parent::image($path);
    }
}
```

```php
'controller' => \App\Http\Controllers\ImageController::class,
```

Set it in the config file. The image route reads it once, when the package boots, so a later `config()` call has no effect and
the package's own controller serves the images.

The controller's constructor takes `ServerDefinitions`, `ServerFactoryInterface` and `SignatureFactoryInterface`. If your
controller has its own constructor, pass all three to `parent::__construct()`.

### Answering a refused or missing image

By default a request with a bad signature gets a 403, and one for a missing image or an unknown server gets a 404. To answer
in another way, give the controller a callback:

```php
use AmpedWeb\GlideInABox\Controller\GlideImageController;
use Exception;
use League\Glide\Signatures\SignatureException;

$this->app->afterResolving(GlideImageController::class, function (GlideImageController $controller) {
    $controller->setSignatureFailedCallback(fn (SignatureException $e) => redirect('/sign-in'));

    $controller->setFileNotFoundCallback(function (Exception $e) {
        report($e); // Logs why there is no image.

        return response()->file(public_path('missing.png'));
    });
});
```

* What the signature-failed callback returns decides what happens. A response is sent in place of the image. `true`
  serves the image although the signature is wrong. Anything else, including `false` or nothing, gives a 403.
* What the file-not-found callback returns is the response.
* The image route is not in the `web` middleware group, so a callback has no session and no signed-in user.

## Upgrading from 1.x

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

## Upgrading from 2.x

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
