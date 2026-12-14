# 0001. Multiple image servers selected by an unsigned query parameter

## Status

Superseded by 0002

## Date

2026-12-14

## Context

The package served every image from one Glide `Server`, built in `PackageServiceProvider` from flat
`glideinabox` config. Apps need different sources, cache prefixes, signing keys and presets for different kinds of
image, so the config must be able to define several servers and each request must reach the right one.

Version 2.0.0 is released, so installed apps have the flat config published. `GlideImageController` is the
documented extension point, and subclasses call `parent::__construct(Server $server, GlideSignatureValidationService
$signatureValidation)`.

The options weighed:

- **Select by route prefix**, one route per server with its own `base_url`. The prefix is part of the signed path,
  so a URL cannot be moved to another server. Rejected because it needs a route per server and changes URL
  shapes, where the request asked for selection by query parameter.
- **Select by a `server` query parameter included in the signature.** This needs the parameter in the builder's
  parameters before signing, which means a change to `ampedweb/glide-url-helper`. Rejected to keep the builder
  package unchanged.
- **Select by a `server` query parameter added after signing.** `FluentUrlBuilder` passes the signed URL to a URL
  closure, so `glide_url()` can append the parameter without the builder knowing. Chosen.

Glide's cache key is built from the path relative to the source plus the parameters, and leaves out the source root.
If two servers have the same `cache_path_prefix` on the shared cache disk, they therefore serve each other's cached
images.

## Decision

We will define servers in an optional `servers` list, each entry holding all of its own settings, with exactly one
`is_default`. Without the list, the flat config is one server keyed `default`. `base_url` and `imageController` stay
top-level, because there is one route.

We will select the server with a `server` query parameter, which `glide_url()` adds after signing and the
controller removes before validating the signature. A missing or empty parameter means the default server; an
unknown one returns 404.

We will build servers in `ServerResolver`, which memoises each one in an instance property, not a static one, because
each server holds the request it was built with. `Server::class` stays bound, to the default server, so the
controller's constructor is unchanged.

We will cache a server other than the default under `<cache_path_prefix>/<server_key>`, and limit `server_key` to
letters, digits, `-` and `_` so the key cannot leave the cache prefix.

## Consequences

- Existing flat configs, URLs and controller subclasses keep working, so the change ships as a minor release.
- The `server` parameter is unsigned. Servers that share a `signature_key` accept each other's signed URLs for the
  same path, and an unsigned server whose source overlaps a signed server's source exposes the shared files to any
  manipulation. The docs tell users to give each server its own key and keep unsigned sources apart.
- A server other than the default validates with a plain `GlideSignatureValidationService` built from its own key,
  so an app's rebound validation service or `Signature`, or one a controller subclass injects, applies to the default
  server only.
- The controller has two paths: the injected default server, and servers from the resolver. A subclass that
  overrides `image()` without calling the parent loses server selection.
- With `group_cache_in_folders` on, a default-server folder named like a server key shares cache folders with that
  server. No wrong image is served, but Glide's `deleteCache()` clears both.
- A future per-server route or per-server controller needs a new ADR that supersedes this one.
