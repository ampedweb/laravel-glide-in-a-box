# Rename the `imageController` setting to `controller`

## Goal

In 3.0.0 the config setting that names an app's own image controller is `controller`, and the old name `imageController` throws
an exception that names the new one.

Branch: `feature/rename-controller-setting`, from `dev`.

## Verified

- `imageController` is the only camel case setting. `src/Support/ServerDefinitions.php`:
  `private const array TOP_LEVEL_SETTINGS = ['base_url', 'imageController', 'servers'];`. The server settings, from
  `ServerDefinition::settingNames()`, are all snake case.
- It is read in one place, `src/routes/web.php`: `config('glideinabox.imageController', GlideImageController::class)`.
- Of all tags, only `v2.0.0` has it in `src` (`git grep -c imageController <tag> -- src`).
- An app that kept the old name after a plain rename would get the package's controller from that `config()` default. It would
  not serve an image: `rejectUnknownSettings()` throws `Config value glideinabox.%s is not a setting of this package. The names it
  can hold are: %s.` (`src/Support/ServerDefinitions.php`). An image request and `glide_url()` both reach it: the constructor in
  `src/Controller/GlideImageController.php` takes `ServerDefinitions`, and `src/helpers.php` returns
  `app(FluentUrlBuilderFactory::class)`, which `src/Providers/PackageServiceProvider.php` builds with
  `$app->make(ServerDefinitions::class)`.
- That message does not say the setting was renamed, and the upgrade guide (`README.md`, "Upgrading from 2.x", step 3) says of a
  name the package does not know: `delete it`. Deleting it leaves the package's own controller serving images, without the app's
  access checks and with no error.

## Options

1. **Rename, and refuse the old name with a message of its own. Chosen by the user.** Blast radius: every 2.x app with its own
   controller edits one line. Reasoning: only one release has the name, such an app already has to edit this file for 3.0.0, and
   the message sends it to the right fix.
2. Accept both names and deprecate the old one. Rejected: two names for one setting until 4.0.0.
3. `image_controller`. Rejected: the package has one controller, so `image` adds nothing.
4. Leave it. Rejected: a rename after 3.0.0 is a breaking change for 4.0.0.

## Choices made at approval

One commit per stage, in order. These cover each stage's first implementation; later fixes are new commits. No ADR.

## Stages

### Stage 1 `tdd`: rename the setting

Depends on: none.

- `src/routes/web.php` reads `glideinabox.controller`. `src/Support/ServerDefinitions.php`: `TOP_LEVEL_SETTINGS` holds
  `controller`, a check between `rejectTopLevelServerSettings()` and `rejectUnknownSettings()` throws `InvalidArgumentException` for `imageController`, saying it is
  now called `controller`, and the "Only base_url and ... are set outside that list" message names `controller`.
- `src/config/glideinabox.php`: the commented example and the comment on the list. `AGENTS.md`: both mentions.
  `CHANGELOG.md`: a BREAKING entry, and the two `[Unreleased]` entries that name the setting. One of them says to
  delete an unknown name, so it must except `imageController`.
- Red tests: `tests/Feature/ImageControllerOverrideTest.php` sets `glideinabox.controller` and expects the app's controller, and an
  image request with `glideinabox.imageController` set before boot throws the new message;
  `tests/Unit/ServerDefinitionsTest.php` accepts `controller`, and refuses `imageController` with a message that holds
  `glideinabox.imageController` and `glideinabox.controller`.
- Test evidence: the red failures, then the full suite and PHPStan on Laravel 13, and the full suite on Laravel 12
  in a scratch copy.

### Stage 2 `scaffold`: documentation

Depends on: 1.

- `README.md` and `docs/static-site/configuration.md`: the config example, and `configuration.md`'s "Your own controller" example.
- "Upgrading from 2.x" step 3, the same text in both files: `controller` in place of `imageController`, and a sentence that says to
  rename `imageController` and not to delete it, because without it the package's own controller serves the images.
- Proving check: in a scratch app on the released 2.0.0 with its own controller set through `imageController`, upgraded to
  this branch through a Composer path repository: with the server settings moved but `imageController` kept, an image request
  throws the exception that names `controller`; with it renamed, the app's own controller serves the image. A search finds
  `imageController` only in the upgrade step, the changelog, the check that refuses it, its test, and ADRs 0001 and 0002. The
  upgrade text is the same in both files.

## Out of scope

- ADRs 0001 and 0002 name `imageController`. They record what was decided then and are not edited.
- The class name `GlideImageController`, the route name `glideinabox.image` and all server settings.
- Any push, tag or release. No step acts outside the local checkout, except reading Packagist to
  install packages in scratch folders.

## Acceptance criteria

- `'controller' => X::class` makes X serve the images. `imageController` throws and names `controller`.
- All tests and PHPStan pass on Laravel 13, and the tests on Laravel 12.
