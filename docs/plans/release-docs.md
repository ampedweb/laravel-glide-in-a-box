# Plan: documentation and unsafe settings before 3.0.0

## Goal

Before 3.0.0, every user-facing page is true for the code and Glide 4, says what a user needs to run the package safely, and
three faults the review found in the code are fixed.

## Verified

Each item was run in a scratch Laravel 13 app or read in the file named.

- **An unknown top-level setting is ignored.** `src/Support/ServerDefinitions.php` checks only
  `foreach (ServerDefinition::settingNames() as $setting)`. With `'server' => [...]` in place of `'servers'`, or
  `'signature_keys'`, an unsigned request got 200.
- **The 1.x signing key is public.** `git show v1.0.0:src/config/glideinabox.php` holds a literal 64-character
  `'signature_key'`; every tag from 0.1 to 1.0.0 has the same one, and 2.0.0 has `null`. A URL signed with it from outside
  was served. `GlideConfig::signatureKeyValue()` refuses only `''`. The 2.0.0 docs page still shows that key as its example
  (`git show v2.0.0:docs/static-site/configuration.md`), and the published site does too, so a 2.x app can hold it.
- **Silent changes for upgraders that no guide names.** `config('glideinabox.signature_key')` read by an app is now `null`. A
  format of `jpeg` gives a 404: Glide 4 throws `Invalid format provided: jpeg`, where `jpg` works.
- **An empty `base_url` breaks `/`.** `src/routes/web.php` has `->where('path', '.*')`. `/` gives 500, `Too few arguments to
  function ... image()`. With `.+` the app's own `/` route is served, and `/t` still goes to the image route.
- **Watermarks.** `ServerDefinition::fromArray()` defaults `watermarks_path_prefix` to `'.watermarks'`. A file placed
  directly in the configured folder is not drawn, and no page says why.
- **Statements that are wrong for Glide 4.** `Watermark.php`: `return 'bottom-right';`. `Encoder.php`: `$default = 85;`, and
  `getFormat()` keeps the source's media type. `Pixelate.php`: `(int) $pixel < 1` is discarded.
  `glide-url-helper/src/Can/HasWatermarks.php` allows only `Fit::Contain, Fit::Max, Fit::Stretch, Fit::Crop` and the `Crop`
  cases for `markFit()`. `HasEncode.php`: the quality "has no effect" for PNG and GIF, and "The GD driver cannot encode"
  HEIC, JPEG XL and TIFF.
- **Cache.** Files are written to `.cache` on the default disk. Replacing a source under the same name kept the old image.
  `deleteCache('cat.png')` and `Storage::deleteDirectory('.cache')` both cleared it. An extra `v=2` in the URL changes
  the URL but not the cached file, so it renews browsers only after the server's copy is cleared.
- **Copied examples fail.** The callback example without imports gave 403 in place of its redirect; with only the controller
  imported, 500 `TypeError`.
- **`extend()` on `GlideSignatureValidationService`** is ignored: an app that refused everything that way served the image.

## Options

**Where the new text goes**

1. **Details on the site, short versions in the README (recommended).** `configuration.md` gets the full text. The README gets a
   line or two on each point that affects safety, with a link. Recommended because the shared text already has to be kept the
   same in two files by hand, and doubling it makes that harder. The upgrade guide stays complete in both, because an upgrade
   is done from the README on GitHub or Packagist.
2. **Everything in both.** No link to follow, but about 150 more duplicated lines.

**The public key**

1. **Refuse it (chosen by the user).** An affected app throws until its key is replaced. URLs it signed before stop working.
2. **Document it only.** An app that misses the note stays open to forged URLs.

## Stages

### Stage 1 `tdd`: refuse unknown top-level settings

Depends on: none

- `src/Support/ServerDefinitions.php`: any name other than `base_url`, `imageController` and `servers` throws
  `InvalidArgumentException` naming its path and the three names. A server setting keeps its own message.
- Red tests in `tests/Unit/ServerDefinitionsTest.php`: `server`, `signature_keys` and a numeric key each throw. Guard: the
  shipped config with `imageController` set is accepted.
- `CHANGELOG.md`: BREAKING entry. It says to delete an unknown name, not to move it: inside an entry it throws too.
- `AGENTS.md`: the sentence on which names throw.

### Stage 2 `tdd`: refuse the signing key this package has published

Depends on: 1 (same test file and changelog)

- `src/Support/GlideConfig.php`: `signatureKeyValue()` throws for that key, saying that this package published it and that
  it must be replaced, without printing it.
- Red tests: `tests/Unit/GlideConfigTest.php` for the exception, and that its message does not hold the key;
  `tests/Unit/ServerDefinitionsTest.php` that a server entry with the key throws.
- `CHANGELOG.md`: BREAKING entry under Security, naming the shipped config up to 1.0.0 and the 2.0.0 docs page.
- `AGENTS.md`: the sentence on which keys throw.

### Stage 3 `tdd`: keep the image route off `/`

Depends on: 2 (same changelog)

- `src/routes/web.php`: `.+`. With a prefix such as `img` nothing changes: 22 paths gave the same result with both.
- Red tests with an empty `base_url`, in a new `tests/Feature/EmptyBaseUrlTest.php`: an app's own `/` route is served; without
  one, `/` is 404. Guard: an image and an image in a folder are served.
- `CHANGELOG.md`: entry under Fixed.

### Stage 4 `scaffold`: correct the API pages for Glide 4

Depends on: none

- `docs/static-site/glide-url-helper/*.md` and `examples.md`: correct the defaults and ranges above; remove `Fit::Fill` from the
  `markFit()` list; document `avif()`, `heic()`, `jxl()`, `tiff()`, `format()`, `Fit::Cover`, `Fit::FillMax`, `custom()`,
  `preset()` with several names and with parameters, and the call order rule; link to the Glide 4.0 pages.
- "All descriptions are directly quoted" goes from any page where that stops being true.
- Proving check: `DocumentationExamplesTest` passes and has more examples than before; a script renders each corrected default
  and compares it with the page's value; every link on these
  pages returns 200, and none of them goes to `phpleague.com/1.0` or `/2.0`.

### Stage 5 `scaffold`: say how to run it safely

Depends on: 1 and 3 (it describes both), 4 (links to its pages)

- `configuration.md`: a table of every server setting with its default; watermark setup and the prefix; where the cache is, how
  to clear it and how to renew browsers; that `source` is a local folder, and what to bind for another disk; turn signing on in
  production, why, and `php -r "echo bin2hex(random_bytes(32));"`; settings are read once per application; an image error is a
  404 with nothing logged, and how to see it through the file-not-found callback; imports in every example; a whole
  `MyHmacSignature`; a full class name for `imageController`.
- `README.md` and `index.md`: short versions with links; `->url()` is optional; Glide 4 links; the dead build badge removed from
  `index.md`.
- `README.md` and `configuration.md`: "the image route matches every GET path" becomes false with stage 3, and "a server setting
  placed outside the `servers` list throws" becomes incomplete with stage 1. Correct both.
- `src/config/glideinabox.php`: comments only: the watermark prefix.
- Proving check: a script copies the controller, callback, signature and watermark examples from the page, unchanged, into the
  scratch Laravel app, and requests give what the page says; each default in the table is compared with a `ServerDefinition`
  built from a minimal entry; README and `configuration.md` agree in their shared parts; no page links to
  `phpleague.com/1.0` or `/2.0`.

### Stage 6 `scaffold`: complete the upgrade guide

Depends on: 1, 2, 3 and 5

- `README.md` and `configuration.md`, the same text in both. From 2.x: the Composer command, Laravel 12 or 13, the default disk
  rule, unknown top-level settings, `extend()` and `resolving()` in step 8, the removed controller properties for controllers
  without a constructor, the public key, and app code that reads a server setting with `config()`. New "Upgrading from 1.x", before it: replace the public key; signing is on in the old config and off in
  the shipped one, so do not overwrite a published config; PHP 8.4; `Interfaces\Fit::CROP` to `Enums\Fit::Crop`; callbacks must be
  a `Closure`, and their return value now counts; `fm` of `jpeg` becomes `jpg`; `markPos()` with no argument now gives bottom right;
  `validate()` takes new parameters; the four old providers are replaced by `PackageServiceProvider`; a link to the
  glide-url-helper changelog for the rest; then the 2.x steps.
- Both say that URLs signed with a replaced key stop working, stored ones included.
- `CHANGELOG.md`: remove the duplicate `SignatureServiceProvider` line from 2.0.0.
- Proving check: two scratch Laravel apps, one on 1.0.0 with the published config and one on 2.0.0, follow the new steps in order.
  The 1.x app has a preset with `fm => jpeg` and reads a server setting with
  `config()`, so the check reaches the silent changes. It throws until its key is replaced, then serves signed URLs and refuses unsigned ones. The upgrade text is the same in
  both files.

After stage 6: the full suite and PHPStan, the site built with the same Docker image as GitHub Pages and its internal links checked, and
a fresh-subagent review of the branch against this plan. Building the site downloads a public Docker image, which is removed afterwards.
Stages 5 and 6 also build scratch apps under `/tmp` and download packages for them. No step writes to GitHub or any other service.

## Out of scope

Changing how errors, the cache or non-local sources work; the glide-url-helper package; the release itself; `Jenkinsfile`.

## Acceptance criteria

- Every finding of the review is fixed or listed as left out, with a reason.
- A new user can copy each example and get what the page says.
- An app coming from 1.x cannot end up unsigned, or signed with the public key, without being told.

## Approval

Approved by the user on 2026-12-29: detail on the site with short versions in the README; one commit per stage, in order;
ADR 0005 for refusing the published key, written in stage 2; the live docs page waits for 3.0.0. Follow-up work goes in new
commits.
