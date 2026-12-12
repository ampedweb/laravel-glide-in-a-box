# Architecture decision records

An architecture decision record (ADR) records one significant decision about this package: the context that forced
it, the choice made, and the consequences that follow. ADRs explain why the code has its current shape. They are for
contributors, so they live outside the published site in `docs/static-site/`.

`AGENTS.md` states when a change warrants an ADR and when it does not.

## Files

- One decision per file, named `NNNN-kebab-case-title.md`, for example `0001-own-symfony-response-factory.md`.
- Numbers start at `0001` and increase by one. A number is never reused, even if its ADR is later superseded.
- Plain Markdown with no front matter.

## Status

Each ADR has one status:

- **Proposed**: written and under review, not yet agreed.
- **Accepted**: agreed and in force.
- **Deprecated**: no longer in force, with nothing replacing it.
- **Superseded by NNNN**: replaced by the ADR numbered `NNNN`.

Once an ADR is accepted, its Context, Decision and Consequences are not edited. A changed decision is a new ADR that
supersedes the old one, and the only edit to the old one is its status line. Typing and broken-link fixes are the
exception.

## Template

```markdown
# NNNN. Title of the decision

## Status

Proposed

## Date

YYYY-MM-DD

## Context

What forces the decision: the problem, the constraints, and the options that were weighed, with the reason each
rejected option lost.

## Decision

What was chosen, stated in the active voice: "We will ...".

## Consequences

What becomes easier, what becomes harder, and what the decision now requires of future changes.
```
