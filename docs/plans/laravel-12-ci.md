# Plan: test Laravel 12 in CI

## Goal

Every push and pull request to `dev` and `main` runs PHPUnit and PHPStan on Laravel 12 as well as Laravel 13.

## Verified

- The package promises both versions. `composer.json`: `"illuminate/support": "^12.0 || ^13.0"`.
- CI tests Laravel 13 only. `.github/workflows/tests.yml` has the matrix `php: ['8.4', '8.5']` and installs with
  `composer install --no-interaction --no-progress`, so it gets what `composer.lock` holds, `laravel/framework` 13.
- Laravel 12 cannot be installed from the current development requirements. `composer.json` asks for
  `"orchestra/testbench": "^11.3"`, which is Laravel 13 only, and `"phpunit/phpunit": "^13.4"`.
- Naming Testbench 10 alone in `composer require` fails: Composer reports `pdepend/pdepend is locked to version 3.1.0 and
  an update of this package was not requested`. It works when `pdepend/pdepend` and a lower
  `phpunit/phpunit` are named as well.
- PHPUnit 13.4 cannot be used with it: `orchestra/testbench-core` v10.18.1 declares a conflict with `phpunit/phpunit`
  `>=13.2.0`.
- In scratch copies on PHP 8.4.19 and 8.5, `composer require --dev "orchestra/testbench:^10.15" "phpunit/phpunit:^13.1"
  "pdepend/pdepend:^3.1" --with-all-dependencies` installs Laravel 12.78.0 and PHPUnit 13.1.14. `OK (289 tests, 660 assertions)` and
  PHPStan `[OK] No errors` on both.
- `AGENTS.md` describes the workflow: "`.github/workflows/tests.yml` runs both checks on PHP 8.4 and 8.5".

## Options

1. **Change the requirements inside the workflow (recommended).** A `laravel` matrix entry, and for 12 a step that asks for
   the older Testbench. Blast radius: the workflow and one sentence in `AGENTS.md`. Recommended because
   it was shown to work on both PHP versions and leaves `composer.json`, `composer.lock` and local work alone.
2. **Widen `require-dev`** to `"^10.13 || ^11.3"` for Testbench and `"^12.5 || ^13.4"` for PHPUnit, and run
   `composer update --with "laravel/framework:^12.0"`. It also works. Blast radius: `composer.json` and the lock's hash as
   well. It makes Laravel 12 a single command locally, but runs the Laravel 12 tests on PHPUnit 12, a second major version
   that new tests then have to support.

The lock holds Laravel 13, so with either option the Laravel 12 jobs install the newest allowed Laravel and its
dependencies. A new release of one can fail those jobs with no change in this repository. Option 1 keeps packages
outside those trees, such as PHPStan, at their locked version. The Laravel 13 jobs stay locked.

## Stages

### Stage 1 `scaffold`: run both checks on Laravel 12

Depends on: none

- `.github/workflows/tests.yml`: matrix `laravel: ['12', '13']` beside `php`, giving four jobs named
  `PHP <version>, Laravel <version>`. Laravel 13 keeps `composer install`. Laravel 12 runs the command above. A
  comment says why, including why PHPUnit is held below 13.2.
- `AGENTS.md`: the sentence on the workflow names both Laravel versions, and gives the command for a scratch copy.

Proving check: the workflow parses as YAML; the commands, read out of the workflow file by script and run in fresh copies on
PHP 8.4 and 8.5 with `memory_limit=-1` (what `setup-php` sets) and a `TMPDIR` each, install Laravel 12, and PHPUnit and PHPStan pass. The real run is unverified until `dev` is pushed: then
all four jobs of the `tests` workflow must be green, and the Laravel 12 jobs' install log must show `laravel/framework`
12.

## Out of scope

Testing the lowest allowed versions, Laravel 11, and `Jenkinsfile`. No changelog entry: nothing changes for users.

## Acceptance criteria

After the next push of `dev`, four jobs run and pass, two on Laravel 12.

## Approval

Approved by the user on 2026-12-29: option 1, one commit for the stage. Follow-up work goes in new commits.
