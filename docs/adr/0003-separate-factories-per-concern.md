# 0003. Separate factories in place of one resolver per server

## Status

Accepted

## Date

2026-12-29

## Context

ADR 0002 resolved everything that belongs to a server through `ServerResolverInterface::resolve()`, which returned one
`ImageServer` holding the Glide `Server`, the signature validation service, the `UrlBuilder` and the
`FluentUrlBuilder`. It rejected separate factories because each would need a cache per server key, which gave "four
caches and four bindings to keep in step".

In use, that object joined two concerns that share only a server's settings. Serving an image needs a Glide `Server`
and a cache disk. Building a URL needs neither. `ImageServer` had to be given both, and it built each part lazily so
that `glide_url()` did not touch the disk. The code that builds a Glide `Server` was private to the resolver, so it
could be tested only through it.

The options weighed:

- **Keep the resolver** from ADR 0002. Rejected: the owner wanted each concern in a class of its own.
- **Separate factories with a cache per server key**, as ADR 0002 described them. Rejected for the reason given there.
- **Separate factories with no cache.** Chosen. The objects are built when they are needed, so there are no caches to
  keep in step.

## Decision

This ADR supersedes ADR 0002. From ADR 0002 we keep the following unchanged: the servers-only config shape and its
errors, the package's config merged under the app's, the `server` query parameter added after signing, the cache path
of a server other than the default, `null` as the only `signature_key` that turns signing off, no container binding
for a Glide class, and a provider that is not deferred.

We will remove `ServerResolverInterface`, `ServerResolver` and `ImageServer`, and build each object from its
`ServerDefinition` in a factory of its own:

- `ServerDefinitions::fromServerKey()` finds the definition. A `null` or empty key gives the default server.
- `ServerFactoryInterface` builds the Glide `Server`.
- `FluentUrlBuilderFactory` builds what `glide_url()` returns.
- `SignatureFactoryInterface` gives the signature, both to `FluentUrlBuilderFactory` and to the controller.

`GlideImageController` takes `ServerDefinitions`, `ServerFactoryInterface` and `SignatureFactoryInterface`. An app
replaces how servers are built or how URLs are signed by binding the matching interface, and a binding made before the
provider registers is kept.

## Consequences

- Each factory can be tested and replaced without the others, and `FluentUrlBuilderFactory` has no cache disk to avoid.
- A Glide `Server` is built on every call, not once per server. A request for an image builds one.
- Signing and validating no longer share one signature object. Each asks `SignatureFactoryInterface` for its own, so an
  app's implementation must give signatures that agree with each other for the same `ServerDefinition`.
- `ServerFactory` takes the cache disk in its constructor, so an unusable default disk fails when the controller is
  built, even for a request that would have ended in a 403 or 404.
- No single object gives everything for one server. Code that needs several parts asks several factories.
- An empty key passed to `glide_url()` gives the default server. The resolver threw `UnknownServerException` for it.
