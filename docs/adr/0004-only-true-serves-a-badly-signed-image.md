# 0004. Only `true` from the signature-failed callback serves a badly signed image

## Status

Accepted

## Date

2026-12-29

## Context

An app can give `GlideImageController` a callback for requests whose signature is wrong. Since the callback was added in
0.6.0, the controller ignored what it returned. A callback had to throw or abort to stop the image. Until
2.0.0, one that returned anything at all served it. 2.0.0 gave `validate()` the return type `Closure|bool`, so one that
returned `false` still served the image, and one that returned a response or nothing caused a `TypeError`, so a 500. No
decision record gave a reason for this, and no page of the documentation described it.

The file-not-found callback works the other way: what it returns is the response. An app that expected the same here got
an error, and one that returned `false` to mean "no" served the image.

The options were:

- **Keep the behaviour and document it.** Rejected: a mistake in a callback serves an image that signing was meant to
  protect, and nothing shows it.
- **Never serve the image after a failed check.** The strictest rule. Rejected: an app can have a reason to let a request
  through, such as a signed-in administrator. Without the callback it would have to bind its own
  `SignatureFactoryInterface`, which replaces signing for every server, to make one exception.
- **Serve the image only when the callback says so.** Chosen.

## Decision

We will serve the image after a failed signature check only when the callback returns `true` itself, not a value that PHP
treats as true. A Symfony `Response` from the callback is sent in place of the image. Anything else, including `false` and
nothing, aborts with 403.

`GlideSignatureValidationService::validate()` and `SignatureValidationServiceInterface::validate()` return
`Response|true` to state this in their type.

## Consequences

- A mistake in a callback blocks the image. The app's owner sees a 403 and not a silent leak.
- A callback can redirect, or answer with its own error page, without throwing.
- A callback that returned `false` or a truthy value and relied on the image being served must return `true`.
- A class outside the package that overrides or implements `validate()` with the type `Closure|bool` is a fatal error until
  it is changed. This is why the change waits for a major version.
- Any later way of answering a failed check must keep the same default: with no clear yes, the image is not served.
