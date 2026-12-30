# AGENTS.md

This file provides guidance to AI coding agents working in this repository. Claude Code, OpenCode, Cursor and Codex
all load it. It is the single source of the project's agent instructions: edit this file, not `CLAUDE.md` (which only
imports it), and do not add tool-specific instruction files.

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
vendor/bin/phpstan analyse --memory-limit=512M       # static analysis (src and tests, per phpstan.neon)
```

The checks are PHPUnit and PHPStan. With an empty result cache PHPStan needs more than PHP's default 128M, so keep the
`--memory-limit`. It runs at level 10, the maximum, from `phpstan.neon` (the same file as in
`ampedweb/glide-url-helper`), with no baseline and no `ignoreErrors`. Use an inline
`@phpstan-ignore <identifier> (reason)` only in a test that deliberately breaks a declared type to prove it is
enforced, never in `src`. `.github/workflows/tests.yml` runs both checks on PHP 8.4 and 8.5, each with Laravel
12 and 13, for every push and pull request to `dev` and `main`. `composer.lock` holds Laravel 13, so to run the checks
on Laravel 12, use the workflow's `composer require` command in a scratch copy: it changes `composer.json` and the lock.

`phpcs`, `phpmd` and `pdepend` are in `require-dev` but have no config files in the repo. The only recorded
invocations are commented out in `Jenkinsfile` (for example `vendor/bin/phpcs --standard=PSR2 --extensions=php src`).

`mise.toml` pins PHP 8.5. Run the commands above through `mise exec --` (or in a shell with mise activated) once the
checkout is trusted with `mise trust`; the system `php` can be a different version. In a git worktree the copied
`mise.toml` is untrusted, so call the PHP binary by path there instead of running `mise trust`.

The dev dependencies (PHPUnit 13, Testbench 11 on Laravel 13) need PHP >= 8.4.1, and `composer.json` lets
consumers install the package on PHP >= 8.4.

## Architecture

Everything is wired in `src/Providers/PackageServiceProvider.php` (auto-discovered via `extra.laravel.providers`). It
is not deferred: it registers the image route and merges the package's config, and both must happen before a request
is routed. It binds four things, each built on first use: `ServerDefinitions` (the server settings, read once),
`FluentUrlBuilderFactory`, `ServerFactoryInterface` and `SignatureFactoryInterface`. The last two are what an app
replaces, so they use `singletonIf` and `bindIf` and an app's own, bound earlier, are kept. It binds no Glide class.

`register()` merges `src/config/glideinabox.php` under the app's config with `mergeConfigFrom`, which merges the top
level only, so an app's `servers` list replaces the shipped one whole.

The config defines image servers in a `servers` list, the only accepted shape. `src/Support/ServerDefinitions.php`
reads the whole `glideinabox` config into one `ServerDefinition` per entry (exactly one `is_default`, keys checked by
`ServerKey`). Only `base_url` and `controller` are set outside the list; `base_url` is read through
`GlideConfig::baseUrl()`. Any name in `ServerDefinition::settingNames()` found outside the list throws
`InvalidArgumentException`, because it reaches no server and ignoring it once left signing off unnoticed. For the same
reason, any other name throws too, in an entry or outside the list, except a `base_url` in an entry, which is ignored.
Outside the list, `imageController`, the 2.x name of `controller`, has a message of its own, so that nobody deletes it.
`signature_key`, `source`, `watermarks` and `cache_path_prefix` are coerced by `GlideConfig::nullableString()`,
`signatureKeyValue()` and `watermarksValue()`: `null` gives the default (except `cache_path_prefix`, where only a
missing key gives `.cache` and `null` means no prefix), any other scalar becomes a string as PHP's coercion did before
(`false` gives `''`), and an array or object (other than a `FilesystemAdapter` for `watermarks`) throws
`InvalidArgumentException` naming the full config path. A `signature_key` of `''` throws too, and so does the
key the package once published (`docs/adr/0005-refuse-the-published-signing-key.md`). The other keys (`driver`,
`max_image_size`, `presets` and others) go to `ServerFactory` unchecked.

Each object that belongs to a server is built from its `ServerDefinition` by a factory of its own.
`ServerDefinitions::fromServerKey()` finds the definition; a `null` or empty key gives the default server.
`src/Factories/ServerFactory.php` (bound as `ServerFactoryInterface`) builds a new Glide `Server` on every call. It is a
singleton that can outlive a request, so it takes a closure giving the `ResponseFactory` for the current one, never a
request. It never creates a missing `source` or `watermarks` folder. It takes the cache disk in its constructor, so an unusable disk fails when the controller is built.
`src/Factories/FluentUrlBuilderFactory.php` gives a new `FluentUrlBuilder` on every call, because that builder keeps the
path and parameters it is given. It has no cache disk, so `glide_url()` never needs one. A server other than the
default caches under `<cache_path_prefix>/<server_key>`, because Glide's cache key leaves out the source root. For the same
reason `ServerDefinitions` refuses two servers with one cache folder, compared without case after Flysystem's path clean-up.
`docs/adr/0003-separate-factories-per-concern.md` records why, and supersedes ADR 0002.

Request flow for `GET /{base_url}/{path}`:

1. `src/routes/web.php` registers the route `glideinabox.image`. The controller class comes from
   `config('glideinabox.controller')`, defaulting to `GlideImageController`. Users extend that controller rather
   than replace it.
2. `GlideImageController::image()` prefixes the path with `base_url` and removes the `server` query parameter, which
   `glide_url()` adds after signing. It asks `ServerDefinitions` for the requested server: a missing or empty `server`
   means the default. An unknown or non-string `server` goes straight to the file-not-found callback or `abort(404)`,
   before the signature is checked, so a signed install gives 404, not 403. It then calls
   `GlideSignatureValidationService::validate()` with that server's signature, and with the path given a leading
   slash, because that is the path the `UrlBuilder` signed. On failure it calls the controller's signature-failed
   callback if set, otherwise `abort(403)`. The callback serves the image only by returning `true`; a response it
   returns is sent, and anything else is a 403 (`docs/adr/0004-only-true-serves-a-badly-signed-image.md`). The
   signature is checked against the values in `QUERY_STRING`, because middleware such as Laravel's `TrimStrings` changes
   the query, but the image is made from the changed values, so an app's own limits hold. When `QUERY_STRING` holds more
   values than `max_input_vars`, PHP cannot read them all, so the check gets the changed values too. Query keys that
   PHP parsed as integers are dropped before validation.
3. It asks the `ServerFactoryInterface` for the Glide `Server` outside the `try`, so a server that cannot be built, for
   example with an unknown `driver`, is an error and not a 404. It then calls `Server::getImageResponse()`.
   Any exception from that call (missing file, Flysystem metadata error, anything else) goes to the file-not-found
   callback if set, otherwise `abort(404)`.
4. The `Server` is built with `src/Response/ResponseFactory.php`, the package's own Symfony `StreamedResponse` factory
   (it replaced `league/glide-symfony` in 1.0.0). It sets one-year public cache headers and handles `304 Not Modified`.

Signing is off by default (`signature_key => null`), and each server has its own key.
`SignatureFactoryInterface::forServer()` gives the `SignatureInterface` for a server. `FluentUrlBuilderFactory` calls
it to sign URLs and the controller calls it to validate requests, so the two use one algorithm and one key.
`src/Signatures/SignatureFactory.php`, the bound implementation, gives `AlwaysValidSignature` for a `null` key (it
adds no `s` parameter and accepts every request) and Glide's `Signature` for any other key. An app changes signing for
every server by binding its own factory.

Storage: each server's source filesystem is a local Flysystem adapter rooted at its `source` (default
`public_path('storage')`). The cache uses the app's default Laravel disk driver with `cache_path_prefix`. Watermarks
accept either a path or a `FilesystemAdapter` instance.

`glide_url()` in `src/helpers.php` returns `FluentUrlBuilderFactory::fromServerKey($server)` with the path set. The
factory sets the builder's two closures. The path closure strips a leading `/storage/` and normalises backslashes, so
paths from `Storage::url()` work directly. It strips `<app.url>/storage/` too, which the `public` disk's URLs start
with. The URL closure makes the URL absolute and, for a server other than the default, appends `server=<key>` after the builder has signed.

## Testing notes

- `tests/TestCase.php` (Orchestra Testbench) runs on the shipped config as the provider merges it. Its
  `#[WithConfig('glideinabox.base_url', '', defer: false)]` sets `base_url` to `''` before the provider registers,
  and `setUp()` sets the default server's `max_image_size` to `50 * 50`. Test URLs therefore have no `/img` prefix.
  To test a non-empty `base_url`, set it before the provider boots, in `defineEnvironment()` or a
  `#[DefineEnvironment]` method, because the route prefix is read at boot (see `tests/Feature/BaseUrlPrefixTest.php`).
  Testbench runs `defineEnvironment()` after the `#[DefineEnvironment]` methods, so a base class must not set
  `base_url` there.
- Testbench boots through the console kernel, which loads every deferred provider, so it cannot show whether the
  route exists in a web request. `tests/Feature/HttpBootRouteTest.php` boots a plain application through the HTTP
  kernel for that.
- Testbench keeps a compiled provider manifest in `vendor/orchestra/testbench-core/laravel/bootstrap/cache/`. It is
  only rebuilt when the list of providers changes, so after changing how the provider registers, run
  `vendor/bin/testbench package:purge-skeleton` or tests keep the old behaviour.
- `tests/ImageTestCase.php` copies `tests/fixtures/cat.png` onto the `public` disk; extend it for tests that need a
  real image. `tests/Concerns/ConfiguresTwoServers.php` adds a default server `main` and a second server
  `otherserver` with its own source. `tests/Doubles/ServerNameSignatureFactory.php` is an app's own signature
  factory, unlike Glide's, for tests that must tell which signature was used.
- `tests/Feature/DocumentationExamplesTest.php` runs every `glide_url()` example and checks every enum case in the `php`
  fences of `README.md` and `docs/static-site/`. An example gets only the `use` lines above it on its page, and a new
  example is picked up with no change to the test. Config, signature and controller examples are not run.
- Use PHPUnit's own test doubles (`createMock()`, `createStub()`), not Mockery: they are typed as the mocked class,
  so PHPStan accepts them without an extension.
- Because signing is off by default, a test that expects a 403 must set `glideinabox.servers.0.signature_key` first
  (as `ImageResponseTest` does). Without it the request falls through to a 404, and `NotFoundHttpException` is itself
  an `HttpException`.

## Branching and releases

- `main` holds released code only. Only `dev` and hotfix branches merge into `main`, and every merge into `main` is a
  release: it is tagged with a semantic version (major, minor or patch) and then pushed.
- `dev` is the integration branch and is kept up to date with `main`. If `main` ever gains a commit that `dev` lacks,
  merge `main` into `dev` straight away.
- Feature branches start from `dev` and merge back into `dev` when done. Never branch a feature off `main`, and never
  merge a feature branch into `main`.
- Every task that changes files or behaviour is done on its own branch, including documentation and tooling changes.
  Before the first change, create `feature/<slug>` from `dev`, with `<slug>` a short kebab-case name for the task
  (`feature/branching-strategy`). Never commit task work directly to `dev` or `main`. The release and hotfix steps below
  are the only exceptions, and they name the branch they commit to.
- `dev` merges into `main` only when its changes are ready to be tagged. The release steps are:
  1. On `dev`, move the `## [Unreleased]` entries in `CHANGELOG.md` under `## x.y.z - <date>`, leave an empty
     `## [Unreleased]` above it, and commit.
  2. Merge `dev` into `main`.
  3. Tag that commit `vx.y.z`, as a lightweight tag with a `v` prefix to match earlier tags (`v1.0.0`).
  4. Push `main` and the tag. Only the repository owner pushes.
- A hotfix is an urgent fix to the released version that cannot wait for `dev`, because `dev` holds unreleased work. It
  ships as a patch release without that work. The hotfix steps are:
  1. Branch `hotfix/x.y.z` from `main`, named for the patch version it will become (`hotfix/1.0.1` after `v1.0.0`).
  2. Make the fix with a test, add its entry to `CHANGELOG.md` under `## x.y.z - <date>` directly below the empty
     `## [Unreleased]`, and commit.
  3. Merge the hotfix branch into `main` and tag that commit `vx.y.z`.
  4. Merge `main` into `dev` straight away. In `CHANGELOG.md`, keep `dev`'s `## [Unreleased]` entries at the top, with
     the patch section below them.
  5. Push `main` and the tag (repository owner only), then delete the hotfix branch.

## Architecture decision records

An architecture decision record (ADR) records why a significant decision was made. ADRs live in `docs/adr/`;
`docs/adr/README.md` gives the file naming, statuses and template.

Offer an ADR when a decision meets at least two of these:

- It is expensive to reverse: it changes the published config shape, a public class or helper, a dependency, or the
  request flow.
- Two or more viable approaches were weighed, and the reasons for rejecting the others would otherwise be lost.
- It would surprise a newcomer, who would ask "why not just use X?".
- It constrains several parts of the package, or every consumer of it.
- It accepts a known trade-off, such as security for convenience or a cost in performance.

Examples from this package's history: replacing `league/glide-symfony` with `src/Response/ResponseFactory.php`, and
shipping with URL signing off by default.

Do not offer an ADR when any of these holds:

- The choice is easy to reverse or local to one class, such as a private method's name or a test's structure.
- There was no real alternative.
- Tooling enforces it, or a convention already recorded in this file covers it, such as using PHPUnit doubles instead
  of Mockery.
- It is how-to or reference material: usage docs, setup steps or configuration options.
- It is still exploration, such as a spike or an unapproved plan.
- It would backfill a past decision whose reasons are no longer known.

An exclusion overrides the criteria. A decision that reverses an earlier one with no ADR gets a standalone ADR, whose
Context names the earlier choice.

To offer one, ask at the point the decision is made, in a plan's options or during implementation. Use the agent's
structured question tool where it has one (for example `AskUserQuestion` in Claude Code); otherwise give the options
as a numbered list and wait for an answer. Give three options:

- **Write the ADR now**: add it on the current branch, committed according to the plan's commit choice.
- **Record it as a follow-up**: list it in the plan doc or in the post-implementation notes.
- **No ADR**: do nothing further.

Ask once per decision, and do not ask again about a decision that was answered "No ADR".

## Stale material

This does not reflect the current code; do not rely on it without checking:

- `Jenkinsfile` targets PHP 7.3 to 8.0 and checks out a different fork. `composer.json` requires PHP >= 8.4.

`docs/static-site/` is a Jekyll site (just-the-docs theme) published to GitHub Pages by
`.github/workflows/pages.yml` on every push to `main`. `CHANGELOG.md` follows Keep a Changelog; add entries under
`[Unreleased]`.
