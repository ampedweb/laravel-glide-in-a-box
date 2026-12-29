# Plan: fixes from the pre-release review, before 3.0.0

## 1. Goal

Fix the problems the pre-release review confirmed, so that 3.0.0 cannot silently turn off an app's access control or
signing, and its upgrade guide is correct.

## 2. Verified

Checked on `dev` at `2d239e7`. "Probe" means a throwaway test in a scratch copy, run on `dev` and on tag `v2.0.0`.

1. **The first request is kept.** `src/Providers/PackageServiceProvider.php` binds `ServerFactoryInterface` with
   `singletonIf` and builds it with `$app->make(ResponseFactory::class, ['request' => app('request')])`.
   `src/Factories/ServerFactory.php` stores it: `private ResponseFactory    $responseFactory`. Probe with Octane's own
   `Worker`, sending cached, new, cached visitors (right answer 304, 200, 304): standard Octane is right; with the
   factory resolved at boot it gives 200, 200, 200; one application handling all three gives 304, 304, 304, so the new
   visitor gets an empty response. `ServerFactory` does not exist in `v2.0.0`, so its constructor is unreleased.
2. **Unknown server settings are ignored.** `src/Support/ServerDefinition.php` `fromArray()` reads named keys only.
   Probe: `'signature_keys' => 'secret'`, unsigned request, 200. ADR 0002 refuses settings outside the list for this
   reason: "a `signature_key` left at the top" was ignored. A `base_url` inside an entry is documented as ignored
   (`README.md`: "A `base_url` inside an entry is ignored: Glide gets the shared one.").
3. **A failed signature can serve the image.** `src/Services/GlideSignatureValidationService.php` does
   `return $callback($e);` with return type `Closure | bool`, and `GlideImageController::image()` discards the result of
   `->validate($signedPath, $params, $this->signatureFailedCallback);`. Probe, both versions: a callback returning
   `false` gives 200 `image/png`; one returning a 403 response gives 500. No page documents either callback setter.
4. **`base_url` keeps its slashes.** `src/Support/GlideConfig.php`: `return self::nullableString('glideinabox.base_url',
   config('glideinabox.base_url')) ?? '';`, and `FluentUrlBuilderFactory.php` adds more:
   `new UrlBuilder('/' . $this->baseUrl . '/', ...)`. Probe: `/img` gives `//img/cat.png`; `img/` with a key gives 403
   for the package's own URL.
5. **A missing source folder is created.** `ServerFactory.php` calls `new LocalFilesystemAdapter($definition->source)`,
   and `vendor/league/flysystem-local/LocalFilesystemAdapter.php:89` has `if ( ! $lazyRootCreation) {` before it creates
   the root. Probe: a request for a missing source gives 404 and the folder then exists.
6. **Absolute storage URLs fail.** `FluentUrlBuilderFactory.php` strips only `Str::startsWith($path, '/storage/')`.
   Laravel's `config/filesystems.php:44` sets the `public` disk's `url` to
   `rtrim((string) env('APP_URL'), '/').'/storage'`. Probe: the result is
   `http://localhost/http://localhost/storage/cat.png`. `AGENTS.md:109` says "paths from `Storage::url()` work directly".
7. **No Laravel requirement.** `composer.json` `require` lists only `ampedweb/glide-url-helper`, `league/glide` and `php`,
   while `src` uses `Illuminate\Support\ServiceProvider` and others. The full suite passes on Laravel 13.49 and, in a
   scratch copy, on 12.78 (256 tests each).
8. **Test gaps.** `src/routes/web.php:8` has `@todo Add tests fot imageController override`.
   `tests/Controller/GlideImageControllerTest.php:14` `it_throws_a_403_when_signature_validation_fails` sets no key and
   expects `HttpException`, which a 404 also is (`AGENTS.md`, "Testing notes"). The callback test at `:26` sets no key
   either, so its callback never runs.
9. **The upgrade guide is wrong in three places** (`README.md` and `docs/static-site/configuration.md`, same text):
   - Step 6 covers "code that takes ... from the container", not an app that binds its own. Probe: an app's own
     `GlideSignatureValidationService` that refuses everything gives 403 on `v2.0.0` and 200 on `dev`.
   - Step 1 rebuilds the config cache, step 2 then edits the config, so the cache holds the old settings.
   - Step 4: "images larger than 2000 by 2000 pixels are refused". Probe: 4000x1500 is served at 3264x1224, as
     `vendor/league/glide/src/Manipulators/Size.php` `limitImageSize()` divides both sides to fit.
10. **Changelog leftovers.** The last line links `[Unreleased]` to
    `https://github.com/GinoPane/composer-package-template/compare/v1.0.0...HEAD`, below an empty `## 1.0.0 - [Date]`.
11. **No licence file, and installs carry development files.** `composer.json` has `"license": "MIT"`, but
    `git ls-files` lists no `LICENSE`. There is no `.gitattributes`, so `git archive dev`, the content of a Composer dist
    install, is 1,361,920 bytes and holds 25 files under `docs` and 23 under `tests`. `ampedweb/glide-url-helper` has both
    files: `Copyright (c) 2021 Chris Powell`, and rules such as `/tests export-ignore`. This repository's first commit is
    dated 2020-10-24, by Chris Powell.
12. **A `server_key` of `'0'` can share the default server's cache.** `ServerKey::fromConfig()` accepts it
    (`/^[A-Za-z0-9_-]+$/`). With `cache_path_prefix` set to `null` or `''`, `ServerDefinition::cachePathPrefix()` returns the key alone,
    and
    Glide's `Server.php:469` tests `if ($this->cachePathPrefix)`, which is false for `'0'`. Glide's cache key leaves out
    the source root (`ServerDefinition.php`, comment on `cachePathPrefix()`), so the two servers' images collide.
13. **A signed URL with an empty or space-padded value gets 403.** `GlideImageController::image()` reads
    `request()->query->all()`, after Laravel's global `TrimStrings` and `ConvertEmptyStringsToNull` middleware have
    changed it. Probe: the signed URL for `['w' => '']` or `['markpad' => ' 5 ']` gives 403, and 200 without those two
    middleware. Comparing the signature with the values in `QUERY_STRING` gives 200 for both, and 403 for a tampered
    signature.

## 3. Options

1. **Fix everything above in 3.0.0 (recommended, scope chosen by the user).** Blast radius: eleven files in `src` (two of
   them comments only), their tests, `composer.json`, two new files at the root, the docs, and a large `composer.lock` diff
   that moves packages between sections without changing a version. Recommended because items 2 and 3 change behaviour and item 1
   changes a constructor that is not yet released, so all three are cheapest in this major version.
2. Fix items 1, 2, 3 and 9 only. Smaller diff, but broken `base_url` and storage URLs ship again. Not chosen.

Choices inside option 1:

- **Request (item 1):** `ServerFactory` takes a closure that returns the response factory and calls it for each server it
  builds. Binding with `bindIf` instead was tried on the same probe and still fails for one application handling several
  requests, because Laravel keeps the controller on the route.
- **Callback (item 3), chosen by the user:** `true` serves the image, a Symfony `Response` is sent as it is, and any other
  value gives 403. This narrows the return type of `validate()` on a public class and interface, so an app class that
  extends `GlideSignatureValidationService` or implements `SignatureValidationServiceInterface` with `Closure|bool` is a
  fatal error until it is changed. Accepted for a major version, because 3.0.0 no longer calls such a class at all.
- **Unknown settings (item 2):** throw, and still allow the documented `base_url`. Logging a warning was rejected: the
  image would still be served unsigned.
- **Glide options that were never passed on (item 2):** `temp_dir`, `source_path_prefix`, `cache_with_file_extensions`,
  `encoder` and others in an entry had no effect and now throw.
- **Uncreatable source (item 5):** it gives 500 today and will give 404, like any missing image. Accepted: the folder is
  read, never written, so not finding it is a missing file.
- **Architecture decision record (ADR):** the callback rule meets the criteria in `AGENTS.md` (it changes the request flow
  and a public class, and alternatives were weighed). Offered to the user with this plan.
- **Storage URLs (item 6):** strip `/storage/` only from URLs that start with the app's own `app.url`. Stripping it from
  any host would turn another site's URL into a local path.

Branch: `feature/pre-release-review-fixes` from `dev`, created before the first change, this plan included.

## 4. Stages

### Stage 1 `tdd`: use the current request for each image response

Depends on: none

Files: `src/Factories/ServerFactory.php`, `src/Providers/PackageServiceProvider.php`, `tests/Unit/ServerFactoryTest.php`,
new `tests/Feature/SuccessiveRequestsTest.php`.

Red test: one application gets a request with `If-Modified-Since`, then one without; the second must be 200 with a body
(it is 304 today). A second test resolves the factory first, then expects 304 for a request with the header.
The closure calls `request()`, not the captured `$app`, which under Octane can be the base application.

### Stage 2 `tdd`: refuse unknown settings in a server entry

Depends on: none

Files: `src/Support/ServerDefinition.php`, `tests/Unit/ServerDefinitionsTest.php`.

Red test: `signature_keys` in an entry throws `InvalidArgumentException` naming `glideinabox.servers.0.signature_keys`.
Guard tests: every name in `settingNames()` and `base_url` are still accepted.

### Stage 3 `tdd`: block the image unless the signature-failed callback allows it

Depends on: none

Files: `src/Services/GlideSignatureValidationService.php`, `src/Interfaces/SignatureValidationServiceInterface.php`,
`src/Controller/GlideImageController.php`, `tests/Feature/GlideSignatureValidationServiceTest.php`,
`tests/Controller/GlideImageControllerTest.php`.

`validate()` returns `Response|true` or aborts, and `image()` returns a `Response` it is given. Red tests, through a real
request with a key set: `false`, nothing and a string each give 403 with no image; a response is sent unchanged; `true`
serves the image. The two misleading controller tests in item 8 are given a key, so they test what their names say.

### Stage 4 `tdd`: accept slashes around base_url

Depends on: none

Files: `src/Support/GlideConfig.php`, `tests/Unit/GlideConfigTest.php`, `tests/Feature/BaseUrlPrefixTest.php`.

`defineEnvironment()` in `BaseUrlPrefixTest` takes the value from the test's data set, because it runs last.

Red test: with `/img`, `img/` and `/img/`, a signed `glide_url()` URL has the path `/img/cat.png` and is served.

### Stage 5 `tdd`: do not create a missing source or watermarks folder

Depends on: 1 (same file, `ServerFactory.php`)

Files: `src/Factories/ServerFactory.php`, `tests/Unit/ServerFactoryTest.php`, `tests/Feature/PackageServiceProviderTest.php`
(its `rmdir(__DIR__ . '/../../foo')` clean-up has nothing left to remove).

Red test: building a server with missing `source` and `watermarks` folders creates neither. Uses `lazyRootCreation: true`.

### Stage 6 `tdd`: accept absolute URLs from the app's public disk

Depends on: none

Files: `src/Factories/FluentUrlBuilderFactory.php`, `tests/Unit/FluentUrlBuilderFactoryTest.php`.

Red test: with `app.url` and the `public` disk's `url` set to absolute URLs (Testbench leaves them relative),
`Storage::disk('public')->url('cat.png')` gives the same URL as `cat.png`, also when `app.url` has a path. Guard test: a URL on another host is
left as it is.

### Stage 7 `scaffold`: test the imageController setting

Depends on: none

Files: `src/routes/web.php` (the `@todo` comment only), new `tests/Feature/ImageControllerOverrideTest.php`. The behaviour
exists, so there is no red step.

Proving check: the test passes, and fails when the route ignores the setting (tried in a scratch copy).

### Stage 8 `scaffold`: declare the supported Laravel versions

Depends on: none

Files: `composer.json` (`"illuminate/support": "^12.0 || ^13.0"`), `composer.lock`. The lock is updated with
`composer update --lock`, then `composer update illuminate/support laravel/framework --minimal-changes`. That moves
`laravel/framework` and its dependencies from `packages-dev` to `packages`; without it `composer install` fails.

Proving check: `composer validate --strict` passes, `composer install --dry-run` changes nothing, a script comparing the
old and new lock finds the same names and versions, `composer audit --locked` is clean, and the suite passes on
Laravel 12 in a scratch copy.

### Stage 9 `tdd`: refuse a server_key of '0'

Depends on: 2 (same test file, `tests/Unit/ServerDefinitionsTest.php`)

Files: `src/Support/ServerKey.php`, `tests/Unit/ServerDefinitionsTest.php`.

Red test: `'server_key' => '0'` throws `InvalidArgumentException` naming the config path. The
message says why `'0'` is refused. Guard test: `'10'` is accepted.

### Stage 10 `tdd`: check the signature against the query as it was sent

Depends on: 3 (same file, `GlideImageController.php`)

Files: `src/Controller/GlideImageController.php`, new `tests/Feature/SignedQueryTest.php`.

Only the signature check changes. Glide still renders from `request()->query`, and the server is still chosen from it, so
an app's own middleware keeps its effect. The check uses the same keys as today, with their values as sent:

```php
$queryString = request()->server->get('QUERY_STRING');
@parse_str(is_string($queryString) ? $queryString : '', $sent);
$signed = array_replace($params, array_intersect_key($sent, $params));
```

`@` because past `max_input_vars` `parse_str()` warns, which Laravel turns into a 500. Rendering from `QUERY_STRING` as well
was tried and rejected: a middleware that limits `w` was bypassed, and `?fm=jpg%20` stopped working.

Red test: the signed URLs for an empty and a space-padded value are served. Guard tests: the same URLs with a changed
signature give 403; a middleware that removes a parameter, or lowers `w`, still works; an unsigned padded value renders as
before. A signed URL with an unsigned empty parameter appended (`&x=`) is served today and will give 403: name it in the
changelog.

### Stage 11 `scaffold`: add the licence and leave development files out of installs

Depends on: none

Files: new `LICENSE` (the sibling package's MIT text, `Copyright (c) 2020 Chris Powell`), new `.gitattributes`
(`export-ignore` for `/.github`, `/docs`, `/tests`, `/.gitattributes`, `/.gitignore`, `/AGENTS.md`, `/CLAUDE.md`,
`/Jenkinsfile`, `/composer.lock`, `/mise.toml`, `/phpstan.neon`, `/phpunit.xml`).

Proving check, after the stage's commit because `git archive` reads commits: `git archive HEAD | tar -t` lists only `CHANGELOG.md`, `LICENSE`, `README.md`, `composer.json` and `src/`;
a scratch Laravel app that installs that archive with Composer serves an image.

### Stage 12 `scaffold`: correct the upgrade guide and document the changes

Depends on: 1 to 11

Files: `README.md`, `docs/static-site/configuration.md`, `docs/static-site/index.md`, `CHANGELOG.md`, `AGENTS.md`,
`src/config/glideinabox.php` (comments only), and an ADR in `docs/adr/` if the user chooses one.

- Upgrade guide: say that an app's own bindings of the removed classes no longer have any effect and what replaces each;
  move the cache rebuild to the last step; say large images are scaled down; add the callback rule and refused settings.
- Upgrade guide and a BREAKING changelog entry: classes that extend or implement the validation service or interface.
- Document both callback setters, the rules from stages 2 to 6, 9 and 10, and the Laravel versions in the requirements.
  Name the signed-query change from stage 10 in the changelog. Say that an entry takes only the listed settings, not every Glide option (`configuration.md:11`). Correct the changelog link and leftover section.

Proving check: `tests/Feature/DocumentationExamplesTest.php` passes. In a scratch Laravel app on 2.0.0 with cached config,
following the new steps in order gives a served image. `grep -n 'GinoPane\|are refused, where' CHANGELOG.md README.md
docs/static-site/configuration.md` finds nothing. The upgrade text is the same in both files.

Before hand-back: the full PHPUnit suite and PHPStan (`--memory-limit=512M`) once, and the Octane probe again.

Outside the checkout, steps only write scratch directories and read Packagist. Nothing is published or pushed.

## 5. Out of scope

- The 3.0.0 release itself, and pushing.
- A CI job for Laravel 12. Follow-up: until then, support for it rests on the check in stage 8.
- Signature, controller and config examples in the docs tests.

## 6. Acceptance criteria

- Each problem in section 2 has a test that failed before its fix, or for items 7 to 11 (7 and 11 are packaging) the named check.
- URLs, signatures and cache paths for a correctly configured server are unchanged (existing tests still pass).
- PHPUnit and PHPStan pass on Laravel 13, and PHPUnit on Laravel 12.

## Approval

- Approved by the user on 2026-12-29.
- Commit choice: one commit per stage. Run choice: stages in order, not in parallel.
- ADR: write `docs/adr/0004` for the callback rule in stage 12.
- The commit choice covers the initial implementation of each stage only. Follow-up work (review feedback, refactors,
  fixes) goes in ordinary follow-up commits, never an amend to keep a stage at one commit.
