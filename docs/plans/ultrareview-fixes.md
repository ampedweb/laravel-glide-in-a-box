# Fix the ultrareview findings

## Goal

Fix the five minor findings of the review of all 3.0.0 changes, before 3.0.0 is released.

Branch: `feature/ultrareview-fixes`, from `dev`.

## Verified

Each finding was reproduced in a scratch copy of `dev` (287cfde).

1. **Log lines can be forged.** `src/Exceptions/UnknownServerException.php`: `sprintf("No image server is configured
   with the server_key '%s'.", $key)`. With the documented callback, which calls `report($e)`, a request with a line
   break in `server` wrote a line starting `[2026-12-30 00:00:00] production.ERROR: forged entry` to the log, and a
   5,000 character `server` added 22,574 bytes. The same forging works through the image path, in the message of Glide's
   own `FileNotFoundException`, so this fix closes the package's part only.
2. **`server` is a reserved parameter name, and nothing says so.** `src/Controller/GlideImageController.php`:
   `unset($params['server']);`. With signing on, `custom(['w' => 9, 'server' => 'eu'])` gives 404, and `'server' =>
   'default'` gives 403. With signing off, `eu` gives 404. On `v2.0.0` all of these gave the image.
   `docs/static-site/configuration.md` recommends an unknown parameter as a way to renew an image: `A parameter Glide
   does not know does that and leaves the image as it is`.
3. **The signature check can read fewer values than the image is made from.** `src/Controller/GlideImageController.php`:
   the comment says `Past max_input_vars this warns, which Laravel turns into an exception.`, but the next line is
   `@parse_str(`, and `@` hides the warning: nothing is thrown and the first 1,000 values are kept. `asSent()` then
   returns `array_replace($params, array_intersect_key($sent, $params))`. If the server did not cap the query as well, a
   URL signed for `w=9` with 1,000 unnamed values and `&w=30` added gives the 30 pixel image. This was shown with a
   `Request` built by hand. The reviewer read the sources: PHP (`main/php_variables.c`: `if (++count > max_input_vars)`)
   and Swoole (`SAPI.h`) cap the query, and RoadRunner uses PHP's `parse_str`. No server that does not cap it was found,
   so this is hardening and not a known hole.
4. **Two servers can share a cache folder and serve each other's images.** `cachePathPrefix()` in
   `src/Support/ServerDefinition.php` gives the default server's prefix as it is, and `$prefix . '/' .
   $this->key->value` for any other. With a default prefix of `.cache/otherserver` beside a server `otherserver` on
   `.cache`, a request for the second gave the first's image, on any disk. The docs say `do not give the default server
   a prefix of the form`, but nothing enforces it. Keys that differ only in case, `Thumbs` and `thumbs`, give one folder
   on a disk that ignores case, as macOS and Windows disks do by default.
5. **A key ending in a line break is accepted.** `src/Support/ServerKey.php`: `preg_match('/^[A-Za-z0-9_-]+$/',
   $value)`. `$` also matches before a final line break.

## Options

1. **Fix all five; for finding 2, document the reserved name. Recommended.** Blast radius: a config now throws when two
   servers have the same cache folder, also when the folders differ only in case or both have the same `source`, or when
   a key ends in a line break. A request with more values than `max_input_vars` is checked as the app's middleware left
   it. No release has had several servers. Reasoning: each fix is a few lines, and refusing a config after 3.0.0 would
   be a breaking change.
2. As 1, and `glide_url()` throws when its parameters hold `server`. Blast radius: one more exception when a URL is
   built. It finds the mistake earlier, but it is more code for a rare case, and it cannot find URLs that are already
   stored.
3. Fix only 4 and 5, which are the ones that would be breaking later, and leave the rest for 3.0.1.

## Choices made at approval

Option 1. One commit per stage, in order. These cover each stage's first implementation; later fixes are new commits.

## Stages

### Stage 1 `tdd`: refuse servers that share a cache folder, and a key that ends in a line break

Depends on: none.

- `src/Support/ServerKey.php`: the pattern takes the `D` modifier.
- `src/Support/ServerDefinitions.php`: two servers whose `cachePathPrefix()` is the same folder are refused. The message
  names the config path and both servers. The folders are compared after Flysystem's own path clean-up
  (`WhitespacePathNormalizer`) and in lower case (`mb_strtolower()`). The checks for equal keys and for exactly one
  default come first, because their messages say more.
- A prefix that clean-up refuses, such as `../x`, leaves its server out of the comparison. Such a server gives no images
  today, but the others do and `glide_url()` works, so the check must not throw for it.
- Red tests in `tests/Unit/ServerDefinitionsTest.php`: `"files\n"` throws; a default prefix of `.cache/otherserver`, and
  of `.cache/./otherserver/`, beside `otherserver` on `.cache` throws; `Thumbs` and `thumbs`, neither the default,
  throw. Guard: a default server on `.cache` beside others on `.cache` is accepted, also with a default `Thumbs` beside
  `thumbs`; a server with the prefix `../x` beside a normal one is accepted; `null` and empty prefixes are accepted.

### Stage 2 `tdd`: make the unknown server message safe to log

Depends on: none.

- `src/Exceptions/UnknownServerException.php`: the key is written with its control characters escaped, and cut to a
  fixed length.
- Red tests: `tests/Unit/UnknownServerExceptionTest.php` (new): no line break in the message for a key that has one; a
  short message for a 5,000 character key. Guard: an ordinary key is named in full.
  `tests/Feature/MultipleServersTest.php`: with the documented `report($e)` callback, a forged line does not start a
  line of the written log.

### Stage 3 `tdd`: check the values the image is made from when the query was cut short

Depends on: none.

- `src/Controller/GlideImageController.php`: when the query string holds more values than `max_input_vars`, counting
  every separator in `arg_separator.input`, `asSent()` returns `$params`, so the signature is checked against what makes
  the image. The comment says why.
- Red test in `tests/Feature/SignedQueryTest.php`, with a `Request` built by hand because `$this->get()` is capped: a
  signed URL with 1,000 unnamed values and a second `w` gives 403. Guard: the same URL with no second `w` gives the
  signed image.

### Stage 4 `scaffold`: documentation

Depends on: 1, 2, 3.

- `README.md` and `docs/static-site/configuration.md`, the same text in both: in "Multiple image servers", that two
  servers with one cache folder are refused, keeping the explanation and the `.cache/avatars` example so that a reader
  can tell which value to change, and that `server` is the package's own parameter, so an app must not add one of its
  own; in "Upgrading from 2.x", that a URL with an app's own `server`, signed or not, must be created again without it.
  `configuration.md`'s cache section excepts `server` from the advice on unknown parameters.
- `src/config/glideinabox.php` comment and `AGENTS.md` where they describe keys, cache folders and the signature check.
- `CHANGELOG.md` `[Unreleased]`: the refused configs, the message, the reserved name, and the existing entry on `server`
  that says such a request got 403 on 2.x, which is not true of one the app signed itself.
- Proving check: a script sends signed and unsigned URLs with an app's own `server`, and the results are those the page
  gives. The shared text is the same in both files. The docs site builds, and its internal links resolve.

## Out of scope

- Log forging through the image path: the message is Glide's, and Laravel's log format allows it for any exception.
- Any push, tag or release. No step acts outside the local checkout.

## Acceptance criteria

- Each reproduction above gives the new result. All tests and PHPStan pass on Laravel 13, and the tests on Laravel 12.
