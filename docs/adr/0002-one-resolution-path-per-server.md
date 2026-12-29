# 0002. One resolution path per server, and a servers-only config

## Status

Superseded by 0003

## Date

2026-12-14

## Context

ADR 0001 added multiple image servers as a minor release, so it kept two things for compatibility. The flat config
still worked, as one server keyed `default`. And `PackageServiceProvider` still bound `Server`, `Signature`,
`GlideSignatureValidationService`, `UrlBuilder` and `FluentUrlBuilder`, each built from the default server, so the
constructor of `GlideImageController` did not change.

Review before release found four problems with that.

- **The bindings described one server.** The right `UrlBuilder` or validation service depends on the server, so one
  container binding of each could only mean the default. The controller and `glide_url()` each had two paths: the
  bindings for the default server, and `ServerDefinition` for the others.
- **A custom signature half worked.** An app could rebind `Signature` to change how the default server validated.
  URLs were still signed by Glide's own `Signature`, through `UrlBuilderFactory`, and other servers ignored the
  rebinding. An app with a different algorithm therefore produced URLs that its own default server refused.
- **Server settings outside the list were ignored.** Once a `servers` list existed, a `signature_key` left at the top
  level reached no server. The servers were then unsigned, with no error.
- **An empty key signed without checking.** `empty()` decided whether to validate, while Glide's factory signed for
  any key that was not `null`. A key of `''` or `'0'` gave URLs with a signature that nothing checked.

Separately, 2.0.0 made the provider deferred while it also registered the image route. A deferred provider is loaded
when one of its services is first resolved, which in a web request is after the URL has been matched, so the route
did not exist and images returned 404 unless routes were cached.

The options weighed:

- **Separate factories** for the validation service, the `UrlBuilder` and the `FluentUrlBuilder`, each with a cache
  per server key, beside `ServerResolver`. Rejected: every one of those objects comes from the same
  `ServerDefinition` and lives as long as the others, so this gives four caches and four bindings to keep in step.
- **One resolver that returns one object per server.** Chosen.
- **Keep the flat config** as a fallback. Rejected: the owner wanted one config shape, and refusing settings outside
  the list is what removes the unsigned trap above.
- **Keep throwing stand-ins** for the removed `UrlBuilder` and `FluentUrlBuilder` bindings, to turn silent misuse
  into an error. Rejected by the owner, to leave the provider with no binding it does not use.
- **Fix the route in a 2.0.1 hotfix.** Rejected by the owner in favour of fixing it in this release.

## Decision

This ADR supersedes ADR 0001. From ADR 0001 we keep the following unchanged: a server is selected by a `server` query
parameter that `glide_url()` adds after signing and the controller removes before validating; a missing or empty
parameter means the default server and an unknown one returns 404; servers are memoised in an instance property of
`ServerResolver`, not a static one; a server other than the default caches under `<cache_path_prefix>/<server_key>`;
and `server_key` is limited to letters, digits, `-` and `_`.

We will accept one config shape: `base_url` and `imageController` at the top level, and a `servers` list that holds
every other setting, with exactly one `is_default`. A server setting outside the list throws
`InvalidArgumentException` naming it. We will merge the package's own config under the app's, so the shipped
`servers` list is the single source of defaults.

We will resolve everything that belongs to a server through `ServerResolverInterface::resolve()`, which returns one
`ImageServer` per server key: the Glide `Server`, the signature validation service, the `UrlBuilder`, and a new
`FluentUrlBuilder` on each call. We will remove the five default-only bindings. `GlideImageController` takes the
resolver in its constructor, and it and `glide_url()` each have one path for every server.

We will build one `SignatureInterface` per server, through a `SignatureFactoryInterface` bound in the container, and
give that one object to both the `UrlBuilder` and the validation service.

We will treat `null` as the only `signature_key` that turns signing off. An empty string throws.

We will not defer the provider.

## Consequences

- This is a major release. A flat config throws until its server settings are moved into a `servers` entry, the
  controller's constructor changes, and the five bindings are gone.
- An app replaces signing for every server by binding one interface, and signing and validating cannot disagree,
  because they share one object.
- A setting in the wrong place, or a blank key, is an error at first use, not an unsigned server.
- An app that still resolves `UrlBuilder` or `FluentUrlBuilder` from the container gets no error. Laravel builds one
  with no base URL and no signature. The changelog and the upgrade notes say so.
- An app that has not published the config now serves images under `/img`, not the site root.
- The provider registers and boots on every request. Its bindings are closures, so the cost is the config merge and
  the routes file, and Laravel skips each when it is cached.
- Because the provider is no longer deferred, its route is registered before the app's own. With `base_url` set to
  `''` the image route matches every GET path and takes the app's routes over.
- An app's compiled `bootstrap/cache/services.php` keeps treating the provider as deferred until it is rebuilt, so
  upgrading needs `php artisan clear-compiled`.
- The `server` parameter is still unsigned. Servers that share a `signature_key` accept each other's signed URLs, and
  an unsigned server whose source overlaps a signed server's source exposes the shared files.
- A controller subclass that overrides `image()` without calling the parent still loses server selection.
- A future per-server route or per-server controller needs a new ADR that supersedes this one.
