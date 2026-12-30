# Readable code on the docs site, and a pinned theme

## Goal

Every code token on the documentation site has a contrast of at least 4.5:1 against its background, and the
site is built with version v0.12.0 of the Just the Docs theme until someone commits a different version.

## Decisions

Approved by the user on 2026-12-30.

- Commits: one commit per stage. This covers the initial implementation of each stage only. Later work, such as review
  feedback and fixes, goes in ordinary follow-up commits, never an amend.
- Stage order: in order, not in parallel.

## Verified

"Theme" below is `just-the-docs/just-the-docs` at tag `v0.12.0`, unpacked in
`/tmp/claude-1000/s/879598924763/scratchpad/theme_tag`. "Build" is the container that
`actions/jekyll-build-pages@v1` runs (`ghcr.io/actions/jekyll-build-pages:v1.0.13`), run in scratch on the files of `dev`.

1. The theme has no version set. `docs/static-site/_config.yml`: `remote_theme: pmarsceill/just-the-docs`. GitHub answers
   that name with a 301 to `https://github.com/just-the-docs/just-the-docs`.
2. v0.12.0 is the latest release (GitHub releases, 2026-01-23). In the files that affect a site, the theme's `main`
   differs from it by one line, `text-wrap: balance;` in `_sass/navigation.scss`.
3. The live site has that unreleased line, and its `just-the-docs-default.css` is byte-identical to a build of `dev`.
4. The theme loads its light scheme, then the site's scheme. Theme `_includes/css/just-the-docs.scss.liquid`:
   `@import "./color_schemes/light";` then `@import "./color_schemes/{{ include.color_scheme }}";`.
5. The light scheme loads a light syntax palette. Theme `_sass/color_schemes/light.scss`:
   `@import "./vendor/accessible-pygments/github-light";`.
6. The site's scheme loads no palette and sets a dark background. `docs/static-site/_sass/color_schemes/amped.scss`:
   `$code-background-color: $grey-dk-250;`, with no `@import` in the file.
7. The theme's own dark scheme uses both values this plan adds. Theme `_sass/color_schemes/dark.scss`:
   `$code-background-color: #0d1117; // github-dark bg color` and
   `@import "./vendor/accessible-pygments/github-dark";`.
8. The site deploys only from `main`. `.github/workflows/pages.yml`: `branches: [main]`.

Measured in the builds, over the 2,386 code tokens in the pages (11 of them have no palette colour and take
the base text colour):

| Build | Tokens below 4.5:1 | Lowest |
|---|---|---|
| `dev` as it is | 2,375 | 1.08:1 |
| Dark palette, background unchanged | 94 | 4.03:1 |
| Dark palette, `#0d1117` background, pinned theme | 0 | 5.65:1 |

The builds behind the last two rows also set `$color-scheme: dark;`, which this plan leaves out. The figures do not depend
on it: only `_sass/base.scss` in the theme reads it, as `color-scheme: $color-scheme;` on `:root`.

## Options

1. **Dark palette with its own background, and pin to v0.12.0 (recommended, and chosen by the user).** Blast radius: the
   colours of code blocks and the background of inline code on every page; font style, because the dark palette makes
   function, class and constant names and operators bold (909 tokens) and comments italic (93); and the loss of the one
   menu line in Verified 2. No page's HTML changes. Reason: it is the only measured combination with no token below
   4.5:1, and the pin stops a deploy from publishing theme changes that have no commit here.
2. **Dark palette, background unchanged, no pin.** Blast radius: code text colours, and
   the same bold and italic changes. Comments stay at 4.39:1.
3. **Switch to the theme's built-in `dark` scheme.** Blast radius: every colour on the site, including the red links.

## Stages

Work is on `feature/docs-site-code-colours`, branched from `dev`, in a git worktree at
`/tmp/claude-1000/s/879598924763/scratchpad/worktree`, because the main checkout is on
`feature/rename-controller-setting`. The worktree is removed at the end; the commits stay in the repository.

### Stage 1 `scaffold`: use the dark syntax palette

In `docs/static-site/_sass/color_schemes/amped.scss`: set `$code-background-color` to `#0d1117`, and end the file with
`@import "./vendor/accessible-pygments/github-dark";`.

- Expected outcome: code text is light on a dark background on every page.
- Proving check: build the site in scratch and resolve the winning colour of each token. Passes when 0 tokens are below
  4.5:1 and every generated `.html` file is identical to the one in a build of `dev`.
- Commit: `docs: use a dark syntax palette for code on the site`
- Depends on: none

### Stage 2 `scaffold`: pin the theme

In `docs/static-site/_config.yml`: set `remote_theme: just-the-docs/just-the-docs@v0.12.0`, with a comment saying that
without a version each deploy takes the theme's newest unreleased code.

- Expected outcome: the build uses the v0.12.0 tag.
- Proving check: build the site in scratch. Passes when the log names `just-the-docs/just-the-docs`, all pages of the
  `dev` build are generated, and `text-wrap: balance`, which only the unreleased code has, is absent from
  `just-the-docs-default.css`.
- Commit: `docs: pin the site theme to v0.12.0`
- Depends on: none

Before hand-back, run `composer install` in the worktree (it has no `vendor`), then the full PHPUnit suite and PHPStan
once, calling the PHP binary by path.

## Out of scope

- `$color-scheme: dark;`, which would also make the browser's own controls, such as scrollbars, dark. Possible follow-up.
- `Gemfile` and `Gemfile.lock`, which are out of date but do not choose the theme of the published site.
- Contrast of anything other than code tokens.
- A `CHANGELOG.md` entry: the package itself does not change.
- Merging, pushing, or releasing. The live site changes only when `main` is pushed.

## Acceptance criteria

- A build of the branch has 0 of its code tokens below 4.5:1.
- `_config.yml` names `just-the-docs/just-the-docs@v0.12.0`.
- After `main` is next pushed (by the repository owner), the live `just-the-docs-default.css` matches a build of that
  commit. This is unverified until then.

Outside the local checkout, the plan only writes to the scratch folder (the worktree and builds) and downloads public
files. Nothing is pushed or published.
