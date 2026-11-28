# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Laravel package (`ampedweb/laravel-glide-in-a-box`) that wires [Glide PHP](https://glide.thephpleague.com/) into a
Laravel app: it registers an image-serving route, a Glide `Server`, optional URL signing, and a `glide_url()` helper
that returns a fluent URL builder. The fluent builder itself lives in a separate package, `ampedweb/glide-url-helper`
(namespace `AmpedWeb\GlideUrl`); changes to builder methods belong there, not here.

## Commands

```bash
composer install
vendor/bin/phpunit                                   # full suite
vendor/bin/phpunit --testsuite Feature               # one suite: Controller, Feature or Unit
vendor/bin/phpunit --filter it_throws_a_404_by_default_when_image_not_found   # one test
vendor/bin/phpunit tests/Unit/ResponseFactoryTest.php                          # one file
```

`phpcs`, `phpmd`, `phpcpd` and `pdepend` are in `require-dev` but have no config files in the repo. The only recorded
invocations are commented out in `Jenkinsfile` (for example
`vendor/bin/phpcs --standard=PSR2 --extensions=php src`). There is no enforced static analysis gate.

Under PHP 8.4 the suite prints deprecation notices from the Laravel 9 framework in `vendor/`; they are not failures.

## Architecture

Everything is wired in `src/Providers/PackageServiceProvider.php` (auto-discovered via `extra.laravel.providers`). It
is a `DeferrableProvider`, so its bindings are built lazily and every binding reads `config('glideinabox.*')` at
resolve time, not at register time. Any new binding must also be added to `provides()`.

Request flow for `GET /{base_url}/{path}`:

1. `src/routes/web.php` registers the route `glideinabox.image`. The controller class comes from
   `config('glideinabox.imageController')`, defaulting to `GlideImageController`. Users extend that controller rather
   than replace it.
2. `GlideImageController::image()` prefixes the path with `base_url`, then calls
   `GlideSignatureValidationService::validate()`. On failure it calls the controller's signature-failed callback if set,
   otherwise `abort(403)`.
3. It then calls `Server::getImageResponse()`. Any exception (missing file, Flysystem metadata error, anything else)
   goes to the file-not-found callback if set, otherwise `abort(404)`.
4. The `Server` is built with `src/Response/ResponseFactory.php`, the package's own Symfony `StreamedResponse` factory
   (it replaced `league/glide-symfony` in 1.0.0). It sets one-year public cache headers and handles `304 Not Modified`.

Signing is off by default (`signature_key => null`). When the key is empty the provider binds
`AlwaysValidSignature` (a no-op `SignatureInterface`) into the validation service, and `UrlBuilderFactory` is given a
null key so generated URLs carry no `s` parameter. Setting a key switches both sides on together.

Storage: the source filesystem is a local Flysystem adapter rooted at `glideinabox.source` (default
`public_path('storage')`). The cache uses the app's default Laravel disk driver with `cache_path_prefix`. Watermarks
accept either a path or a `FilesystemAdapter` instance.

`glide_url()` in `src/helpers.php` strips a leading `/storage/` from the path and normalises backslashes, so paths from
`Storage::url()` work directly.

## Testing notes

- `tests/TestCase.php` (Orchestra Testbench) loads `src/config/glideinabox.php` but overrides `base_url` to `''` and
  `max_image_size` to `50 * 50`. Test URLs therefore have no `/img` prefix.
- `tests/ImageTestCase.php` copies `tests/fixtures/cat.png` onto the `public` disk; extend it for tests that need a
  real image.
- Because signing is off by default, a test that expects a 403 must set `glideinabox.signature_key` first (as
  `ImageResponseTest` does). Without it the request falls through to a 404, and `NotFoundHttpException` is itself an
  `HttpException`.

## Stale material

These do not reflect the current code; do not rely on them without checking:

- `Jenkinsfile` targets PHP 7.3 to 8.0 and checks out a different fork. `composer.json` requires PHP >= 8.1.
- `README.md` lists PHP >= 7.3 and `league/glide-laravel`, which is no longer a dependency.
- `docs/configuration.md` shows a Flysystem v1 `Local` adapter and a set `signature_key`; the shipped config uses a
  plain path and `null`.

`docs/` is a Jekyll site (just-the-docs theme) published to GitHub Pages. `CHANGELOG.md` follows Keep a Changelog; add
entries under `[Unreleased]`.
