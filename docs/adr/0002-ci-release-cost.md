# ADR-0002: Selective CI and manual releases

- **Status:** Accepted

## Context

Running every check on every push wastes CI time. Skipping essential checks would let regressions through.

## Decision

- Run CI only for pull requests to `main`.
- Select backend, frontend and Docker checks from the changed files.
- Cancel runs for superseded commits.
- Give workflows read-only permissions and no secrets.
- Never deploy or call a paid provider from CI.

A final job always reports a result, so skipped checks do not leave a pull request waiting.

## Consequences

Documentation changes finish quickly. Path rules must be updated when files move. Releases remain a manual step.
