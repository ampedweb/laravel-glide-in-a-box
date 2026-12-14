# Plan: one resolution path per image server

Branch: `feature/per-server-resolution`, created from `dev`. Next release is a major (3.0.0).

## Approval

Approved by the user on 2026-12-14, as presented, after three rounds of review by a fresh subagent.

- **Commit choice:** one commit per stage. This covers the initial implementation of each stage only. Follow-up
  work afterwards (review feedback, refactors, fixes) is ordinary follow-up commits, never an amend to keep a stage
  at one commit.
- **Parallel choice:** not asked, because every stage depends on the one before it. Stages run in order.
- **ADR:** write ADR 0002 now, as Stage 9.
- Nothing is pushed, tagged or merged by the agent.

## 1. Goal

Replace the default-only container bindings with one per-server resolution path, make `servers` the only accepted
config shape, make signing swappable through one bound factory that both signing and validating use, and register
the image route in every HTTP request.

## 2. Verified

Each claim quotes the text relied on and names its file.

1. **The provider is deferred and registers the route in `boot()`.** `src/Providers/PackageServiceProvider.php:23`:
   `class PackageServiceProvider extends ServiceProvider implements DeferrableProvider`, and `:33`:
   `$this->loadRoutesFrom(__DIR__ . '/../routes/web.php');`. A deferred provider is loaded in two ways. The
   console kernel loads all of them: `vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:533`
   has `$this->app->loadDeferredProviders();`. Otherwise one is loaded when a service it provides is made:
   `Foundation/Application.php`, `loadDeferredProviderIfNeeded()`: `if ($this->isDeferredService($abstract) && !
   isset($this->instances[$abstract])) {`. The HTTP kernel does neither before routing: `Foundation/Http/Kernel.php`
   `bootstrap()` has only `$this->app->bootstrapWith($this->bootstrappers());`, and the first provided service is
   made when the controller is built, after the route has been matched. A probe that booted a plain Laravel application through the
   HTTP kernel printed `provider loaded after the request: false`, `glideinabox.image route registered: false`,
   `GET /img/cat.png status: 404`. Scope: the probe ran on `dev`; the `v2.0.0` tag has the same two lines but was
   read, not run.
2. **Five bindings describe the default server only.** Same file, `:66-94`: `$this->app->singleton(Server::class,`,
   `$this->app->singleton(Signature::class,`, `$this->app->singleton(GlideSignatureValidationService::class,`,
   `$this->app->singleton(UrlBuilder::class,` and, split over `:89-90`, `$this->app->bind(` then
   `FluentUrlBuilder::class,`. The first four are built from `$this->defaultServer()`; the fifth is built from the
   fourth: `return new FluentUrlBuilder($app->make(UrlBuilder::class));`.
3. **The controller has two paths.** `src/Controller/GlideImageController.php:28`:
   `public function __construct(Server $server, GlideSignatureValidationService $signatureValidation)`, and in
   `image()`: `[$server, $signatureValidation] = $definition === null ? [$this->server, $this->signatureValidation]
   : [app(ServerResolverInterface::class)->resolveServerByKey($definition->key->value), new
   GlideSignatureValidationService($definition->signature())];`.
4. **`glide_url()` has two paths.** `src/helpers.php:37`: `$fluentUrlBuilder = app(FluentUrlBuilder::class);` and
   `:39`: `$fluentUrlBuilder = new FluentUrlBuilder($definition->urlBuilder(GlideConfig::baseUrl()));`. The
   `server` parameter is appended at `:44`: `http_build_query(['server' => $definition->key->value])`.
5. **Top-level server keys are ignored once `servers` exists.** `src/Support/ServerDefinitions.php:29`:
   `if (!array_key_exists('servers', $glideinabox)) {` builds the flat server, otherwise `:38`:
   `return self::fromServersList($glideinabox['servers']);`. `tests/Unit/ServerDefinitionsTest.php:169` pins it:
   `test_top_level_server_settings_are_ignored_when_a_servers_list_exists`.
6. **An empty key turns validation off while URLs are still signed.** `src/Support/ServerDefinition.php:90`:
   `return empty($this->signatureKey) ? new AlwaysValidSignature() : new Signature($this->signatureKey);` and `:98`:
   `return UrlBuilderFactory::create('/' . $baseUrl . '/', $this->signatureKey);`. Glide's factory signs for any
   non-null key: `vendor/league/glide/src/Urls/UrlBuilderFactory.php`: `if (!is_null($signKey)) {`. The provider
   repeats the test for the default server: `PackageServiceProvider.php:78`:
   `$signature = empty($this->defaultServer()->signatureKey)`. A scalar key is cast to a string, so `false` becomes
   `''`: `src/Support/GlideConfig.php:43`: `return (string) $value;`.
7. **URL building never uses a swapped signature class.** `vendor/league/glide/src/Signatures/SignatureFactory.php:18`:
   `return new Signature($signKey);`. Validation for the default server does use the container:
   `PackageServiceProvider.php:80`: `: $this->app->make(Signature::class);`.
8. **`AlwaysValidSignature` is safe to give to a `UrlBuilder`.** `src/Signatures/AlwaysValidSignature.php`:
   `addSignature()` is `return $params;`, and `vendor/league/glide/src/Urls/UrlBuilder.php` calls it as
   `$params = $this->signature->addSignature($parts['path'], $params);`, so no `s` parameter is added.
9. **`FluentUrlBuilder` is mutable.** `vendor/ampedweb/glide-url-helper/src/FluentUrlBuilder.php:56`: "Parameters
   set before are kept, so one configuration can be applied to several images".
10. **The shipped config is never merged.** `PackageServiceProvider.php` `boot()` only calls `$this->publishes(`,
    and `register()` has no `mergeConfigFrom`. `src/Support/GlideConfig.php`: `baseUrl()` ends `?? ''`, and
    `src/routes/web.php` registers `Route::get('{path}', ...)->where('path', '.*')` under that prefix. The probe
    printed `base_url in this app: NULL` for an app with no published config.
11. **`resolveServerByKey()` is unreleased.** `CHANGELOG.md` lists it under `## [Unreleased]`, and the latest tag is
    `v2.0.0`.
12. **The tests use the flat shape.** `tests/TestCase.php`: `$config['max_image_size'] = 50 * 50;` on the top-level
    array; `tests/Feature/ImageResponseTest.php:49`: `Config::set("glideinabox.signature_key", '12345');`;
    `tests/Feature/PackageServiceProviderTest.php:30`: `Config::set('glideinabox.watermarks', $watermarkPath);`.
13. **ADR 0001 states what this plan reverses.** `docs/adr/0001-multiple-image-servers.md`: "Without the list, the
    flat config is one server keyed `default`" and "`Server::class` stays bound, to the default server, so the
    controller's constructor is unchanged". `docs/adr/README.md`: "A changed decision is a new ADR that supersedes
    the old one".
14. **A provider that is not deferred registers its routes before the app's own.**
    `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php`:
    `$this->app->booting(function () {` then `$this->app->register(AppRouteServiceProvider::class, force: true);`,
    and `Foundation/Application.php`, `boot()`: `$this->fireAppCallbacks($this->bootingCallbacks);` followed by
    `array_walk($this->serviceProviders, function ($p) {` and `$this->bootProvider($p);`. The app's route provider
    is therefore registered last and boots last. Read, not run.
15. **Two of the five classes still resolve with no binding.** The container autowires a concrete class whose
    constructor needs nothing it cannot supply. `vendor/league/glide/src/Urls/UrlBuilder.php:32`:
    `public function __construct(string $baseUrl = '', ?SignatureInterface $signature = null)`, and
    `vendor/ampedweb/glide-url-helper/src/FluentUrlBuilder.php:50`:
    `public function __construct(UrlBuilder $urlBuilder)`, which the container fills with that `UrlBuilder`. The
    other three
    cannot be autowired: `vendor/league/glide/src/Signatures/Signature.php:19`:
    `public function __construct(string $signKey)`; `vendor/league/glide/src/Server.php`:
    `public function __construct(FilesystemOperator $source, FilesystemOperator $cache, ApiInterface $api)`; and
    `src/Services/GlideSignatureValidationService.php:20`: `public function __construct(SignatureInterface $signature)`.
    A probe on a bare `Illuminate\Container\Container` printed `RESOLVES silently /cat.png?w=100` for `UrlBuilder`
    and `FluentUrlBuilder`, and `THROWS Illuminate\Contracts\Container\BindingResolutionException` for the other
    three.
16. **`v1.0.0` registered the route from a provider that was not deferred, and the shipped prefix is `img`.**
    `git show v1.0.0:src/Providers/GlideInABoxRoutesProvider.php`: `class GlideInABoxRoutesProvider extends
    ServiceProvider` with `$this->loadRoutesFrom(__DIR__ . '/../routes/web.php');` in `boot()`.
    `src/config/glideinabox.php:7`: `'base_url'          => 'img',`.
17. **A compiled services manifest keeps a provider deferred until the provider list changes.**
    `vendor/laravel/framework/src/Illuminate/Foundation/ProviderRepository.php:108`:
    `return is_null($manifest) || $manifest['providers'] != $providers;`.
18. **`mergeConfigFrom` merges the top level only.**
    `vendor/laravel/framework/src/Illuminate/Support/ServiceProvider.php:168-169`: `$config->set($key, array_merge(`
    then `require $path, $config->get($key, [])`. A published flat config therefore keeps its own top-level keys and
    gains the shipped `servers` list.
19. **The resolver's binding reads the cache disk when the resolver is built.**
    `src/Providers/PackageServiceProvider.php:61`: `$this->cacheFilesystem($app->make(Filesystem::class)),`, which
    throws `LogicException` for a disk without `getDriver()`. `glide_url()` does not build the resolver for the
    default server today (fact 4).

## 3. Options

Decided by the user before this plan:

- Remove the five default-only bindings, with no throwing guards left behind. Consequence, stated in the
  changelog: `app(UrlBuilder::class)` and `app(FluentUrlBuilder::class)` still resolve, because the container
  autowires `new UrlBuilder('', null)`, and give unsigned URLs with no prefix; the other three throw (fact 15).
- `GlideImageController` loses `__construct(Server, GlideSignatureValidationService)` and its two protected
  properties.
- `FluentUrlBuilder` is new on every call.
- `signature_key` `null` is the only value that turns signing off.
- One `SignatureInterface` per server, built by a factory behind an interface bound in the container.
- One resolver returning a per-server object (chosen over separate factory classes).
- The shipped config is merged with `mergeConfigFrom`.
- The route bug is fixed inside this refactor, not as `hotfix/2.0.1`.

Choices this plan makes, accepted at approval:

1. **Config that is not the `servers` shape throws** (recommended, and the reading taken of "enforce"). A top-level
   server key (`signature_key`, `source`, `watermarks`, `watermarks_path_prefix`, `cache_path_prefix`, `defaults`,
   `presets`, `driver`, `group_cache_in_folders`, `max_image_size`) throws `InvalidArgumentException` naming the key
   and saying to move it into a `servers` entry. Reasoning: fact 5 shows such keys are silently ignored today, which
   leaves signing off with no error, and with `mergeConfigFrom` an old flat config always arrives beside the shipped
   `servers` list (fact 18), so this check is the upgrade error. Blast radius: every app with a published flat config fails on
   its first image request or `glide_url()` call until the config is migrated. The alternative, ignoring the keys, has
   no error but serves unsigned.
2. **An empty-string `signature_key` throws; `'0'` is a valid key** (recommended). Reasoning: fact 6. After the
   change the only test is `=== null`, so `'0'` signs and validates with the same object. `false` from `env()`
   coerces to `''` and therefore throws. Blast radius: an app with `GLIDE_KEY=` blank fails loudly where it served
   unsigned before.
3. **The controller takes `ServerResolverInterface` in its constructor** (recommended over calling `app()` inside
   `image()`). Reasoning: the dependency is explicit and a subclass that still passes the old arguments fails with a
   `TypeError` when the controller is built, not later. Blast radius: every controller subclass with its own
   constructor must change.
4. **The route stays in `boot()` with `loadRoutesFrom`, the Laravel convention** (recommended over registering it
   in a `booted()` callback so the app's routes come first). Reasoning: fact 14 only matters when `base_url` is
   `''`, the shipped value is `img`, and `v1.0.0` registered the route the same way from a provider that was not
   deferred (fact 16). Blast
   radius: an app that sets `base_url` to `''` has every GET route of its own shadowed by the image route once the
   provider is no longer deferred. The docs state this in Stage 8.
5. **ADR 0002, superseding ADR 0001, is written now** (chosen at approval over recording it as a follow-up or
   writing none). Reasoning: fact 13 shows an accepted ADR is reversed, and the reasons (the silent unsigned trap,
   the half-working `Signature` rebind) are otherwise lost.

## 4. Stages

Stages run in order. Each stage adds its own entry to `CHANGELOG.md` under `## [Unreleased]`, and rewrites any
existing unreleased entry that it makes untrue. Those entries describe flat-config compatibility,
`resolveServerByKey()`, and forgetting the `Server`, `UrlBuilder` and signature bindings.

### Stage 1 `tdd`: the image route is registered in an HTTP boot

- Remove `DeferrableProvider` and `provides()` from `PackageServiceProvider`.
- Outcome: a request to the image route reaches `glideinabox.image` when the application is booted through the HTTP
  kernel with the provider registered through `ProviderRepository`.
- Test evidence: new `tests/Feature/HttpBootRouteTest.php` boots a plain `Illuminate\Foundation\Application` that
  way and asserts the route is registered. Red first: it fails on `dev` (fact 1). `testServiceProvidesServer` in
  `tests/Feature/PackageServiceProviderTest.php` is removed with `provides()`.
- Changelog: an app's compiled `bootstrap/cache/services.php` still lists the provider as deferred until it is
  rebuilt (fact 17), so the upgrade step is `php artisan clear-compiled`.
- Depends on: none.

### Stage 2 `tdd`: an empty `signature_key` throws

- `ServerDefinition::fromArray()` rejects `''` with `InvalidArgumentException` naming the config path.
  `ServerDefinition::signature()` and the provider's validation binding (`PackageServiceProvider.php:78`) both
  test `=== null` in place of `empty()`.
- Outcome: `null` gives no signing; `''` and `false` throw; `'0'` signs and validates, for the default server and
  for any other.
- Test evidence: new cases in `tests/Unit/ServerDefinitionsTest.php`; `test_a_server_signs_only_when_it_has_a_signature_key`
  is updated, because it expects `AlwaysValidSignature` for an `empty` server today.
- Depends on: Stage 1.

### Stage 3 `tdd`: `servers` is the only config shape

- `src/config/glideinabox.php` ships `base_url`, the `imageController` comment and a `servers` list holding one
  server keyed `default` with today's values. The commented example block is removed.
- `PackageServiceProvider::register()` calls `mergeConfigFrom`.
- `ServerDefinitions::fromConfig()` drops the flat branch and throws on a top-level server key (Option 1).
- Outcome: an app with no published config serves from `/img` with one unsigned default server; a flat config
  throws naming the first offending key; the default server's cache prefix and URLs are unchanged.
- Test evidence: `tests/Unit/ServerDefinitionsTest.php` (flat cases replaced by the throw; the test in fact 5
  inverted, and `test_a_servers_url_builder_matches_the_single_server_builder` at `:136` reshaped), a feature test
  that an unpublished app's `base_url` is `img`, and `tests/TestCase.php`, `ImageResponseTest`,
  `PackageServiceProviderTest`, `ServerResolverTest` and `tests/Concerns/ConfiguresTwoServers.php` moved to the
  `servers` shape (fact 12).
- In `tests/Feature/PackageServiceProviderTest.php`, the test at `:92` drops its top-level `signature_key` line
  (`:94`) and the test at `:106` sets its key inside a `servers` entry (`:108`). Both stay until Stage 7 removes
  the bindings they pin.
- `tests/TestCase.php` also sets `glideinabox.base_url` to `''` in `defineEnvironment()`. The merged config makes
  it `img` when the provider boots, and the route prefix is read then, so setting it only in `setUp()` leaves every
  HTTP test on `img/{path}`.
- Depends on: Stage 2.

### Stage 4 `tdd`: the resolver returns one object per server

- New `src/Interfaces/SignatureFactoryInterface.php` with `forServer(ServerDefinition): SignatureInterface`, and a
  default implementation: `null` key gives `AlwaysValidSignature`, any other key gives Glide's `Signature`. Bound in
  the provider.
- New `src/Services/ImageServer.php`: holds one server's `ServerDefinition` and its signature, and gives the Glide
  `Server` (built on first use), the `GlideSignatureValidationService`, the `UrlBuilder` (built with
  `new UrlBuilder('/' . $baseUrl . '/', $signature)`, the same base URL string as today) and a new
  `FluentUrlBuilder` per call with the path closure and the URL
  closure set (`server=<key>` for a server other than the default).
- `ServerResolverInterface::resolve(?string $key = null): ImageServer` replaces `resolveServerByKey()`; `null` means
  the default server. The resolver memoises one `ImageServer` per key in an instance property. The resolver reads
  the cache disk only when a Glide `Server` is first built, not when the resolver itself is built (fact 19), so
  building a URL never needs the disk. The two callers of
  `resolveServerByKey()` (the `Server::class` binding and the controller) switch to `resolve($key)->glide()`.
- Outcome: one cache; the same signature object signs and validates; a rebound `SignatureFactoryInterface` applies
  to every server.
- Test evidence: `tests/Feature/ServerResolverTest.php` rewritten for `resolve()`: one `ImageServer` per key, the
  Glide `Server` not built until asked for, `urlBuilder()` works with a default disk that has no `getDriver()`
  while `glide()` throws the `LogicException`, a URL from `urlBuilder()` passes `signatureValidation()`, a custom
  factory bound in the container signs and validates both servers, two `fluentUrlBuilder()` calls return different
  instances, an unknown key throws `UnknownServerException`. The four cases of
  `test_a_servers_url_builder_matches_the_single_server_builder` move here as cases of `ImageServer::urlBuilder()`,
  so a signed and an unsigned URL under `base_url` `''` and `img` stay pinned against
  `UrlBuilderFactory::create()` output.
- Depends on: Stage 3.

### Stage 5 `tdd`: the controller serves every server through the resolver

- `GlideImageController::__construct(ServerResolverInterface $servers)`; the `$server` and `$signatureValidation`
  properties and the default-server branch are removed.
- Outcome: one path for every server. Unchanged: a missing or empty `server` means the default, an unknown or
  non-string `server` goes to the file-not-found callback or 404 before the signature is checked, and both callbacks
  behave as before. The Glide `Server` is asked for outside the `try` that catches `Exception` at
  `GlideImageController.php:71`, so a config error such as the `LogicException` for a disk without `getDriver()`
  still surfaces and is not turned into a 404.
- Test evidence: `tests/Feature/MultipleServersTest.php`, `tests/Controller/GlideImageControllerTest.php` and
  `tests/Feature/ImageResponseTest.php` pass unchanged in behaviour; new test that a custom
  `SignatureFactoryInterface` governs requests to the default server, which is the behaviour the removed
  `Signature` rebind covered; new test that the `LogicException` above reaches the caller.
- Depends on: Stage 4.

### Stage 6 `tdd`: `glide_url()` builds every URL through the resolver

- `glide_url($path, $server)` becomes `resolve($server)->fluentUrlBuilder()->setPath($path ?? '')`.
- Outcome: one path for every server; default-server URLs are byte-for-byte unchanged and carry no `server`
  parameter.
- Test evidence: `tests/Feature/GlideUrlServerTest.php` passes; new tests that two `glide_url()` calls return
  different instances that do not share parameters, that a custom `SignatureFactoryInterface` signs
  default-server URLs, and that `glide_url()` still returns a URL when the default disk has no `getDriver()`, as it
  does today.
- Depends on: Stage 5.

### Stage 7 `scaffold`: remove the default-only bindings and the methods they used

- Remove the `Server::class`, `Signature::class`, `GlideSignatureValidationService::class`, `UrlBuilder::class` and
  `FluentUrlBuilder::class` bindings and `defaultServer()` from the provider, `ServerDefinition::signature()` and
  `urlBuilder()`, and the tests that pin them (`testMakeFluentUrlBuilderBinding`,
  `test_with_a_servers_list_the_default_bindings_use_the_default_entrys_key`,
  `test_an_app_rebinding_signature_changes_how_the_default_server_validates`,
  `test_the_server_binding_is_the_default_server`, and the `signature()` and `urlBuilder()` cases in
  `ServerDefinitionsTest`). Tests that reach a server through `app(Server::class)` switch to the resolver.
- Proving check: `vendor/bin/phpunit` and `vendor/bin/phpstan analyse` both pass, and
  `grep -rnE "(Server|Signature|GlideSignatureValidationService|UrlBuilder|FluentUrlBuilder)::class|defaultServer\(" src/Providers`
  prints nothing, and `grep -rnE "function (signature|urlBuilder)\(" src/Support` prints nothing. Run on `dev`
  today, the first prints the five bindings and the second prints both methods. The first pattern also matches
  `ImageServer::class` and `AlwaysValidSignature::class`, so the provider must name neither; nothing in this plan
  needs it to.
- Changelog: the autowiring consequence recorded in section 3.
- Depends on: Stage 6.

### Stage 8 `scaffold`: documentation

- `README.md` and `docs/static-site/configuration.md`: the `servers` shape as the only shape, the upgrade steps from
  a flat config, the controller constructor, `SignatureFactoryInterface` as the way to customise signing, and
  removal of the "default server only" rebinding paragraphs. `AGENTS.md`: the Architecture, request flow and
  Testing notes sections rewritten to match.
  `CHANGELOG.md`: a last pass over the unreleased entries, plus the upgrade steps.
- Proving check, three parts, each of which prints lines on `dev` today:
  1. `grep -rnE "resolveServerByKey|DeferrableProvider|provides\(\)|Server::class|flat (keys|config)|rebind|the injected|builds its own|still signs URLs" README.md docs/static-site AGENTS.md`
     prints nothing, or only lines in an upgrade section that name the old shape in order to say it was removed.
  2. `sed -n '/## \[Unreleased\]/,/## 2.0.0/p' CHANGELOG.md | grep -nE "resolveServerByKey|forgetInstance|existing configs keep working"`
     prints nothing.
  3. Every PHP config example in `README.md` and `docs/static-site/` has a `servers` list and no top-level server
     key, confirmed by reading each fenced `php` block that contains `=>`. The upgrade steps describe the old flat
     shape in prose, with no fenced example of it.
  The new text must not use the words in part 1 for current behaviour: it says "bind your own
  `SignatureFactoryInterface`", not "rebind", names `ImageServer` without `::class`, and keeps "flat config" to the
  upgrade section.
  The grep patterns are the stale phrases found on `dev`; they do not prove the new text is right, so the
  post-implementation review by a fresh subagent also reads these four files against `src/`.
- Depends on: Stage 7.

### Stage 9 `scaffold`: ADR 0002

- `docs/adr/0002-one-resolution-path-per-server.md` from the template in `docs/adr/README.md`; ADR 0001's status
  line becomes `Superseded by 0002`, and the sentence in `AGENTS.md` that cites ADR 0001 for the reasons cites
  ADR 0002.
- Proving check: the new file has the five template headings (Status, Date, Context, Decision, Consequences),
  `grep -n "Superseded by 0002" docs/adr/0001-multiple-image-servers.md` prints one line, and
  `grep -n "adr/0002" AGENTS.md` prints one line.
- Depends on: Stage 8.

No step acts outside the local checkout. Tagging, merging into `main` and pushing are not part of this plan.

## 5. Out of scope

- The release itself: moving the changelog under `## 3.0.0`, merging `dev` into `main`, the tag and the push.
- The unsigned `server` query parameter and the 404-before-403 ordering for an unknown server (ADR 0001).
- Glide's own `Signature` (`md5`, `!==`). An app replaces it through `SignatureFactoryInterface`.
- Changes to `ampedweb/glide-url-helper`.
- `protected Request $request` at `src/Services/GlideSignatureValidationService.php:18`, which nothing assigns or
  reads. Reported as potentially dead; not removed.
- `Jenkinsfile`, and the `@todo` in `src/routes/web.php` about tests for the `imageController` override.

## 6. Acceptance criteria

1. `vendor/bin/phpunit` and `vendor/bin/phpstan analyse` (level 10, no baseline) pass.
2. `PackageServiceProvider` binds only `ServerDefinitions`, `SignatureFactoryInterface` and
   `ServerResolverInterface`, and is not deferred. Checked by Stage 7's grep and Stage 1's test.
3. The HTTP-boot test from Stage 1 passes.
4. A flat config throws an error that names the offending key; an empty `signature_key` throws.
5. `GlideImageController::image()` and `glide_url()` each contain no branch on whether a server is the default.
   Checked by `grep -rn "isDefault" src/Controller src/helpers.php` printing nothing.
6. A custom `SignatureFactoryInterface` bound in the container signs URLs and validates requests for every server.
7. Default-server URLs and cache paths are unchanged from `dev`. Checked by the parity cases in Stage 4 and the
   cache-prefix cases in `tests/Unit/ServerDefinitionsTest.php`.

## 7. Deviations and follow-up commits

Recorded after implementation.

- **Stage 3, test base class.** `tests/TestCase.php` sets `base_url` with
  `#[WithConfig('glideinabox.base_url', '', defer: false)]`, not in `defineEnvironment()`. Testbench runs
  `defineEnvironment()` after the `#[DefineEnvironment]` methods (`TestingFeature::run()` calls the attribute closure
  first), so setting `''` there overrode every test that needs `img`.
- **Stage 3, top-level check.** It refuses `server_key` and `is_default` as well as the ten settings Option 1 lists,
  because both are settings of a server entry.
- **Fact 14** was read, not run, when the plan was approved. A run has since confirmed it: with `base_url` `''`,
  `GET /hello` in an app matches `glideinabox.image`.
- **Follow-up commits**, made after the stages and not amended into them:
  - `test: bind the exception handler in the http boot test`. The Stage 1 test errored on a freshly purged Testbench
    skeleton.
  - `fix: validate a request against the path its url was signed with`. Found by the post-implementation review.
  - `fix: keep a signature factory or resolver the app bound first`. Found by the same review.
  - A documentation commit for the review's other findings.
