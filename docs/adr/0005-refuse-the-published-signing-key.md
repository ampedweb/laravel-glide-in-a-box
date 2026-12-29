# 0005. Refuse the signing key this package published

## Status

Accepted

## Date

2026-12-29

## Context

From 0.1 to 1.0.0 the shipped config held a real `signature_key`, the same one in every release. 2.0.0 changed the shipped
value to `null`, but its documentation still showed that key as the example. Anyone can read it in the repository's history,
so for an app that kept it, anyone can sign a URL and the app serves it. Nothing in the app shows this: its URLs carry a
signature, and changing one gives a 403.

An app upgrading to 3.0.0 has to move its settings into the `servers` list, and would carry the key along.

The options were:

- **Say so in the upgrade guide only.** Rejected: an app whose owner misses the note stays open, and looks signed.
- **Log a warning and carry on.** Rejected: the image is still served to whoever forged the URL, and a warning on every
  request is easy to filter out.
- **Treat the key as `null`, which is signing off.** Rejected: it is honest about the protection, but it opens the app
  further without asking.
- **Refuse the key.** Chosen.

## Decision

We will throw `InvalidArgumentException` when a server's `signature_key` is the published key. The message names the config
path and says to replace the key, and does not repeat it. The package holds only the key's SHA-256 hash.

## Consequences

- An affected app serves no images after the upgrade until its key is replaced. This is deliberate: it is found while
  upgrading, and not after someone has used it.
- URLs signed with the old key stop working, including stored ones, in emails or cached pages for example.
- An app that signs through its own `SignatureFactoryInterface` with a key it reads elsewhere is not checked.
- The shipped config and the documentation must never hold a usable key again. An example uses `env()` or `null`.
