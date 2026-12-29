# Plan: documentation fixes and tidy-up before 3.0.0

## 1. Goal

Make every code example and requirement in the README and docs site correct for the code on `dev`, and clear the
repository tidy-ups found in the pre-release check, so that 3.0.0 can be prepared.

## 2. Verified

Checked on `dev` at `cf514a7`, clean and level with `origin/dev`.

- **Builder examples fail.** A scratch script (`docs_check.php`, outside the repo) runs each `glide_url()` example in
  `README.md` and `docs/static-site/**/*.md` against the installed builder, and resolves each builder class and
  constant they name. It reports failures in `README.md`, `index.md`, `examples.md` and, under `glide-url-helper/`,
  `adjustments.md`, `crop.md`, `effects.md`, `encode.md`, `flip.md`, `orientation.md`, `size.md`, `watermarks.md`:
  - Old constants: `README.md:73` `use AmpedWeb\GlideUrl\Interfaces\Filter;`. The package has
    `vendor/ampedweb/glide-url-helper/src/Enums/Filter.php`: `case Sepia = 'sepia';`, and no `Interfaces` directory.
  - Older constants: `index.md:58` `filter(Effects::$FILTER_SEPIA)`, `index.md:63` `fit(Size::$FIT_CROP)`.
  - Missing methods: `adjustments.md:32` `->brighness(40)` (the method is `brightness`, `HasAdjustments.php:34`) and
    `encode.md:31` `->q(25)` (only `quality` exists, `HasEncode.php:103`).
  - Missing arguments: `crop.md:78` `->cropToFocalPoint(25,75)`; the signature is `HasCrop.php:73`
    `cropToFocalPoint(int $width, int $height, int $x, int $y, ?float $zoom = null)`.
  - Colour: `examples.md:76` and `:99` `->border(2, 'AABBCCDD', Border::OVERLAY)`. It throws `InvalidColorException`,
    because `Values/Color.php` accepts eight digits only as "two decimal digits and six hex digits".
  - Wrong value: `crop.md:58` `Crop::TOP // same as "top"`; `Enums/Crop.php` has `case Top = 'crop-top';`.
- **Requirements are wrong.** `README.md:18` "PHP >= 7.3 with the following extensions", `README.md:21`
  `league/glide-laravel": "^1.6"`, `docs/static-site/index.md:22` the same PHP line, and `index.md:25`
  `[league/glide-laravel](https://packagist.org/packages/league/glide-laravel): "^1.0"`. `composer.json` requires
  `"league/glide": "^4.2"` and `"php": ">=8.4"`. Exif is optional: Intervention's `composer.json` suggests
  `"ext-exif": "Recommended to be able to read EXIF data properly."`, and `AbstractDecoder.php:42` guards with
  `if (!function_exists('exif_read_data'))`. Its `require` has `"ext-mbstring": "*"`, and
  `vendor/league/flysystem-local/composer.json` requires `"ext-fileinfo": "*"`.
- **Signing claim is wrong.** `README.md:26` and `index.md:29` say "Automatically signed urls when using the
  `glide_url()` helper". `src/config/glideinabox.php:24` ships `'signature_key'     => null`, which is signing off.
- **AGENTS.md is out of date.** `AGENTS.md:28` "No CI runs either check yet." `.github/workflows/tests.yml` runs
  `vendor/bin/phpunit` and `vendor/bin/phpstan analyse --no-progress` on pushes and pull requests to `dev` and `main`.
  `AGENTS.md:208` lists the README's stale requirements, which this plan fixes.
- **Finished plan.** `docs/plans/agent-instructions.md` is done: commits `8f897e8`, `1e9dc20` and `a88428d` are on
  `dev`, `CLAUDE.md` holds the `@AGENTS.md` import, and `docs/adr/README.md:7` names `AGENTS.md`. Earlier finished plans
  were deleted (`5aedccb docs: remove completed per-server resolution plan`).
- **Lock file advisories.** `composer audit --locked`: "Found 49 security vulnerability advisories affecting 12
  packages". In a scratch copy, `composer update --with-all-dependencies` gives "No security vulnerability advisories
  found", with the same package names. No package in the new lock needs PHP above 8.4.1. Apps that install this
  package do not use its lock file.
- **GitHub.** `gh release list` shows `v1.0.0` as "Latest"; tag `v2.0.0` exists on `origin` with no release.
- **2.0.0 route bug.** `v2.0.0:src/Providers/PackageServiceProvider.php` has `implements DeferrableProvider`, and
  `CHANGELOG.md` records "Since 2.0.0 the package's service provider was deferred, so in a web request without cached
  routes the route did not exist".

## 3. Options

1. **Correct the examples in place (recommended).** Blast radius: documentation, `AGENTS.md`, one deleted plan doc,
   `composer.lock`; nothing in `src` or `tests`. Recommended because every failure has a direct replacement in the
   installed builder, and the docs site republishes from `main` at release, so the fix must be in 3.0.0.
2. Correct them and add a PHPUnit test that runs the documentation examples. It would stop this happening again.
   Blast radius adds `tests/`, a Markdown parser to maintain, and edits to examples that are fragments. Not chosen:
   it is new test infrastructure beyond the request. Kept as a follow-up.
3. Replace the builder pages with links to the `glide-url-helper` README. Smallest upkeep, but it removes published
   pages and their URLs. Rejected.

ADR: not offered. Documentation and development tooling only, which the ADR guidance excludes.

Branch: `feature/pre-release-tidy-up` from `dev`, created before the first change, this plan doc included.

## 4. Stages

### Stage 1 `scaffold`: correct the builder examples

Depends on: none

Files: `README.md`, `docs/static-site/index.md`, `examples.md`, and `glide-url-helper/` `adjustments.md`, `crop.md`,
`effects.md`, `encode.md`, `flip.md`, `orientation.md`, `size.md`, `watermarks.md`.

- `Interfaces\X` becomes `Enums\X`, `CASE_NAME` becomes `CaseName`, and `namespace ...;` in the reference snippets
  becomes `use ...;`. Every page imports an enum at or above its first use, which adds `use` lines to `index.md`,
  `size.md`, and the examples that come before their reference snippet.
- "Constants" in the headings and text about these becomes "Enum cases".
- Fix `brighness` (code and text), drop the `q()` line, give both `cropToFocalPoint()` calls a width and height, change `AABBCCDD` to
  `AABBCC`, and correct the `Crop::Top` comment.

Expected outcome: every example runs.

Proving check: `docs_check.php` reports `fail=0`, exit 0 (it fails before the change). It runs each example, resolves
each class and case, checks that each enum is imported before use, and compares each `same as` comment with the case's
value. And `grep -rnE 'GlideUrl.Interfaces|::\$?[A-Z]+_[A-Z_]+|Effects::|Size::|brighness' README.md docs/static-site
--include=*.md` finds nothing.

### Stage 2 `scaffold`: correct the requirements and the signing claim

Depends on: 1 (same files)

`README.md` and `docs/static-site/index.md`: PHP >= 8.4 with `mbstring`, `fileinfo`, GD or Imagick, Exif as optional, and
`league/glide` ^4.2. The features list says signing is available and off by default, and links to the signing section
(the `Signing` heading in the README, `/configuration` on the site).

Proving check: `grep -nE '7\.3|glide-laravel|Automatically signed' README.md docs/static-site/index.md` finds
nothing, and each file matches `8\.4`, `league/glide\b` and `off by default`.

### Stage 3 `scaffold`: bring AGENTS.md up to date

Depends on: 2 (it removes the note about the README that stage 2 makes untrue)

State that `tests.yml` runs both checks on PHP 8.4 and 8.5, for pushes and pull requests to `dev` and `main`. Remove
the README line from "Stale material".

Proving check: `grep -nE 'No CI|README.md. lists' AGENTS.md` finds nothing, and the new text matches `tests.yml`.

### Stage 4 `scaffold`: delete the finished agent-instructions plan

Depends on: none

Proving check: `git ls-files docs/plans` no longer lists it, and `git grep -n 'agent-instructions' -- ':!docs/plans'`
finds no link left to it.

### Stage 5 `scaffold`: update the locked development dependencies

Depends on: none

`composer update --with-all-dependencies`; `composer.json` does not change. Commit `composer.lock` only.

Proving check: `composer audit --locked` reports no advisories; the full PHPUnit suite and PHPStan pass on the new
versions; `composer validate --strict` passes; `git diff --stat` names only `composer.lock`. PHP 8.4 is covered by CI
after the user pushes, so until then it is unverified. If a new version breaks a check, stop and report.

### Stage 6 `scaffold`: create the GitHub release for v2.0.0 - OUTSIDE THE CHECKOUT

Depends on: none. Needs the user's explicit permission.

`gh release create v2.0.0 --verify-tag --title v2.0.0 --notes-file <notes>` against the existing tag. It is public,
notifies watchers, and becomes "Latest" until 3.0.0. The notes summarise the 2.0.0 changelog section and warn about
the 404 bug. No tag is created or moved.

Proving check: `gh release view v2.0.0 --json tagName,isDraft,name,body` reads back the same notes, and
`git ls-remote --tags origin v2.0.0` still gives `6d4189a`.

Before hand-back: full PHPUnit suite and PHPStan once, and `docs_check.php` once more.

## 5. Out of scope

- The 3.0.0 release itself: dating the changelog, merging into `main`, tagging. Pushing is the user's.
- Closing issue #28. `SignatureFactoryInterface` gives custom validation on every server, but it ships in 3.0.0, so the
  issue is closed after that release. The closing comment must say that the controller's constructor did change, because
  the issue asked for it to stay compatible.
- `Jenkinsfile`, links to old Glide documentation versions, and the `ServerFactory` singleton that keeps its first
  request on long-running servers (the same in 2.0.0).
- A test that runs the documentation examples (option 2).
- No `CHANGELOG.md` entry: nothing the package does changes.

## 6. Acceptance criteria

- Every `glide_url()` example in the README and docs site runs against the locked `glide-url-helper` version.
- Requirements and the signing claim match `composer.json` and the shipped config.
- `composer audit --locked` is clean; PHPUnit and PHPStan pass.
- `AGENTS.md` describes the CI that exists, and `docs/plans/` holds only this plan.
- GitHub shows a v2.0.0 release, if permitted.

## Approval

- Approved by the user on 2026-12-29.
- Commit choice: one commit per stage. Run choice: stages in order, not in parallel.
- Stage 6: the user gave permission to publish the v2.0.0 release with the drafted notes.
- The commit choice covers the initial implementation of each stage only. Follow-up work (review feedback, refactors,
  fixes) goes in ordinary follow-up commits, never an amend to keep a stage at one commit.
