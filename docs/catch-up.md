# Catch-up record

This edition started from release 7.0.0 of the Registry 4 edition, which
lives on `main` of `cilogon/Oa4mpClient` and keeps changing. This file records
every change merged to `main` after 7.0.0 and what this edition did about it.
It is level with `main` when every change has a row and no row is pending.

`bin/catch-up-check.php` checks this file against `main`:

    git fetch upstream
    php bin/catch-up-check.php upstream/main

It lists every commit on `main`'s first-parent history after 7.0.0 (each pull
request's merge commit, and any commit pushed to `main` directly) and fails
when one has no row or more than one, when a row is pending or has any other
status than the three below, when a row cites the wrong pull request or gives
no Registry 5 change or reason, or when a row names no such change. The
maintainer confirmed on 2026-12-14 (cilogon/Oa4mpClient#97) that the release
gate keeps all of these refusals, including the four the port plan did not
list (a duplicate row, a wrongly cited pull request, a row with no change or
reason, a row naming no change on `main`). It names separately every change
that touched `cfg_contract.json`, which both editions share: the same change,
with the same `contract_version`, belongs here too.

The check must pass before the subscriber first sees this edition and before
any Registry 5 release is tagged (see `docs/release-checklist-registry5.md`).
In CI it runs on every pull request and reports without gating.

## Statuses

- `ported`: this edition carries the change. The last column names the
  `registry-5` pull request (`cilogon/Oa4mpClient#N`) once merged, or the
  branch with "merge pending" until then.
- `not-applicable`: the change does not apply to Registry 5. The last column
  says why.
- `pending`: not yet ported or decided. Allowed between releases, never at
  one.

## Adding a row

When a pull request merges to `main`, add one row: the first seven or more
characters of its merge commit, the pull request owner-qualified, the status,
and the Registry 5 change or the reason it does not apply. Keep rows in the
order the changes merged. Do not put a `|` inside a cell.

## Record

| Merge | Pull request | Status | Registry 5 change or reason |
|---|---|---|---|
| 441e741 | cilogon/Oa4mpClient#87 | ported | The Parity exporter and its fixtures, test infrastructure only on `main`. This edition already consumes those fixtures; `tests/Parity` was re-synced from merged `main` with `bin/parity-sync.php` (the fixtures are byte-identical, only `tests/Parity/SOURCE` changed) in cilogon/Oa4mpClient#95. |
