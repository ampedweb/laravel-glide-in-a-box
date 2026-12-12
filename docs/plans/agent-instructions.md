# Plan: shared agent instructions in AGENTS.md

## 1. Goal

Make the root `AGENTS.md` the single source of this repository's agent instructions, so that Claude Code, OpenCode,
Cursor and Codex each load the full instructions without per-tool configuration.

## 2. Verified

Repository (local checkout, branch `dev`, clean):

- The only agent instruction file is `CLAUDE.md` (10,976 bytes). A search for `.claude`, `.cursor`, `.codex`,
  `.opencode`, `AGENTS.md`, `.ai`, `opencode.json` and `.cursorrules` outside `vendor/` found only `./CLAUDE.md`.
- Claude-specific text inside `CLAUDE.md`:
  - `CLAUDE.md:1`: `# CLAUDE.md`
  - `CLAUDE.md:3`: "This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository."
  - `CLAUDE.md:150`: "To offer one, ask with `AskUserQuestion` at the point the decision is made, in a plan's options or during"
- Other files that name `CLAUDE.md`: `docs/adr/README.md:7`: "`CLAUDE.md` states when a change warrants an ADR and when it
  does not." No other tracked file outside `vendor/` mentions `claude`, `AGENTS` or `AskUserQuestion`.
- Instruction-file changes have no `CHANGELOG.md` entry by precedent: commit `21ba262 docs: add adr guidance to
  claude.md` did not touch `CHANGELOG.md`, and `CHANGELOG.md` records package behaviour only
  ("All notable changes to this project will be documented in this file", entries are all package changes).

Tool behaviour (vendor documentation, checked 2026-12-12):

- Codex (developers.openai.com/codex/guides/agents-md): per directory it reads `AGENTS.override.md`, then `AGENTS.md`,
  then configured fallback names, "at most one file per directory", stopping at `project_doc_max_bytes`
  ("32 KiB by default"). It has no import mechanism.
- OpenCode (opencode.ai/docs/rules): walks up from the working directory for `AGENTS.md` and `CLAUDE.md`; in a
  directory with both, `AGENTS.md` wins. It "does not automatically resolve file references inside AGENTS.md".
- Cursor (cursor.com/docs/rules): "create an AGENTS.md file in your project root and write instructions in plain
  markdown", picked up automatically; it also reads `CLAUDE.md`.
- Claude Code (claude.com/changelog/claude-code-reads-agents-md, code.claude.com memory docs): reads `AGENTS.md` only
  when the project has no `CLAUDE.md`; some sessions (for example Bedrock, telemetry off) before v2.1.281 read only
  `CLAUDE.md`. The documented way to share one file is a `CLAUDE.md` containing `@AGENTS.md`.
- No tool reads a `.ai/` folder. The user chose the `AGENTS.md`-as-source layout after seeing this.

## 3. Options

1. **`AGENTS.md` as the single source, `CLAUDE.md` as an `@AGENTS.md` import (recommended, chosen by the user).**
   Blast radius: 3 instruction and doc files (`AGENTS.md` new via rename, `CLAUDE.md` rewritten to a stub,
   `docs/adr/README.md` one line), plus this plan doc in `docs/plans/`, which is removed once the work is complete.
   No package code, config or published docs site change. Reasoning: it is the one file all four tools load natively;
   only Claude Code resolves references, so any content outside `AGENTS.md` would not reach Codex or OpenCode by
   default; at about 11 KB it fits Codex's 32 KiB default.
2. `.ai/` folder as source, wired through `CLAUDE.md` imports, `opencode.json` `instructions`, and
   `.cursor/rules/*.mdc`. Blast radius: 6+ files, and every new `.ai/` file needs wiring in three places. Codex sees
   only pointers. Rejected.
3. Hybrid: `AGENTS.md` core plus on-demand `.ai/` topic docs. Smaller loaded context, but on-demand docs can be
   skipped by any agent. Rejected.

ADR: not offered. The choice is easy to reverse (instruction files only, no package code or published config), which
is an exclusion in the ADR guidance.

Branch: `feature/agent-instructions` from `dev`, created before the first change (including this plan doc).

## 4. Stages

### Stage 1 `scaffold`: rename CLAUDE.md to AGENTS.md

Depends on: none

`git mv CLAUDE.md AGENTS.md` with no content change, committed on its own so `git log --follow AGENTS.md` keeps the
file's history (a rename with a same-commit replacement `CLAUDE.md` is not detected as a rename).

Expected outcome: `AGENTS.md` holds the current instructions byte for byte; `CLAUDE.md` does not exist at this commit.

Proving check: `git log --follow --oneline AGENTS.md` lists `57ccdba docs: add CLAUDE.md with commands and
architecture notes`; `git show --stat HEAD` reports `CLAUDE.md => AGENTS.md` with 0 insertions and 0 deletions.

### Stage 2 `scaffold`: make the instructions tool-neutral and restore CLAUDE.md as an import

Depends on: 1

- The heading `# CLAUDE.md` becomes `# AGENTS.md`.
- The intro sentence "This file provides guidance to Claude Code (claude.ai/code) ..." is replaced by one that names the audience as AI coding agents, lists the four supported tools, and states that this
  file is the single source: edit it, not `CLAUDE.md`, and add no tool-specific instruction files.
- The ADR offer sentence "To offer one, ask with `AskUserQuestion` ...": ask with the agent's structured question tool where it has one (for example
  `AskUserQuestion` in Claude Code), otherwise as a numbered list of the three options in prose. (Smallest wording
  that keeps the Claude behaviour and gives other tools a fallback.)
- New `CLAUDE.md` containing `@AGENTS.md` and one line saying why (Claude Code reads `AGENTS.md` itself only when
  no `CLAUDE.md` exists; the import covers versions and sessions that read only `CLAUDE.md`).
- `docs/adr/README.md:7`: `CLAUDE.md` becomes `AGENTS.md`.

Expected outcome: every tool's default lookup lands on the same content; Claude-specific names survive only as
labelled examples.

Proving check:
- `git grep -n -e 'Claude Code' -e 'AskUserQuestion' -e 'CLAUDE\.md' -- . ':!vendor' ':!composer.lock' ':!docs/plans'`
  (staged changes included with `--cached`) returns matches only in the new `AGENTS.md` intro, the ADR offer sentence
  and the `CLAUDE.md` stub. Matches are judged by their text, not line numbers, because the new intro can wrap.
- `wc -c AGENTS.md` is below 32768 (Codex default limit).
- `cat CLAUDE.md` shows the `@AGENTS.md` line at the start of a line, outside any code span, which is the import
  syntax Claude Code resolves.
- Load check in Claude Code: in a new session in this checkout, `/memory` lists `AGENTS.md` as loaded through
  `CLAUDE.md`. This is run by the user, because it needs an interactive session.

Before hand-back (both stages are documentation only, so no PHP path changes): run the full suite once with
`mise exec -- vendor/bin/phpunit` and `mise exec -- vendor/bin/phpstan analyse`, as `CLAUDE.md` "Commands" names them.

Optional, OUTSIDE THE CHECKOUT, needs the user's explicit permission at the time: a one-prompt load check with the
installed `opencode` CLI ("quote the first heading of your project instructions"). This sends repository content to
the configured model provider. Codex and Cursor are not installed locally, so their load is not checked; it rests on
the documentation quoted in section 2.

Commit constraint: Stage 1 must be its own commit for `git log --follow` to work. A single commit for both stages
would lose the file's history, so the commit choice is between one commit per stage and staging only (in which case
the user commits Stage 1 before Stage 2 is staged).

## 5. Out of scope

- No `.ai/` folder, `opencode.json`, `.cursor/rules/*.mdc`, `AGENTS.override.md` or `.codex/` config.
- No rewrite of instruction content beyond the three Claude-specific lines; the "Stale material" list and the rest
  stay as they are.
- No `CHANGELOG.md` entry (precedent above), no docs site change, no `README.md` change.
- No change to the user's personal Claude memory or global rules.
- Push and merge into `dev` are the user's.
- Follow-up, not done here: the ADR offer options mention "the plan's commit choice" and "the plan doc", which come
  from the user's personal agent workflow. Other tools and other contributors will not share that workflow.

## 6. Acceptance criteria

- `AGENTS.md` at the root holds the full instructions, with history traceable through `git log --follow`.
- `CLAUDE.md` contains only the `@AGENTS.md` import and its one-line reason.
- No instruction depends on a Claude-only tool name without a fallback.
- `docs/adr/README.md` points to `AGENTS.md`.
- PHPUnit and PHPStan pass (unchanged code, run as the hand-back check).
- A new Claude Code session shows `AGENTS.md` loaded via `/memory`.

## Approval

- Approved by the user on 2026-12-12.
- Commit choice: one commit per stage. Stages are dependent (2 depends on 1), so they run in order; no parallel run.
- The commit choice covers the initial implementation of each stage only. Follow-up work (review feedback,
  refactors, fixes) goes in ordinary follow-up commits, never an amend to keep a stage at one commit.
