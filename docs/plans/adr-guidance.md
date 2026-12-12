# Plan: move the docs site to docs/static-site, then add ADR guidance

Status: approved 2026-12-12.

- Commit choice: one commit per stage (stages 1 to 4). This governs the initial implementation of each stage only; follow-up work (review feedback, refactors, fixes) is ordinary follow-up commits, never an amend to keep a stage at one commit.
- Parallel: not asked; every stage depends on the one before.
- Review: three fresh-subagent rounds; the round 3 blocking fixes were applied without a fourth review.

## 1. Goal

Move the Jekyll site from `docs/` to `docs/static-site/` with a GitHub Actions workflow that builds and deploys it from the new path, then add `docs/adr/` and `CLAUDE.md` guidance that has the agent offer, through a choice form, to write an Architecture Decision Record (ADR) when a change meets recorded criteria, and not offer one when recorded exclusions apply.

## 2. Verified

- The whole of `docs/` is the Jekyll site. `git ls-files docs` lists `docs/.gitignore`, `docs/404.html`, `docs/Gemfile`, `docs/Gemfile.lock`, `docs/_config.yml`, `docs/_sass/color_schemes/amped.scss`, `docs/configuration.md`, `docs/examples.md`, `docs/glide-url-helper/*.md` (12 files), `docs/index.md`.
- `CLAUDE.md:129`: "`docs/` is a Jekyll site (just-the-docs theme) published to GitHub Pages."
- No workflow builds Pages: `ls .github/workflows` lists only `tests.yml`.
- Live Pages config (read with permission, `gh api repos/ampedweb/laravel-glide-in-a-box/pages`): `"build_type":"legacy","source":{"branch":"main","path":"/docs"}`. So merging the move into `dev` does not affect the live site; only the release to `main` does.
- `gh api repos/ampedweb/laravel-glide-in-a-box/environments/github-pages`: `"deployment_branch_policy":{"protected_branches":false,"custom_branch_policies":true}`. Which branches the custom policy allows is not yet read (Stage 5 step 1).
- Branch publishing cannot use `docs/static-site`. https://docs.github.com/en/pages/getting-started-with-github-pages/configuring-a-publishing-source-for-your-github-pages-site: "the source folder can either be the root of the repository" ... "or a `/docs` folder on the source branch." REST docs (https://docs.github.com/en/rest/pages/pages, PUT): `path` "Allowed paths are `/` or `/docs`."
- A workflow is the supported alternative. Same configuring page: "Under \"Build and deployment\", under \"Source\", select **GitHub Actions**." REST PUT `build_type`: "Can be one of: `legacy`, `workflow`".
- `actions/jekyll-build-pages` README (https://github.com/actions/jekyll-build-pages): "A simple GitHub Action for producing Jekyll build artifacts compatible with GitHub Pages."; inputs `source` default `./` ("The directory to build from"), `destination` default `./_site`, which "should match the `path` input of the actions/upload-pages-artifact action".
- `docs/Gemfile:18` pins `gem "github-pages","~> 212"`, and `docs/Gemfile.lock` resolves `jekyll (3.9.0)`. Neither the Pages Jekyll docs nor the action's README say the repository's Gemfile is used, so build parity with today's site is not proven by documentation; Stage 5 checks the deployed pages instead.
- Old paths are referenced only in `CLAUDE.md`. `grep -rn 'docs/'` over `*.md`, `*.yml`, `*.json`, `Jenkinsfile` (excluding `vendor`) matched only `CLAUDE.md:126` ("`docs/configuration.md` shows a Flysystem v1 `Local` adapter...") and `CLAUDE.md:129`, plus a URL inside `docs/_config.yml:13`.
- `docs/_config.yml` sets `baseurl: "/laravel-glide-in-a-box"` and `url: "https://ampedweb.github.io"`, so the site URL is `https://ampedweb.github.io/laravel-glide-in-a-box/`; the move does not change it.
- No ADRs exist: `find . -path ./vendor -prune -o \( -iname '*adr*' -o -iname '*decision*' \) -print` printed nothing.
- `~/.claude/rules/common/interaction.md`: "Questions for the user MUST be asked with the `AskUserQuestion` tool".
- `CLAUDE.md`: "Before the first change, create `feature/<slug>` from `dev`" and "`main` holds released code only".

## 3. Options (decided by the user before review)

- Build: **`actions/jekyll-build-pages`** (chosen; recommended because it is GitHub's own action, documented as "producing Jekyll build artifacts compatible with GitHub Pages", and needs no Ruby setup in the workflow; parity with today's output is checked in Stage 5, not assumed). Rejected: `ruby/setup-ruby` + `bundle exec jekyll build`, more to maintain.
- Trigger: **push to `main`** (chosen; recommended because `main` holds released code, so docs match the release).
- Pages source setting: **the agent switches it with `gh api`**, with explicit permission at that step.
- Branches: **two**. `feature/docs-static-site` from `dev`; `feature/adr-guidance` from `feature/docs-static-site`.
- Consequence for ADRs: `docs/adr/` sits outside the Jekyll source, so it is not published and `_config.yml` needs no `exclude:` (this removes the Jekyll 3.9 exclude-replaces-defaults problem found in review round 1).

## 4. Stages

### Branch `feature/docs-static-site` (from `dev`)

#### Stage 1 `scaffold`: move the site to docs/static-site
Depends on: none
- `git mv` every tracked file under `docs/` into `docs/static-site/`, keeping relative layout (including `.gitignore`, `_sass/`, `glide-url-helper/`).
- `CLAUDE.md:126` and `:129`: update the paths to `docs/static-site/configuration.md` and "`docs/static-site/` is a Jekyll site ..." (path only; Stage 2 adds the workflow mention).
- Proving check, on Stage 1's own diff before Stage 2 starts: `git diff --cached -M --name-status` shows only `R100` renames for the `docs/` files plus `M CLAUDE.md`; `git ls-files docs | grep -vE '^docs/(static-site|plans)/'` prints nothing; `grep -n 'docs/configuration.md' CLAUDE.md` prints nothing.

#### Stage 2 `scaffold`: add the Pages workflow
Depends on: 1 (builds from `docs/static-site`)
- `.github/workflows/pages.yml`, `runs-on: ubuntu-latest` on both jobs: `on: push: branches: [main]`; `permissions: contents: read, pages: write, id-token: write`; `concurrency: group: pages, cancel-in-progress: false`; job `build`: `actions/checkout`, `actions/configure-pages`, `actions/jekyll-build-pages` with `source: ./docs/static-site` and `destination: ./_site`, `actions/upload-pages-artifact`; job `deploy` (needs `build`, `environment: { name: github-pages, url: ${{ steps.deployment.outputs.page_url }} }`): `actions/deploy-pages` with `id: deployment`.
- `CLAUDE.md`: name the workflow in the docs paragraph. (`CLAUDE.md:26` "No CI runs either check yet." is already stale, because `.github/workflows/tests.yml` runs `vendor/bin/phpunit` and `vendor/bin/phpstan analyse --no-progress` on `dev` and `main`; left as a follow-up, see Out of scope.)
- Action versions: before writing the file, read each action's latest release tag (`gh api repos/actions/<name>/releases/latest`, public, read-only) and pin that major version, as `tests.yml` pins `actions/checkout@v7`.
- Proving check (local): `python3 -c` loads the YAML and asserts, reading the trigger as `d.get('on', d.get(True))` because PyYAML parses `on` as boolean `True`, that `push.branches == ['main']`, the `jekyll-build-pages` step's `with.source == './docs/static-site'`, and the `pages`/`id-token` write permissions. If `actionlint` is installed, run it; otherwise report it as unrun.
- Proving check (post-release, **unverified pending release**): see Stage 5.

### Branch `feature/adr-guidance` (from `feature/docs-static-site`)

`feature/docs-static-site` merges into `dev` first. If it changes after `feature/adr-guidance` branches, merge it into `feature/adr-guidance` (no rebase).

#### Stage 3 `scaffold`: create docs/adr and its conventions
Depends on: 1 (needs `docs/` free of the site)
- `docs/adr/README.md`: what an ADR is in this repo; file naming `NNNN-kebab-title.md`, numbered from `0001`, never reused; statuses Proposed, Accepted, Deprecated, Superseded by NNNN; immutable once accepted (a change of decision is a new ADR); the template (Title, Status, Date, Context, Decision, Consequences).
- Proving check: `test -f docs/adr/README.md`; `for h in Title Status Date Context Decision Consequences; do grep -q "$h" docs/adr/README.md || exit 1; done` succeeds; `test ! -e docs/static-site/adr`.

#### Stage 4 `scaffold`: add the ADR section to CLAUDE.md
Depends on: 3 (links to `docs/adr/README.md`)
- New `## Architecture decision records` section:
  - **Offer one when** the decision meets at least two of: expensive to reverse; two or more viable alternatives were weighed; it would surprise a newcomer; it constrains several modules or the package's consumers; it accepts a known trade-off. Repo examples: replacing `league/glide-symfony` with `src/Response/ResponseFactory.php`; signing off by default.
  - **Do not offer one when**: the choice is easily reversible or local; there was no real alternative; tooling or a convention already recorded in `CLAUDE.md` enforces it; the material is how-to or reference; the decision is still exploration; it would backfill a past decision whose reasons are no longer known.
  - **How to offer**: when the decision is made (in a plan's options or during implementation), ask with `AskUserQuestion`: "Write the ADR now" (added on the current branch, committed according to the plan's commit choice), "Record it as a follow-up" (listed in the plan doc or the post-implementation notes), "No ADR". Ask once per decision; do not ask again after "No ADR".
  - Pointer to `docs/adr/README.md` for format and numbering.
- Proving check: `grep -n '## Architecture decision records' CLAUDE.md` matches; `test -f` passes for `docs/adr/README.md` and `src/Response/ResponseFactory.php`; a fresh subagent given only `CLAUDE.md` classifies these four changes, and passes only if every answer matches:
  1. Replace the local Flysystem source adapter with a configurable Laravel disk, changing the config shape consumers publish: **offer**.
  2. Switch URL signing to on by default, generating a key at install: **offer**.
  3. Rename a private method in `GlideImageController`: **do not offer**.
  4. Add an example to `docs/static-site/examples.md`: **do not offer**.

### After release (owner merges `dev` into `main`)

#### Stage 5 `scaffold`: switch the Pages source and confirm the deploy  **[acts outside the checkout]**
Depends on: 2, and the owner's release
- No commit. Run only after the owner says the release is ready to push, and after explicit permission in that session; that permission covers every read and write below, including the `gh run` and `curl` reads of production:
  1. Read: `gh api repos/ampedweb/laravel-glide-in-a-box/pages` to record the current `build_type` and `source`; read `gh api repos/ampedweb/laravel-glide-in-a-box/environments/github-pages/deployment-branch-policies` and confirm `main` is allowed. If it is not, add it with `gh api -X POST .../environments/github-pages/deployment-branch-policies -f name=main` (a further write under the same permission), then read it back. Rollback for that write: `gh api -X DELETE .../deployment-branch-policies/<id>`.
  2. Write: `gh api -X PUT repos/ampedweb/laravel-glide-in-a-box/pages -f build_type=workflow`, immediately before the owner pushes `main`, so the legacy branch build does not run against the moved tree.
  3. Read back: `gh api .../pages` shows `build_type: workflow`.
  4. After the owner pushes `main`: `gh run list --workflow pages.yml --branch main --limit 1` shows `completed success`; `curl -sI https://ampedweb.github.io/laravel-glide-in-a-box/` returns 200 and `.../configuration` returns 200.
- From then on, every push to `main`, including hotfix releases, deploys the site through `pages.yml`.
- Keep the window between step 2 and the push short (same sitting); if the push is delayed, run the `curl` read before leaving it.
- If the first workflow run fails, fix forward on a hotfix or re-run with `gh run rerun`; the last legacy deployment is expected to stay served meanwhile (not stated in GitHub's docs; checked by the `curl` read).
- Full rollback: revert the move on `main` (owner), then `gh api -X PUT .../pages -f build_type=legacy -f 'source[branch]=main' -f 'source[path]=/docs'`. Switching back alone does not work, because `main:/docs` no longer holds `_config.yml`.

### Checks before each commit
`mise exec -- vendor/bin/phpunit` and `mise exec -- vendor/bin/phpstan analyse` (commands from `CLAUDE.md` "Commands"), run before each commit and once in full before hand-back. No PHP changes, so both are expected to pass unchanged.

## 5. Out of scope

- Writing any ADR, including the two example decisions.
- Upgrading Jekyll or the theme, or changing site content.
- Fixing the stale `README.md` or `docs/configuration.md` content.
- `CHANGELOG.md` entries: neither change alters the package's behaviour for consumers, and the site URL is unchanged.
- Pushing, merging or tagging: owner only.
- Changes to global rules under `~/.claude/rules/`.
- Correcting the stale `CLAUDE.md:26` sentence "No CI runs either check yet."; follow-up.
- A local `jekyll build` before release (no Ruby or Jekyll installed here).
- A build-only run on pull requests or `workflow_dispatch` (the user chose push to `main` only); offered as a follow-up.
- Updating `remote_theme: pmarsceill/just-the-docs` to its new home `just-the-docs/just-the-docs`; follow-up.

## 6. Acceptance criteria

- All site files live under `docs/static-site/`, moved as renames.
- `.github/workflows/pages.yml` builds from `docs/static-site` on push to `main`.
- After release, the Pages source is "GitHub Actions" and the site serves at the same URL.
- `docs/adr/README.md` holds the conventions and template, outside the published site.
- `CLAUDE.md` holds the criteria for and against an ADR and the three-option choice.
