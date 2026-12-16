---
title: "feat: Assert Verified companion claim for EmailAddress on the CLAIMS tab"
type: feat
date: 2026-07-02
origin: docs/brainstorms/2026-07-02-claims-assert-email-verified-requirements.md
status: paused
---

# feat: Assert Verified companion claim for EmailAddress on the CLAIMS tab

> **Status: paused, not merged.** U1 and U2 (the Claims tab control, its saving
> and its behavior) were built on 2026-07-03 on the unpushed branch
> `feat/claims-assert-email-verified`; U3 (emitting `email_verified` from the
> QDL) was not started. Kept for a possible later pickup.

## Summary

Add an "Assert Verified" checkbox to the CLAIMS tab for the EmailAddress source
that makes the OA4MP server emit the standard `email_verified` boolean claim,
set to the verified status of the address released in the `email` claim. The
flag is persisted as a second claim constraint (`assert_verified`), so it rides
the existing constraint round-trip with no marshalling, sync, or schema change.
The shared `dynamodb_claims.qdl` is updated to emit the claim, remaining a no-op
for claims that do not carry the flag.

## Problem Frame

`email_verified` is a standard OIDC claim relying parties expect paired with
`email`, but the plugin cannot emit it. The only verified-related control on the
CLAIMS tab today is a filter (constraint `verified`) deciding which addresses
release. The DynamoDB record already stores per-email `cm_verified`, and
`dynamodb_claims.qdl` already reads it for filtering, so the status exists
end-to-end and only needs surfacing as its own claim. This work is a bounded
extension of existing patterns: a claim constraint plus a QDL handler branch,
both mirroring code that already exists beside the change.

The dominant risk in this codebase is writer-vs-comparator drift — a value that
marshals but does not round-trip through unmarshalling and sync comparison makes
every client edit falsely report "out of sync" (documented repeatedly under
`docs/solutions/logic-errors/`). The persistence decision below is driven by
neutralizing that risk.

---

## Requirements

Carried from the origin requirements doc (`see origin`); IDs match origin R-IDs.

**CLAIMS tab UI**

- R1. The "Assert Verified" element shows only for the EmailAddress source,
  immediately after the existing Verified control.
- R2. Checkbox, default unticked, label "Assert Verified", description "Assert
  the standard email_verified claim along with this claim"; the form conveys the
  control adds the companion claim (does not filter releases) and currently
  takes effect only for DynamoDB-backed clients.
- R3. While ticked, the Selector is set to "First value found" and locked;
  reverts from "All values found"; unticking re-enables it and restores its
  pre-tick value.
- R4. While ticked, Multiple Value Format is unset and hidden; unticking
  restores it to its pre-tick value.
- R5. Edit-page load for a claim already saved with the flag on renders the
  locked/hidden state on initial load, not only on change.
- R6. When ticking would convert an existing "All values found" mapping to
  single-value, the UI warns before save.
- R7. Changing Source away from EmailAddress clears the Assert Verified state.

**cfg and QDL**

- R8. When ticked, the marshalled cfg carries the signal into the
  `dynamodb_claims.qdl` args for that claim mapping.
- R9. When signalled, the QDL emits `email_verified` set to the `cm_verified`
  boolean of the released address; the released address is first-in-stored-order
  (ordering not currently guaranteed).
- R10. First-value selection operates on the candidate email record (retaining
  `cm_verified`), not on a projected address-string list, so `email_verified`
  binds to the same record that produced the released address.
- R11. `email_verified` is independent of the Verified filter and reflects the
  released address's true status; if no email is released, no `email_verified`
  is emitted.
- R12. `email_verified` is emitted as a JSON boolean, not a string.

**Migration and compatibility**

- R13. Assert Verified defaults off for all existing clients.
- R14. The updated QDL behaves identically to today for claim mappings without
  the signal.
- R15. A claim untouched since the enhancement marshals identically to
  pre-enhancement. A pre-feature claim that is later edited gains an
  `assert_verified='false'` constraint row, so its cfg is no longer strictly
  byte-identical — but the marshaller and the sync comparator update together and
  the QDL treats `'false'` as a no-op, so no client falsely reports out of sync
  and no bulk re-push is required.

---

## Key Technical Decisions

- KTD1. Persist "Assert Verified" as a second claim constraint —
  `constraint_field = 'assert_verified'`, `constraint_value = 'true'|'false'` —
  not a new `oa4mp_client_claims` column. Constraints already round-trip
  symmetrically: marshalling nests them under `claim_constraints`
  (`Model/Oa4mpClientOa4mpServer.php` ~lines 860-878), unmarshalling reads them
  back (~1854-1865), and sync normalization sorts and compares them
  order-independently on both sides (~471-528), with no per-`constraint_field`
  special-casing. This needs zero changes to the three round-trip sites this
  codebase repeatedly breaks, needs no schema migration, and makes R13/R15
  automatic — an existing claim simply has no `assert_verified` constraint.
  (`see origin` Key Decisions; the new-column alternative is in Alternatives.)

- KTD2. Store the constraint value as the strings `'true'`/`'false'`, never
  `'0'`/`''`. Both strings are non-empty, so the value survives the controller's
  `array_filter` (drops constraints missing field or value), the marshalling
  `!empty()` emit guard, and the sync normalization identically in both the on
  and off states. This sidesteps the `empty()`-drops-`false` hazard that a
  boolean column would hit (`see` learnings:
  `docs/solutions/logic-errors/oa4mp-dynamo-config-hasone-phantom-null-array-2026-06-30.md`).

- KTD3. The QDL must select the candidate email *record* first, then read both
  `cm_address` and `cm_verified` from it. `handle_email_address` currently
  projects candidates to bare `cm_address` strings before first-value selection,
  discarding the verified flag; emitting the released address's real status
  requires reordering so selection keeps the record (R10). `email_verified` is
  computed from the first candidate record's `cm_verified` regardless of the
  mapping's `claim_value_selection`, so the value stays defined and deterministic
  even in the off-UI state where a persisted `assert_verified` rides a claim set
  to `all` — the U2 client-side lock is a convenience, not the guarantee.

- KTD4. `email_verified` is emitted as a real QDL boolean derived from the
  selected record's `cm_verified`. The QDL reads the `assert_verified` signal
  and every other new arg with an explicit default (absent → do not assert), so
  a pre-update cfg or a claim without the flag produces today's exact output
  (R11, R14; guards against the swallowed-missing-key class in
  `docs/solutions/logic-errors/oa4mp-cfg-unmarshall-swallowed-typeerror-2026-05-12.md`).

- KTD5. Render the hidden `Oa4mpClientClaimConstraint.2.id` field inside the
  edit-mode guard, mirroring the existing `Oa4mpClientClaimConstraint.1.id`
  (`View/Oa4mpClientClaims/fields.inc` ~line 77). Without it, CakePHP's
  `saveAssociated` INSERTs a duplicate constraint row on every edit
  (`see` learnings:
  `docs/solutions/logic-errors/oa4mp-admin-client-hasone-duplicate-insert-2026-06-30.md`).

- KTD6. Reuse the existing constraint checkbox pattern verbatim: a display-only
  `<input type="checkbox">` paired with a hidden field that carries the value,
  configured by a `configureConstraint2` cloned from `configureConstraint1`
  (`fields.inc` ~511-549). Its stored-value-vs-default logic round-trips the
  checkbox state on edit and initial load, which is what satisfies R5.

- KTD7. The companion claim is always the fixed key `email_verified`, emitted for
  any asserting EmailAddress mapping regardless of the mapped `claim_name`.
  Custom-named email claims are supported — some relying parties carry the email
  value under a non-`email` claim name, and strict OIDC `email`/`email_verified`
  pairing is not a goal (extends origin R7 per product direction). When more than
  one EmailAddress mapping on a client asserts, the first in `claim_mappings`
  order sets `email_verified` and later mappings do not overwrite it; configuring
  multiple asserting EmailAddress mappings is discouraged because `email_verified`
  is a single shared claim.

---

## High-Level Technical Design

The flag is one value flowing through the existing claim round-trip; the only
new code is the view control, the QDL emit branch, and the constraint definition
that carries it. Marshalling, unmarshalling, and sync comparison are unchanged —
the constraint travels through them as data.

```mermaid
flowchart TB
  CB["Assert Verified checkbox<br/>(fields.inc)"] --> HID["hidden Constraint2 value<br/>'true' / 'false'"]
  HID --> SAVE["saveAssociated<br/>(Oa4mpClientClaimsController)"]
  SAVE --> ROW["oa4mp_client_claim_constraints row<br/>field='assert_verified'"]
  ROW --> M["marshal → claim_constraints<br/>(unchanged)"]
  M --> CFG["cfg args → dynamodb_claims.qdl"]
  CFG --> QDL["handle_email_address:<br/>select record, read cm_verified"]
  QDL --> CLAIM["email_verified boolean in token"]
  ROW -. "round-trip (unchanged)" .-> U["unmarshal + sync compare"]
  CFG -. echoed back .-> U
  U -. "equal → no drift" .-> ROW
```

---

## Implementation Units

### U1. Render the Assert Verified control and its persistence wiring

- Goal: Add the checkbox to the EmailAddress claim form, persisted as the
  `assert_verified` constraint, round-tripping its checked state on edit/load.
- Requirements: R1, R2, R5 (initial render of persisted state), R8 (marshalled
  cfg carries the signal), R13 (defaults off). R15 (flag-off claims marshal
  identically) is satisfied automatically by the constraint persistence
  mechanism (KTD1) — no additional code.
- Dependencies: none.
- Files:
  - `View/Oa4mpClientClaims/fields.inc` — add a `constraint2` slot: `<li>` markup
    (hidden `Oa4mpClientClaimConstraint.2.constraint_field`, hidden
    `.2.constraint_value`, display-only checkbox) positioned after the
    `constraint1` (Verified) block; add `constraint2` to `FIELD_SELECTORS`, to
    the EmailAddress `showFields`, to `resetDynamicFields`, and to the
    `applySourceModel` configure sequence; add a `configureConstraint2` cloned
    from `configureConstraint1`; set `constraint2Field = 'assert_verified'`,
    `checkedValue='true'`, `uncheckedValue='false'`, `defaultChecked=false` in
    the EmailAddress config `defaults`; render the hidden
    `Oa4mpClientClaimConstraint.2.id` inside the edit-mode (`$e`) guard beside
    the existing `.1.id`; add `unlockField` calls for
    `Oa4mpClientClaimConstraint.2.constraint_field` and `.2.constraint_value`
    beside the existing constraint-1 unlocks (~lines 84-85) so the JS-toggled
    hidden values do not trip the CakePHP `SecurityComponent` black-hole that
    would otherwise reject the entire claims POST; add a `resetConstraint2UI`
    helper mirroring `resetConstraint1UI` so `resetDynamicFields` clears the
    checkbox.
  - `Lib/lang.php` — add label "Assert Verified" and the description string
    "Assert the standard email_verified claim along with this claim. This claim
    is asserted only for DynamoDB-backed clients." under the constraint-control
    key convention (`pl.oa4mp_client_co_oidc_client.claimconstraint2.fd.*`),
    ASCII only.
- Approach: Follow KTD5 and KTD6. The checkbox is display-only; the hidden field
  carries `'true'`/`'false'` (KTD2). The `assert_verified` `constraint_field` is
  written by `applyDefaults`, matching how `constraint1` writes `'verified'`.
  Because persistence is a constraint row, no model/schema change is needed.
- Patterns to follow: the `constraint1` "Verified" control end-to-end
  (`fields.inc` config block ~159-184, markup ~1094-1147, `configureConstraint1`
  ~511-549, hidden id ~77); constraint save via `saveAssociated`
  (`Controller/Oa4mpClientClaimsController.php` add ~69-95, edit ~255-282).
- Test scenarios:
  - Covers R1. Selecting EmailAddress shows the Assert Verified control after
    Verified; selecting any other source hides it.
  - Covers R2. Control renders unticked by default with the specified label and
    description text.
  - Covers R5. Editing a claim saved with `assert_verified='true'` renders the
    checkbox ticked on load; one saved `'false'` (or with no constraint) renders
    unticked.
  - Saving a ticked control persists exactly one `assert_verified` constraint
    row; saving unticked persists `'false'` (or no row) — never a duplicate row
    across two consecutive edits (KTD5).
  - Saving an EmailAddress claim with the new control rendered succeeds — the
    POST is not rejected by `SecurityComponent` (regression guard for the
    `unlockField` calls).
  - Covers R8. After saving a ticked claim, the marshalled cfg (the
    `claim_mappings`/`claim_constraints` args sent to OA4MP) contains the
    `assert_verified` entry, confirming the signal reaches the QDL-facing
    structure end-to-end — not just the database row.
- Execution note: this repo has no runnable PHPUnit harness wired
  (`Test/Case`, `Test/Fixture` dirs exist but no runner config); treat the test
  scenarios as the manual verification checklist and author fixtures/cases where
  a future harness can pick them up.
- Verification: on the claims edit page, ticking then saving yields one new
  `assert_verified` constraint row; re-editing shows the box still ticked; a
  second save does not add a duplicate row.

### U2. Assert Verified interaction behavior

- Goal: When the box is ticked, lock the Selector to first-value and hide
  Multiple Value Format; restore both on untick; warn before narrowing an
  existing multi-value mapping; clear state on source change; apply the same
  lock/hide on initial load.
- Requirements: R3, R4, R5, R6, R7.
- Dependencies: U1.
- Files:
  - `View/Oa4mpClientClaims/fields.inc` — add an `onChange` callback for
    `constraint2` (registered in `constraintCallbacks`, invoked by
    `configureConstraint2` like `namePrimary` is by `configureConstraint1`) that
    caches the current Selector and Multiple Value Format values, then
    `setValueSelection('first')`, `lockValueSelection`, and hides/unsets Multiple
    Value Format on check; unlocks and restores the cached values on uncheck.
    Call this callback with the loaded checked state during `configureConstraint2`
    so the locked/hidden state renders on initial load (R5). When the pre-tick
    Selector was "All values found", show a blocking confirm *before* running the
    lock/hide (R6): on cancel, leave the checkbox unticked and the Selector and
    Multiple Value Format unchanged; on confirm, proceed with
    `setValueSelection('first')`, `lockValueSelection`, and hiding the format
    field. Ensure `resetDynamicFields` / source-change unlocks and restores the
    controls so leaving EmailAddress does not strand a locked Selector (R7).
- Approach: Reuse the existing lock/hide helpers `lockValueSelection`,
  `unlockValueSelection`, `lockMultipleSerialization`,
  `unlockMultipleSerialization` (`fields.inc` ~610-634) and the `namePrimary`
  callback shape (~368-380) that already does lock-and-hide for the Name source.
  Cache pre-tick values in a JS variable (or `data-` attribute) so untick
  restores rather than wipes (R3/R4 — the review flagged silent config loss).
- Patterns to follow: `namePrimary` callback and the T&C source lock behavior in
  `applySourceModel` (`fields.inc` ~858); `configureConstraint1` stored-value
  handling for the load-time path.
- Test scenarios:
  - Covers AE1 (R3). Selector "All values found" + tick → Selector becomes
    "First value found" and disabled; untick → re-enabled and back to "All
    values found".
  - Covers AE2 (R4). Multiple Value Format set to JSON Array + tick → cleared and
    hidden; untick → reappears restored to JSON Array.
  - Covers AE3 (R5). Load an EmailAddress claim already saved ticked → Selector
    locked to first-value and Multiple Value Format hidden before any toggle.
  - Covers R6. Ticking on a mapping currently set to "All values found" shows a
    blocking confirm; on confirm the Selector switches to first-value and the
    format field hides; on cancel the checkbox returns to unticked and the
    Selector stays "All values found" with the format field unchanged.
  - Covers R7. Ticking, then changing Source away from EmailAddress and back,
    leaves the Selector and Multiple Value Format usable (not stuck locked/hidden)
    and the flag cleared.
  - Fresh Add-claim form. Select EmailAddress, tick Assert Verified while the
    Selector and Multiple Value Format still hold their defaults; untick restores
    exactly those pre-tick defaults, not an empty or undefined state.
- Verification: manual walk of the scenarios in the browser, including the R6
  cancel branch and the fresh-add-form restore; the pre-tick Selector/format
  values survive an on/off toggle.

### U3. Emit email_verified from the QDL

- Goal: Update `dynamodb_claims.qdl` so that, when a claim mapping carries the
  `assert_verified` signal, `handle_email_address` emits an `email_verified`
  boolean from the released address's `cm_verified`, while remaining byte-for-byte
  identical for mappings without the signal.
- Requirements: R9, R10, R11, R12, R14.
- Dependencies: U1 (the constraint that produces the arg).
- Target repo: `cilogon-service-config-us` (server config). Path below is
  relative to that repo.
- Files:
  - `roles/oa4mp-server/files/qdl/COmanageRegistry/default/dynamodb_claims.qdl` —
    in `handle_email_address`: `pick` the `assert_verified` claim constraint
    (default absent → do not assert); reorder so first-value selection retains
    the candidate *record* (KTD3) rather than reducing to `cm_address` strings
    before selection; when asserting and an address was released, set the fixed
    key `claims.'email_verified'` to the first candidate record's `cm_verified`
    (a real boolean) — for any asserting EmailAddress mapping regardless of its
    `claim_name`, and independent of `claim_value_selection` (KTD7, KTD3); when
    no address is released, emit nothing (R11). Guard the write so it does not
    overwrite an `email_verified` already set by an earlier asserting mapping
    (first-in-order wins, KTD7).
- Approach: Mirror the existing `verified` constraint read
  (`pick((x.)->x.'constraint_field'=='verified', claim_constraints.)`) with a
  parallel `assert_verified` read. The existing `verified` filter and `type`
  constraint are keyed on different `constraint_field` values, so the new field
  is ignored by today's logic and by a pre-update QDL — R14 holds even before
  deploy. Read the signal with an explicit default so a missing arg never throws
  (KTD4). Do not alter the email-selection or filtering behavior for the
  non-asserting path. Emit the fixed key `email_verified` for any asserting
  EmailAddress mapping regardless of `claim_name` — custom-named email claims are
  supported (KTD7); compute the value from the first candidate record's
  `cm_verified` independent of `claim_value_selection`, so the value is defined
  and deterministic even in the off-UI state where a persisted `assert_verified`
  rides a claim set to `all`; when multiple EmailAddress mappings assert, the
  first in order sets `email_verified` and later ones do not overwrite it.
- Patterns to follow: the current `handle_email_address` constraint handling and
  first/all selection logic; the `verified`-constraint `pick` already in that
  function.
- Test scenarios:
  - Covers AE4 (R9, R11). Released address with `cm_verified` true →
    `email_verified: true`; with the Verified filter relaxed so an unverified
    address releases → `email_verified: false`; no candidate address → no
    `email_verified` claim in the token.
  - Covers AE5 (R10). Multiple candidate emails with mixed `cm_verified` (filter
    relaxed) → the released `email` and the emitted `email_verified` come from
    the same record.
  - Covers KTD7 (custom name). An EmailAddress mapping with a custom `claim_name`
    (e.g. `work_email`) and Assert Verified on still emits the fixed
    `email_verified` key set from its released record.
  - Covers KTD7 (collision). Two asserting EmailAddress mappings emit a single
    `email_verified` set by the first in configuration order; the second does not
    overwrite it.
  - Covers KTD3/KTD7 (off-UI path). A persisted `assert_verified='true'` with
    `claim_value_selection='all'` still yields one `email_verified` read from the
    first candidate record, not one boolean per released address.
  - Covers R12. `email_verified` serializes as a JSON boolean, not the string
    `"true"`.
  - Covers AE6 (R14, R15). A claim mapping with no `assert_verified` constraint
    produces the exact same token as before the QDL change (no `email_verified`,
    unchanged `email`); and re-marshalling that existing client's cfg after
    deploy equals the server's stored cfg, so Sync verification does not block
    editing it.
- Execution note: exercise against a DynamoDB test record with mixed-verified
  emails before deploy — the QDL is shared by every DynamoDB-backed client, so a
  regression here is fleet-wide (see Risks).
- Verification: token output matches each scenario; a client with no
  `assert_verified` constraint emits an unchanged token and re-marshals to a cfg
  equal to the server's stored cfg (no spurious out-of-sync).

---

## Scope Boundaries

- No changes to marshalling, unmarshalling, or sync comparison in
  `Model/Oa4mpClientOa4mpServer.php` — the constraint rides existing machinery
  (KTD1). If review of that code reveals a `constraint_field` allow-list that
  would exclude `assert_verified`, that assumption breaks; research found none.
- The existing Verified filter constraint keeps its current semantics; this work
  does not change which addresses are eligible to release.
- Assert Verified is offered only for the EmailAddress source.

### Deferred to Follow-Up Work

- LDAP-backed clients: `ldap_claims.qdl` is not updated. The checkbox shows and
  persists, and the form discloses it is DynamoDB-only, but no `email_verified`
  is emitted for LDAP-backed clients until a future change (`see origin`).
- Deterministic email ordering for first-value selection (see Open Questions).
- The `schema.xml` duplicate-table-block anomaly (each table is defined twice,
  ~lines 244-261 and 380-397) is untouched because this plan adds no column; a
  cleanup is a separate refactor.

---

## Alternatives Considered

- New boolean column on `oa4mp_client_claims` (`assert_email_verified`, AdoDB
  type `L`). Rejected. It forces edits to three lockstep round-trip sites — the
  unmarshall allow-list (~1829-1866) and both sync-normalization loops (~462-469
  and ~499-506) — which is the exact writer-vs-comparator drift this codebase
  repeatedly ships as "out of sync." It also requires the boolean-to-null
  normalization dance to survive the marshalling `empty()` drop, a schema change
  in both duplicated table blocks, and a decision about NULL-for-existing-rows
  defaults. The constraint approach (KTD1) avoids all of it. The column would be
  marginally cleaner semantically, but not enough to take on the symmetry risk.

---

## Open Questions

- Resolved — `email_verified` and non-`email` claim names. Per product
  direction, `email_verified` is emitted for any asserting EmailAddress mapping
  regardless of `claim_name`: some relying parties carry the email value under a
  custom claim name and still need the verified companion asserted, and strict
  OIDC `email`/`email_verified` pairing is not a goal (see KTD7). The companion
  key is always the fixed `email_verified`. When more than one EmailAddress
  mapping on a client asserts, the first in configuration order sets
  `email_verified` and later ones do not overwrite it; configuring multiple
  asserting mappings is discouraged because `email_verified` is a single shared
  claim.
- Deterministic email ordering (R9). First-value selection takes storage-order
  index 0 with no sort, so once the filter is relaxed to allow false, which
  address is "first" is undefined. Recommendation: document the non-determinism
  now (done in R9) and defer a primary-first sort to follow-up unless a concrete
  need appears.
- Post-deploy verification of existing DynamoDB-backed clients (origin deferred).
  Recommendation: after deploying the QDL, spot-check that an existing client's
  edit page still reports in-sync (it should, since claims without the constraint
  are unchanged) rather than a bulk re-verify.

---

## Risks & Dependencies

- Writer-vs-comparator drift (high, mitigated). The constraint approach adds no
  new round-trip code, which removes the primary vector. Verify by editing an
  existing client after deploy and confirming no spurious "out of sync."
- Shared-QDL blast radius (medium). `dynamodb_claims.qdl` is one artifact for all
  DynamoDB-backed clients; a regression in the reordered selection logic affects
  every client on deploy. Mitigate with the U3 mixed-verified test before deploy
  and the R14 no-op scenario.
- No runnable test harness (medium). `Test/` has scaffolding but no wired runner;
  coverage is manual per the unit scenarios. Standing up a minimal
  constraint-round-trip test for the new flag would be a genuine addition worth
  capturing with `/ce-compound` after it lands.
- Dependency: the DynamoProvisioner writes per-email `cm_verified` as a DynamoDB
  BOOL (`Model/CoDynamoProvisionerTarget.php` in the DynamoProvisioner plugin,
  confirmed); no change needed there.

---

## System-Wide Impact

- Deploy ordering: the plugin change (U1, U2) and the QDL change (U3) are
  independent no-ops until both are present — a claim without the constraint
  emits nothing new, and the constraint is inert until the QDL reads it. Either
  can deploy first without breaking existing clients (R14/R15). The user-visible
  feature is complete only when both are deployed. Recommended sequencing: deploy
  the QDL (U3) before or with the plugin (U1/U2) so an admin cannot enable Assert
  Verified during a window where the un-updated QDL emits no `email_verified` —
  otherwise the control appears to take effect (the Selector locks, and if the
  admin relaxes the Verified filter an unverified address can release) while no
  `email_verified` claim ever appears, with no signal the feature is half-live.
- Sync verification: every DynamoDB-backed client's edit still round-trips
  through constraint comparison; claims without the new constraint compare equal,
  so no existing client is pushed out of sync.

---

## Sources / Research

- Claims view control + jQuery wiring: `View/Oa4mpClientClaims/fields.inc` —
  `constraint1` config (~159-184), constraint markup (~1094-1147),
  `configureConstraint1` (~511-549), `FIELD_SELECTORS` (~344-355),
  `applySourceModel` (~833-866), lock/hide helpers (~610-634), hidden constraint
  id on edit (~77).
- cfg round-trip: `Model/Oa4mpClientOa4mpServer.php` — marshal `claim_constraints`
  (~855-898), unmarshall (~1854-1865), sync normalization both sides (~462-528).
- Save path: `Controller/Oa4mpClientClaimsController.php` — `saveAssociated` with
  constraint `array_filter` (add ~69-95, edit ~255-282), edit contain (~360-368).
- Constraint model: `Model/Oa4mpClientClaimConstraint.php` (`notBlank`
  validation); `Model/Oa4mpClientClaim.php` (`hasMany` constraints).
- Schema: `Config/Schema/schema.xml` (constraints table already present; no
  change; duplicate-block anomaly noted).
- QDL: `cilogon-service-config-us` repo,
  `roles/oa4mp-server/files/qdl/COmanageRegistry/default/dynamodb_claims.qdl` —
  `handle_email_address` reads `cm_verified` and projects to `cm_address` strings
  before selection.
- Learnings:
  `docs/solutions/logic-errors/oa4mp-unmarshall-claim-comparator-drift-2026-05-05.md`
  (three-site lockstep),
  `oa4mp-dynamo-config-hasone-phantom-null-array-2026-06-30.md` (empty()/false
  hazard, shared resolver),
  `oa4mp-admin-client-hasone-duplicate-insert-2026-06-30.md` (hidden id),
  `oa4mp-cfg-unmarshall-swallowed-typeerror-2026-05-12.md` (read cfg key with a
  default).
