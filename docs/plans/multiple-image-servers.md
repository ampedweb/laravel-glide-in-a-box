# Plan: Multiple image servers

Branch: `feature/multiple-image-servers`, created from `dev` before the first change (AGENTS.md, "Branching and
releases"). Release impact: additive, so it ships as a minor release (2.1.0); entries go under `## [Unreleased]`.

## 1. Goal

Let `glideinabox` config define several keyed Glide servers, one marked default, and serve each request from the
server named by an optional `server` query parameter (absent means the default), resolved through a memoising
`ServerResolverInterface::resolveServerByKey(string $key): League\Glide\Server`, with `server` excluded from
signature validation.

Decisions already taken with the user:

- Selection is by the `server` query parameter. `glide_url()` omits it for the default server. `base_url` stays a
  single top-level key, because there is one route.
- With no `servers` key, the existing flat keys form one server keyed `default`, so installed 2.0.0 configs keep
  working unchanged.
- A non-default server caches under `<cache_path_prefix>/<server_key>`. The default server keeps
  `<cache_path_prefix>` exactly, so existing caches stay valid.
- Built servers are memoised in a private array on the container-singleton resolver, not in a `static` property.

Approval (2026-12-14):

- Approved with option A (section 3).
- When `servers` is present, top-level server keys (`signature_key`, `source`, `watermarks`, `presets`, `driver` and
  the rest) are ignored, not inherited. Only `base_url` and `imageController` stay top-level.
- Write the ADR now, in stage 5.
- Commit choice: one commit per stage. This covers the initial implementation of each stage only. Follow-up work
  (review feedback, refactors, fixes) goes in ordinary follow-up commits, never an amend that keeps a stage at one
  commit.
- Parallel: not applicable. Every stage depends on the one before it.

## 2. Verified

All quotes are from the repo at `dev` (`a88428d`) or from its installed vendor code.

V1. One `Server` singleton, built from flat config. `src/Providers/PackageServiceProvider.php`:

```php
$this->app->singleton(
    Server::class,
    function (Application $app) {
        $sourceFileSystem = new LeagueFilesSystem(
            new LocalFilesystemAdapter(GlideConfig::sourcePath())
        );
        ...
            'cache' => $this->cacheFilesystem($app->make(Filesystem::class)),
            'cache_path_prefix' => config('glideinabox.cache_path_prefix', '.cache'),
```

V2. Signing is a single key for both sides. Same file:

```php
$signature = empty(GlideConfig::signatureKey()) ? new AlwaysValidSignature : $this->app->make(Signature::class);
...
return UrlBuilderFactory::create(
    '/' . GlideConfig::baseUrl() . '/',
    GlideConfig::signatureKey()
);
```

V3. `provides()` lists `Server::class, FluentUrlBuilder::class, UrlBuilder::class, Signature::class,
GlideSignatureValidationService::class` (same file), and the provider is a `DeferrableProvider`.

V4. The controller takes one server and one validation service, and passes every string-keyed query parameter to
both validation and Glide. `src/Controller/GlideImageController.php:24`, `:44`, `:47`, `:50`:

```php
public function __construct(Server $server, GlideSignatureValidationService $signatureValidation)
...
$params = array_filter(request()->query->all(), 'is_string', ARRAY_FILTER_USE_KEY);
...
$this->signatureValidation->validate($path, $params, $this->signatureFailedCallback);
...
return $this->server->getImageResponse($path, $params);
```

Any exception from `getImageResponse` goes to the file-not-found callback or `abort(404)` (`:51-58`).

V5. One route, one prefix, read at boot. `src/routes/web.php`:

```php
Route::prefix(GlideConfig::baseUrl())->group(function () {
    Route::get('{path}', [config('glideinabox.imageController', GlideImageController::class), 'image'])
```

V6. Glide signs every parameter except `s`. `vendor/league/glide/src/Signatures/Signature.php`:

```php
unset($params['s']);
ksort($params);
return md5($this->signKey . ':' . ltrim($path, '/') . '?' . http_build_query($params));
```

V7. Glide's cache key hashes every parameter except `s` and `p`, uses the path relative to the source (not the
source root), and prefixes `cachePathPrefix`. `vendor/league/glide/src/Server.php:383-400`:

```php
$params = $this->getAllParams($params);
unset($params['s'], $params['p']);
ksort($params);
$cachedPath = hash('xxh3', $sourcePath . '?' . http_build_query($params));
...
if ($this->cachePathPrefix) {
    $cachedPath = $this->cachePathPrefix . '/' . $this->removeFilesystemIdentifier($cachedPath);
}
```

So two servers on the default disk with the same prefix share cache entries for the same relative path.

V7b. Glide already drops any parameter that is not an API key before hashing or manipulating, so `server` never
reaches the cache key or the image API. `vendor/league/glide/src/Server.php:533`:

```php
return array_filter(array_merge($all, $params), fn($key) => in_array($key, $this->api->getApiParams(), true), ARRAY_FILTER_USE_KEY);
```

Stripping `server` is needed only for signature validation (V6).

V8. The fluent builder signs before it calls the URL closure, so the helper can append `server` after signing
without changing `ampedweb/glide-url-helper`. `vendor/ampedweb/glide-url-helper/src/FluentUrlBuilder.php:137-142`:

```php
$url = $this->urlBuilder->getUrl($path, $params);
$urlClosure = $this->urlClosure;
if ($urlClosure instanceof Closure) {
    return $this->closureResultToString($urlClosure($url));
```

V9. The helper resolves one builder from the container. `src/helpers.php`:

```php
function glide_url($path = null)
...
$fluentUrlBuilder = app(FluentUrlBuilder::class);
```

V10. Config coercion and its error messages live in `src/Support/GlideConfig.php`:

```php
if (is_scalar($value)) {
    return (string) $value;
}
throw new InvalidArgumentException(sprintf(
    'Config value glideinabox.%s must be a string, %s given.',
```

`tests/Unit/GlideConfigTest.php:54` asserts the message contains `glideinabox.base_url`.

V11. Each `Server` captures the current request: `'response' => $app->make(ResponseFactory::class, ['request' =>
app('request')])` (`PackageServiceProvider.php`). A `static` cache survives a new application instance, which is why
the memo is per instance.

V12. `v2.0.0` is tagged (`git tag`), so published flat configs exist in the field.

V14. Every server needs the top-level `base_url`. The controller prefixes it
(`GlideImageController.php:39-41`: `$path = '/' . $pathPrefix . '/' . $path;`). Glide strips it only when its own
`baseUrl` matches (`Server.php:178-182`: `$baseUrl = $this->baseUrl . '/'; if (substr($path, 0, strlen($baseUrl))
=== $baseUrl)`). The provider passes it today (`'base_url' => config('glideinabox.base_url', 'img'),`).

V15. Glide's `UrlBuilder` adds `?` only when there are parameters (`vendor/league/glide/src/Urls/UrlBuilder.php`:
`if (count($params)) { $url .= '?' . http_build_query($params); }`). An unsigned URL with no manipulations is a bare
path.

V16. `tests/Feature/PackageServiceProviderTest.php:73-86` asserts `provides()` equals exactly the five current
bindings (`assertEqualsCanonicalizing`).

V13. Test base: `tests/TestCase.php` loads `src/config/glideinabox.php` and sets `$config['base_url'] = '';`.
`tests/ImageTestCase.php` copies `tests/fixtures/cat.png` onto the `public` disk.

## 3. Options

Options 1-4 were decided with the user (section 1). The remaining design choices:

**Option A (recommended): keep the controller's two-argument constructor; resolve non-default servers inside
`image()`.**
`Server::class` and `GlideSignatureValidationService::class` stay bound, now to the default server's instances.
`image()` reads `server`, and for an absent or default key uses the injected `$this->server` and
`$this->signatureValidation` exactly as today. For any other key it gets the server from
`ServerResolverInterface` and builds a `GlideSignatureValidationService` from that server's signature.
Blast radius:
- `GlideImageController::image()`. A subclass that overrides `image()` without calling the parent loses server
  selection.
- The provider's bindings and `provides()`.
- `glide_url()` gains an optional second parameter.
- The published config gains an optional `servers` key.

- A request with an unknown `server` value now returns 404 even with flat config. Today Glide ignores the
  parameter and serves the image (V7b).
- If an app rebinds `Server::class`, its instance and `resolveServerByKey(<default key>)` diverge. The controller
  keeps using the injected one for default requests.

No existing call breaks.

This is a deliberate deviation from "replace the Server singleton with the resolver". The provider's
server-building code moves into the resolver, but `Server::class` stays bound, as a thin binding that returns the
resolver's default server.
Reasoning: subclasses are the documented extension point (AGENTS.md, Architecture step 1: "Users extend that
controller rather than replace it"), and a subclass that overrides `__construct` calls `parent::__construct($server, $validation)` (V4).
Changing the constructor breaks those subclasses and turns 2.1.0 into 3.0.0, which contradicts the compatibility
decision.

**Option B: inject `ServerResolverInterface` into the controller constructor in place of `Server`.**
Blast radius: breaking change to `GlideImageController::__construct` and to any app injecting `Server`.
Cleaner single code path, but requires 3.0.0.

### Design under option A

New types (all under `AmpedWeb\GlideInABox`):

- `Support\ServerDefinition` (final, readonly): one server's validated settings. It holds `key`, `isDefault`,
  `signatureKey`, `source`, `watermarks`, `watermarksPathPrefix`, `cachePathPrefix`, `maxImageSize`, `presets`,
  `defaults`, `driver` and `groupCacheInFolders`. `fromArray(array $config, string $configPath)` coerces
  `signature_key`, `source` and `watermarks` with the rules in V10. `max_image_size`, `presets`, `defaults`,
  `driver`, `group_cache_in_folders` and `watermarks_path_prefix` pass through unchecked, as
  they do today, so no 2.0.0 config starts failing, and the error names `$configPath` (`glideinabox` for flat config, so existing messages are
  unchanged; `glideinabox.servers.<index>` for a list entry). It has these behaviours:
  - `cachePathPrefix()` returns the default server's prefix exactly as configured, including `null`, as today. For
    a non-default server it returns `<prefix>/<key>`, or `<key>` when the prefix is null or empty. The prefix is
    coerced with the V10 rules, so an array prefix throws, naming its config path. It would be a `TypeError` inside
    Glide today.
  - `signature(): SignatureInterface` returns `AlwaysValidSignature` when the key is empty, `Signature` otherwise.
  - `urlBuilder(string $baseUrl): UrlBuilder`.
- `Support\ServerDefinitions`: the loaded set. `fromConfig(array $glideinabox)` reads `servers` when present,
  otherwise one `default` server from the flat keys. It rejects these with `InvalidArgumentException`:
  - a non-list `servers`;
  - a `server_key` that is missing, or not matching `[A-Za-z0-9_-]+`, because the key becomes a cache path segment
    and `../` must not escape the prefix;
  - duplicate keys;
  - anything other than exactly one `is_default => true`.

  It exposes `get(string $key): ServerDefinition`, which throws `Exceptions\UnknownServerException`, plus
  `default(): ServerDefinition`.
- `Interfaces\ServerResolverInterface` with `resolveServerByKey(string $key): Server`, as specified.
- `Services\ServerResolver`: builds a Glide `Server` from a `ServerDefinition` plus the top-level
  `GlideConfig::baseUrl()` (V14), using the code moved out of the provider (V1), with a `private array` memo keyed
  by server key.
- `Exceptions\UnknownServerException` (extends `InvalidArgumentException`).

Provider: bind `ServerDefinitions` (singleton, built from `config('glideinabox')` at resolve time) and
`ServerResolverInterface` to `ServerResolver` (singleton). Re-point `Server::class` to
`resolveServerByKey(default key)`. Re-point `GlideSignatureValidationService` and `UrlBuilder` to the default
definition. The default validation service keeps today's logic: `AlwaysValidSignature` for an empty key, otherwise
`$app->make(Signature::class)`, so an app's rebinding of `Signature::class` still applies. `Signature::class` stays
`new Signature(<default key> ?? '')`, because `AlwaysValidSignature` is not a `Signature`. `urlBuilder()`
reproduces today's base `'/' . GlideConfig::baseUrl() . '/'` exactly, including `'//'` for an empty `base_url`
(V2), so signed paths match what the controller validates. Add the new bindings to `provides()`. `base_url` and `imageController` stay top-level. A
`base_url` inside a server entry is ignored, and the docs say so.

Request: `image()` gets `ServerDefinitions` and `ServerResolverInterface` from the container (`app()`), because the
constructor is unchanged (option A). It needs the definitions because the signature comes from the definition, not
from the `Server`. `image()` removes `server` from `$params` before validation (V6). Glide ignores it anyway (V7b). An absent
or empty `server` means the default server. An unknown key, or a non-string `server` (`?server[]=x`), is handled
like a missing file: file-not-found callback if set, otherwise 404. The server must be known before its signature
can be checked, so this happens before validation: `?server=nope` gives 404, not 403, on a signed install.

Helper: `glide_url($path = null, ?string $server = null)`. With `null` or the default key, it returns today's
builder. With another key, it returns a `FluentUrlBuilder` over that definition's `urlBuilder(GlideConfig::baseUrl())`
(signed with that server's key), and its URL closure appends `server=<key>` after signing (V8), with `?` or `&`
chosen by whether the URL already has a query (V15). An unknown key throws `UnknownServerException` at the call
site. The non-default builder is built directly, not through the container's `FluentUrlBuilder::class` binding,
so an app's rebinding of that class applies only to the default server. A caller that replaces the URL closure
with `setUrlClosure()` drops `server=`. Both limits are documented.

**ADR:** this decision meets AGENTS.md criteria. It changes the published config shape and the request flow, two
selection approaches were weighed, and it accepts a known trade-off: `server` is unsigned, so servers that share a
signing key can be swapped. A second trade-off: an unsigned non-default server whose source overlaps a signed
server's source lets anyone run any manipulation on those files. The docs and the ADR state both. The approval
form offers the ADR.

## 4. Stages

All stages run in order, one commit per stage. Each stage ends with
`mise exec -- vendor/bin/phpunit` and `mise exec -- vendor/bin/phpstan analyse` passing.

### Stage 1 `tdd`: server definitions from config

Depends on: none.
Files: `src/Support/ServerDefinition.php`, `src/Support/ServerDefinitions.php`,
`src/Exceptions/UnknownServerException.php`, `src/Support/GlideConfig.php` (expose its coercion to
`ServerDefinition` without changing its messages), `tests/Unit/ServerDefinitionsTest.php`.
Expected outcome: config arrays turn into validated definitions. Nothing is wired yet.
Test evidence (each pins a named behaviour):
- Flat config gives one definition keyed `default`, marked default, with the same values the provider reads today.
- A `servers` list gives one definition per entry; `get('otherserver')` returns the right one, and `default()`
  returns the `is_default` entry.
- Zero defaults, two defaults, duplicate keys, a missing key, or a key `../x` each throw
  `InvalidArgumentException` naming the offending path.
- `get('nope')` throws `UnknownServerException`.
- With `servers` present, a top-level `presets` or `signature_key` does not reach any definition.
- `cachePathPrefix()` is `.cache` for the default and `.cache/otherserver` for another.
- `signature()` is `AlwaysValidSignature` for a null key and `Signature` for a set key.
- An array `signature_key` in a list entry throws, naming `glideinabox.servers.0.signature_key`.
- The existing `GlideConfigTest` still passes unchanged.

### Stage 2 `tdd`: resolver and provider wiring

Depends on: Stage 1.
Files: `src/Interfaces/ServerResolverInterface.php`, `src/Services/ServerResolver.php`,
`src/Providers/PackageServiceProvider.php`, `tests/Feature/ServerResolverTest.php`,
`tests/Feature/PackageServiceProviderTest.php`.
Expected outcome: servers are built per key and memoised, and `Server::class` is the default server.
Test evidence:
- `resolveServerByKey('otherserver')` returns a `Server` whose source reads the other root, whose cache prefix is
  `.cache/otherserver`, and whose max image size is that entry's.
- Two calls with one key return the same instance (`assertSame`).
- Two keys return different instances.
- An unknown key throws `UnknownServerException`.
- `app(Server::class)` is the same instance as `resolveServerByKey(<default key>)`.
- `testServiceProvidesServer` is updated to the new `provides()` list (V16): the five existing bindings plus
  `ServerResolverInterface` and `ServerDefinitions`.
- The existing watermark test passes unchanged (flat config path).

### Stage 3 `tdd`: request selects its server

Depends on: Stage 2.
Files: `src/Controller/GlideImageController.php`, `tests/Feature/MultipleServersTest.php`, and fixture setup in
the test (a second source root holding an image only it has).
Expected outcome: `?server=` picks the server and is excluded from signing.
Test evidence (red steps first; regression checks marked):
- A file that exists only in the other server's source returns 200 with `?server=otherserver`. Regression: it gives 404
  without the parameter.
- With signing on for the other server, a URL signed without `server` and with `server` appended validates.
  Regression: changing a signed parameter still gives 403.
- `?server=nope` and `?server[]=x` give 404 and call the file-not-found callback when set. `?server=nope` gives
  404, not 403, with signing on.
- With `base_url` set to `img` (set up as `BaseUrlPrefixTest` does), the other server serves its image under
  `/img/...` (V14).
- With signing on, `?server=` (empty) appended to a valid signed URL serves from the default server. Today it gets
  403, because `server` enters the signature.
- Regression: requests without `server` behave as today (existing `ImageResponseTest` and `GlideImageControllerTest` pass
  unchanged).
- Cache files for the other server are written under `.cache/otherserver/`, and a file with the same relative path
  in both sources returns each server's own image (no shared cache entry, V7).

### Stage 4 `tdd`: `glide_url()` targets a server

Depends on: Stage 3 (its round-trip tests need the controller).
Files: `src/helpers.php`, `tests/Feature/GlideUrlServerTest.php`.
Expected outcome: `glide_url($path, 'otherserver')` produces a URL that the controller serves from that server.
Test evidence:
- The URL query contains `server=otherserver`, and `s` matches a signature computed without `server`.
- `glide_url($path, '<default key>')` contains no `server` parameter. The red step is PHPStan's `arguments.count`,
  because PHP ignores the extra argument at runtime. Regression: `glide_url($path)` is unchanged.
- The `s` of a non-default URL validates in the controller with `base_url` both `''` and `img`.
- An unknown key throws `UnknownServerException`.
- With signing off and no manipulations, the URL is `<path>?server=otherserver` (V15).
- A round trip with `->preset('small')` and with `->custom(['w' => 20])` returns 200 from the other source, with
  signing on and with signing off.

### Stage 5 `scaffold`: config example and documentation

Depends on: Stage 4.
Files: `src/config/glideinabox.php` (a commented `servers` example; the active shape stays flat),
`README.md` (a multiple-servers section, including the shared-key trade-off and the ignored per-server `base_url`),
`docs/static-site/configuration.md` (the same section), `CHANGELOG.md` (`### Added` under `[Unreleased]`),
`AGENTS.md` (Architecture: request flow step 2-3, bindings, `ServerDefinitions` reads).
If the ADR is chosen, it is added here as `docs/adr/<next number>-multiple-image-servers.md` per
`docs/adr/README.md`.
Proving check: `mise exec -- php -l src/config/glideinabox.php` reports no syntax errors. The commented `servers`
example, copied verbatim into a scratch script, loads through `ServerDefinitions::fromConfig()` without an
exception, because the comment is otherwise never parsed. The full
`vendor/bin/phpunit` (which loads that config in `tests/TestCase.php`, V13) and `vendor/bin/phpstan analyse`
pass. `grep -n "server=" README.md docs/static-site/configuration.md` finds the new section in both.

No step acts outside the local checkout. Nothing is pushed.

## 5. Out of scope

- A per-server `base_url` or a route per server. A per-server image controller.
- Any change to `ampedweb/glide-url-helper`.
- Signing the `server` parameter.
- Deleting `GlideConfig::signatureKey()`, `sourcePath()` and `watermarks()` if they become unused. They are
  reported as potentially dead with evidence, and deleting them needs the user's say-so.
- The existing request capture in long-running workers (V11): servers are still built with the request present at
  first resolve, as today.
- `Server::deleteCache()` across servers. With `group_cache_in_folders` on, a default-server source folder named
  like a server key shares a cache folder with that server's images. The hashes differ, so no wrong image is
  served, but `deleteCache()` removes the whole folder. The package never calls `deleteCache()`. This is documented
  as a known limit.
- Avoiding the build of the default server on requests for another server. The controller constructor still
  receives it (V4). This is a small cost, and nothing breaks.
- Fixing stale docs noted in AGENTS.md beyond the sections this change touches.

## 6. Acceptance criteria

- An unchanged 2.0.0 flat config serves images exactly as before, except that an unknown `server` value now gives
  404. URLs from `glide_url($path)` are byte-identical
  to 2.0.0's.
- With a `servers` list, `glide_url('x.png', 'otherserver')->preset('small')` serves `x.png` from that server's
  source, signed with that server's key when it has one.
- `server` never enters signature validation.
- Non-default servers work with a non-empty `base_url`.
- Two servers with the same `cache_path_prefix` never serve each other's cached images.
- Invalid server config fails with an `InvalidArgumentException` naming the offending config path.
- PHPUnit and PHPStan level 10 pass on the branch.
