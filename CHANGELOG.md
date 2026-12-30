# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

Types of changes

* **Features** for initial package features.
* **Added** for new features.
* **Changed** for changes in existing functionality.
* **Deprecated** for soon-to-be removed features.
* **Removed** for now removed features.
* **Fixed** for any bug fixes.
* **Security** in case of vulnerabilities.

## [Unreleased]

## 3.0.0 - 2026-12-30

### Added
* Multiple image servers: a `servers` list in `config/glideinabox.php`, each entry keyed by `server_key` with
  exactly one `is_default`. `glide_url($path, $serverKey)` builds a URL for a named server, and requests pick their
  server with a `server` query parameter, which is not part of the signature. Two servers that would have the same cache
  folder throw `InvalidArgumentException`.
* `ServerFactoryInterface`, bound in the container to `AmpedWeb\GlideInABox\Factories\ServerFactory`. It builds the
  Glide `Server` for one `ServerDefinition`. Bind your own implementation to change how every server is built.
* `FluentUrlBuilderFactory::fromServerKey($serverKey)`, which gives a new `FluentUrlBuilder` for one server, and
  `ServerDefinitions::fromServerKey($serverKey)`, which gives its settings. With no key, or an empty one, both use
  the default server.
* `SignatureFactoryInterface`, bound in the container to `AmpedWeb\GlideInABox\Signatures\SignatureFactory`. It
  builds the one signature a server uses both to sign URLs and to validate requests. Bind your own implementation to
  replace Glide's signature on every server.
* A `LICENSE` file. Installs no longer include the tests, docs and development files.
* `GlideConfig::signatureKeyValue()`, which reads a `signature_key` and refuses an empty one and the published one, and
  `ServerDefinition::settingNames()`, the names a server entry can hold.

### Changed
* BREAKING - The `servers` list is the only config shape. A server setting at the top level of
  `config/glideinabox.php` (`server_key`, `is_default`, `signature_key`, `source`, `watermarks`,
  `watermarks_path_prefix`, `cache_path_prefix`, `defaults`, `presets`, `driver`, `group_cache_in_folders` or
  `max_image_size`) now throws
  `InvalidArgumentException` naming it, the first time an image is requested or `glide_url()` is called. To upgrade,
  move every setting except `base_url` and `imageController` (now `controller`) into one `servers` entry with
  `'server_key' => 'default'` and `'is_default' => true`. URLs and cached images of that server are unchanged. An entry
  can hold only those settings: any other name, such as a misspelt one, throws too. A `base_url` there is ignored.
* BREAKING - The `imageController` setting is now called `controller`. The old name throws `InvalidArgumentException` naming
  the new one, the first time an image is requested or `glide_url()` is called. Rename it and do not delete it: without it,
  the package's own controller serves the images, and any access checks in yours are skipped.
* BREAKING - Any other name at the top level of `config/glideinabox.php` than `base_url`, `controller` and `servers` now
  throws `InvalidArgumentException` naming it. Before, it was ignored. Delete such a name, except `imageController`, which
  you rename. Moving it into a `servers` entry throws as well.
* BREAKING - The package's own config file is now merged under the app's. An app that has not published the config
  gets the shipped settings: images are served under `/img`, where the site root was used before, `max_image_size`
  is `2000 * 2000`, where there was no limit, and the presets `small` and `medium` exist. A published config with no
  `base_url` gets `img`; set `'base_url' => ''` to keep the root. An app that caches config or routes must rebuild
  both after upgrading, because a config cache built on 2.x holds none of the merged settings.
* BREAKING - `GlideImageController::__construct()` now takes `ServerDefinitions`, `ServerFactoryInterface` and
  `SignatureFactoryInterface`, in place of `Server` and `GlideSignatureValidationService`, and the `$server` and
  `$signatureValidation` properties are removed. A controller subclass with its own constructor must pass all three
  to `parent::__construct()`; a subclass without one needs no change. The controller serves every server, the
  default included, through these factories, so a custom `SignatureFactoryInterface` applies to all of them.
* `glide_url()` builds the URL for every server, the default included, through `FluentUrlBuilderFactory`. It no
  longer resolves `FluentUrlBuilder` from the container, so an app that rebound `FluentUrlBuilder` or `UrlBuilder`
  to change the URLs must bind a `SignatureFactoryInterface` or its own `FluentUrlBuilderFactory` instead.
* A request whose `server` query parameter names no configured server now returns 404 (or calls the file-not-found
  callback). Before, Glide ignored the parameter: the image was served with signing off. With signing on, the request got
  403 when `server` was added to a signed URL.
* BREAKING - `server` is now the package's own query parameter. A URL that an app made with a `server` parameter of its own,
  for example with `custom()`, was served before, signed or not. It now gives 404, or 403 when it is signed and names one of
  the app's servers. An unsigned one that names a server is served from that server. Use another name, and create stored
  URLs again.
* With signing on, a signed URL with `server=` (empty) or `server=<default server_key>` appended is now served.
  Before, it got 403.
* Glide's `base_url` now comes from the same value as the route prefix.
* The server settings are read once, the first time a server is resolved, together with the `base_url` that Glide
  strips and that generated URLs start with. Changing them afterwards has no effect until
  `ServerDefinitions::class`, `ServerFactoryInterface::class` and `FluentUrlBuilderFactory::class` are forgotten from
  the container.
* BREAKING - The default filesystem disk, which holds the Glide cache, must now be an
  `Illuminate\Filesystem\FilesystemAdapter`. Before, any disk with a `getDriver()` method was accepted. A custom disk
  registered with `Storage::extend()` that does not return one now throws `LogicException` when an image is requested.
* An invalid `source` or `watermarks` value now throws `InvalidArgumentException` when `glide_url()` is called, not
  only when an image is requested.
* An array `cache_path_prefix` now throws `InvalidArgumentException` naming its config path, in place of a
  `TypeError` inside Glide.
* BREAKING - Requires Laravel 12 or 13. Before, `composer.json` named no version.
* A `source` that does not exist and cannot be created now gives 404. Before, it gave a 500 error.

### Security
* BREAKING - The signature-failed callback serves the image only when it returns `true`. A response it returns is sent in
  place of the image, and anything else gives 403. Before, `false` served the image, and a response or nothing was a 500
  error. `GlideSignatureValidationService::validate()` and `SignatureValidationServiceInterface::validate()` now return
  `Symfony\Component\HttpFoundation\Response|true`, so a class of yours that overrides or implements either with
  `Closure|bool` is a fatal error until you change it.
* BREAKING - The signing key this package published now throws `InvalidArgumentException` when a server uses it. The
  shipped config held it up to 1.0.0, and the 2.0.0 documentation showed it as an example. Anyone can read it, so anyone
  could sign a URL for an app that kept it. Set a new random key. URLs signed with the old one stop working.
* A signed URL with an empty parameter added to it, such as `&h=`, now gets 403. Before, it was served.
* BREAKING - A `signature_key` of `''` now throws `InvalidArgumentException` naming its config path; `false` is cast
  to `''` and throws too. Before, such a key signed URLs while nothing checked the signature, so a blank key in
  `.env` left images unsigned with no error. Only `null` turns signing off.
* A `signature_key` of `'0'` is now checked on requests. Before, PHP's `empty()` treated it as no key.

### Fixed
* A signed URL with an empty or space-padded value, such as `custom(['w' => ''])`, is now served. Laravel's middleware
  changes such values before the signature is checked, so it got 403. The check now uses the values as they were sent.
* With an empty `base_url`, `/` now goes to the app's own home page. Before, the image route took it and gave a 500 error.
* `base_url` can have slashes around it. Before, `/img` gave `//img/...` URLs, and `img/` gave 403 when signing was on.
* `glide_url()` accepts the absolute URLs that `Storage::disk('public')->url()` gives.
* An image request no longer creates a missing `source` or `watermarks` folder. A `public/storage` made that way stopped
  `php artisan storage:link` from making the link.
* Each image response now answers its own request when one application handles several. Before, a visitor with no cached
  copy could get an empty 304.
* A request is now validated against the same path its URL was signed with, leading slash included. With an empty
  `base_url` the two differed. Glide's own signature trims the slash, so only a custom signature was affected.
* The image route is now registered in every request. Since 2.0.0 the package's service provider was deferred, so
  in a web request without cached routes the route did not exist when the URL was matched, and images returned 404.
  The provider is no longer deferred. After upgrading, run `php artisan clear-compiled`: a compiled
  `bootstrap/cache/services.php` keeps treating the provider as deferred until it is rebuilt.

### Removed
* BREAKING - An app's own binding of any of the five classes below no longer has any effect, and nothing throws. The same
  goes for `extend()` and `resolving()` on them. If yours refused requests, they are served until you replace it: see
  "Upgrading from 2.x" in the README.
* BREAKING - The container bindings for `League\Glide\Server`, `League\Glide\Signatures\Signature`,
  `GlideSignatureValidationService`, `League\Glide\Urls\UrlBuilder` and `AmpedWeb\GlideUrl\FluentUrlBuilder`. Each
  described the default server only. Use `ServerFactoryInterface` for a `Server` and `glide_url()` or
  `FluentUrlBuilderFactory` for a URL builder, and replace a rebound `Signature` with your own
  `SignatureFactoryInterface`.
  * Resolving `Server`, `Signature` or `GlideSignatureValidationService` from the container now throws
    `BindingResolutionException`.
  * Resolving `UrlBuilder` or `FluentUrlBuilder` does not throw: Laravel builds one with no base URL and no
    signature, so its URLs have no prefix and are unsigned. Search your app for both before upgrading.
* `PackageServiceProvider::provides()`, with the provider's deferral.
* `GlideConfig::signatureKey()`, `sourcePath()` and `watermarks()`. Each server's settings are now read through
  `ServerDefinitions`, and `GlideConfig::nullableString()` and `watermarksValue()` keep the same coercion rules.

## 2.0.0 - 2026-12-12

### Removed
* GlideServerServiceProvider - functionality now in central package service provider.
* SignatureServiceProvider - functionality now in central package service provider.
* Dev dependency `sebastian/phpcpd`, which is abandoned.

### Added
* Ability to override image controller FQN via configuration
* Dev dependency PHPStan, run at level 10 over `src` and `tests`.

### Changed
* BREAKING - Url signing is now disabled by default.
* Upgrade dev dependencies to PHPUnit 13, Orchestra Testbench 11 (Laravel 13), PHPMD 3, PDepend 3 and
  PHP_CodeSniffer 4. Running the test suite now needs PHP >= 8.4.1.
* An array or object `glideinabox` config value for `base_url`, `signature_key`, `source` or `watermarks` (other than
  a `FilesystemAdapter` for `watermarks`) now throws `InvalidArgumentException` naming the key, in place of a
  `TypeError` inside Glide. Scalar values, including `false` from `env()`, keep working as before.
* `source => null` now falls back to `public_path('storage')` instead of throwing `TypeError`.
* Query keys that PHP parses as integers (`?0=x`) are ignored, so a hand-made signed URL that includes one fails
  signature validation. Glide never reads such keys and never generates them.
* A default filesystem disk without a `getDriver()` method now throws `LogicException` with a clear message, in
  place of an undefined-method `Error`.
* BREAKING - Require `ampedweb/glide-url-helper` `^4.0` (was `^2.0`), `league/glide` `^4.2` directly (was `^3.0`
  through the helper) and PHP >= 8.4 (was >= 8.1). Glide 4 brings Intervention Image 4.
  * `glide_url()` returns the v4 builder. Code that uses its removed or renamed API, such as
    `AmpedWeb\GlideUrl\Interfaces\*` (now `Enums\*`, so `Fit::CROP` becomes `Fit::Crop`) or the static
    `$MARKPOS_*` properties (now `Position` cases), must change; see the 3.0.0 and 4.0.0 sections of the
    [glide-url-helper changelog](https://github.com/ampedweb/glide-url-helper/blob/v4.0.0/CHANGELOG.md).
  * The Glide upgrade alone leaves URLs and signatures unchanged, but some builder calls now write different
    parameters or throw. For example, `blur()` with no argument no longer writes `blur=0`, and a width of zero
    throws `InvalidSizeException`.
  * A `glideinabox.driver` that names a custom or third-party driver class written for Intervention Image 3 must
    name one written for Intervention Image 4. `gd`, `imagick` and the built-in driver classes keep working. Glide 4
    also accepts `vips` (which needs `intervention/image-driver-vips`) and an array of driver options. See the
    [Glide releases](https://github.com/thephpleague/glide/releases).

## 1.0.0 - 2025-03-23

### Changed
* Remove reliance on league/glide-symfony package, adopt own custom response factory
* Update ampedweb/glide-url-helper to v2.0

## 0.7.0 - 2024-04-27
### Changed
* Use league/glide-symfony package instead of league/glide-laravel

## 0.6.1 - 2023-08-30
### Fixed
* Include `Exception` and `UnabletoRetrieveMetadata` in `GlideImageController::image`
  when calling fileNotFound callback

## 0.6.0 - 2023-07-31
### Added
* Callback to override behaviour on signature validation failure in GlideImageController::image
* Callback to override behaviour on file not found failure in GlideImageController::image

### Changed
* GlideImageController::image returns a 404 by default when an image file is not found

## 0.5.1 - 2023-04-13
### Removed
* Dependency on phploc/phploc

## 0.5.0 - 2022-03-14
### Changed
* Upgraded minimum dependency ampedweb/glide-url-helper to 0.3
* Updated feature tests.

## 0.4.1 - 2021-10-15
### Fixed
* Prevent runtime error when filename is full.

## 0.4 - 2021-09-09
### Changed
* Allow glide_url result to be printed directly

## 0.2.2 - 2021-06-11
### Fixed
* fix for unit tests

## 0.2.1 - 2021-05-22
### Fixed
* fix for config to allow for caching.

## 0.2.0 - 2021-03-20

### Changed
* glide_url helper function handles null input gracefully
* Fit constants moved from Size trait to Fit interface
* Watermark constants moved from Watermark trait to Position interface
* Filter constants moved from Effects trait to Filter interface
* Rotation constants moved from Orientation trait to Rotate interface
* All traits moved to `Can` namespace and named appropriately  
  For example: `Effects` is now known as `HasEffects`
* Crop constants moved from Crop trait to Crop interface
* Border constants moved from Border trait to Border interface

### Fixed
* GlideServerServiceProvider crashes when not given an instance of AdapterInterface for watermarkPath.  
  This is done by either passing the configuration paramater directly or, if it is not an instance of 
  AdapterInterface, wrapping it in a Local filesystem instance before passing it.

## 0.1.0

### Added
* .gitignore
* PHP extension requirements
* Orientation trait
* Encode trait
* Crop trait
* Flip Trait
* Size Trait
* PixelDensity Trait
* Adjustment Trait
* Effects Trait
* Border Trait
* DimensionParser Trait
* ColourParser Trait
* Background Trait
* Watermarks Trait

### Changed
* GlideUrl::preset starts an image builder instead of returning an image URL

### Fixed
* Broken unit tests in ImageResponseTest

[Unreleased]: https://github.com/ampedweb/laravel-glide-in-a-box/compare/v2.0.0...HEAD
