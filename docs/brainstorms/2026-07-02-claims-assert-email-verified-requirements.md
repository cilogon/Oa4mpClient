---
date: 2026-07-02
topic: claims-assert-email-verified
title: Assert Verified companion claim for EmailAddress on the CLAIMS tab
status: paused
---

# Assert Verified companion claim for EmailAddress on the CLAIMS tab

> **Status: paused, not merged.** Part of the plan was built on 2026-07-03 on
> the unpushed branch `feat/claims-assert-email-verified` (the Claims tab
> control and its behavior); the QDL change was not started. Kept for a
> possible later pickup.

## Summary

Add an "Assert Verified" checkbox to the CLAIMS tab, shown for the EmailAddress
source, that makes the OA4MP server emit the standard `email_verified` boolean
claim alongside the mapped email claim. The boolean is set to the actual
verified status of the specific email address released, read from the DynamoDB
record by `dynamodb_claims.qdl`. Ticking the box locks the value selector to
first-value and removes the multiple-value format option. Scoped to
DynamoDB-backed clients.

## Problem Frame

`email_verified` is a standard OIDC claim that relying parties expect paired
with `email`, but the plugin has no way to emit it. Today the CLAIMS tab's only
verified-related control for the EmailAddress source is a *filter* — a
constraint that decides which email addresses are eligible to release (by
default, only verified ones). There is no control that asserts the standard
companion `email_verified` claim carrying the true/false status of the released
address. The DynamoDB record already stores a per-email `cm_verified` boolean
(written by the DynamoProvisioner), and the QDL already reads it for filtering,
so the underlying status is available end-to-end and only needs to be surfaced
as its own claim.

## Key Decisions

- **`email_verified` reflects the released email's real status.** The value is
  the `cm_verified` flag of the specific address emitted in the `email` claim —
  chosen over "always assert true" and over "relax the filter as a side
  effect." This is OIDC-correct. The Verified filter bounds the possible values
  of `email_verified`: under the default filter (verified emails only) the
  released email is always verified, so `email_verified` is always `true`;
  emitting `false` requires the admin to relax the Verified filter so an
  unverified address can be released. The two controls are coupled through this
  bound, not independent.

- **DynamoDB-backed clients only; checkbox always shown.** The QDL work targets
  `dynamodb_claims.qdl`. The checkbox appears for every EmailAddress claim; an
  LDAP-backed client persists and sends the flag but its QDL ignores it — a
  documented no-op, not a hidden failure. Gating the checkbox by backing store
  was rejected because that information is not readily available at claim-edit
  time.

- **Persistence mechanism deferred to planning, under a hard round-trip
  constraint.** Whether the flag lives in a new `oa4mp_client_claims` column or
  as a row in the constraint child table is a planning decision, but whichever
  is chosen it must round-trip through claim marshalling, unmarshalling, and
  sync comparison. Marshalling copies all claim columns automatically, while
  unmarshalling and the drift comparison use an explicit key allow-list; a flag
  present on the send path but absent on the compare path makes every edit
  falsely report "out of sync." See Outstanding Questions.

- **Shared-QDL backward compatibility is a hard requirement.** Every
  DynamoDB-backed client's cfg references the same `dynamodb_claims.qdl` by
  path, so deploying the updated file changes behavior for all of them at once.
  The update must be an exact no-op for claim mappings without the signal.

## Requirements

**CLAIMS tab UI**

- R1. The CLAIMS tab shows an "Assert Verified" form element only when the
  Source is EmailAddress, positioned immediately after the existing Verified
  control.
- R2. The element is a checkbox, default unticked, with label "Assert Verified"
  and description "Assert the standard email_verified claim along with this
  claim". The form conveys that Assert Verified adds the companion
  `email_verified` claim and does not itself filter which addresses are
  released, and that it currently takes effect only for DynamoDB-backed clients
  so the checkbox is not a silent no-op on LDAP-backed clients.
- R3. While Assert Verified is ticked, the Selector is set to "First value
  found" and cannot be changed; if it was "All values found" when the box is
  ticked, it reverts to "First value found". Unticking re-enables the Selector
  and restores its pre-tick value, cached client-side while locked.
- R4. While Assert Verified is ticked, Multiple Value Format is unset and its
  form element is hidden. Unticking restores the element to its pre-tick value,
  cached client-side while hidden.
- R5. Opening the edit page for an EmailAddress claim that already has Assert
  Verified enabled renders the Selector locked to "First value found" and
  Multiple Value Format hidden on initial load, applying the same lock-and-hide
  logic as the tick handler rather than reacting only to a change event.
- R6. When ticking Assert Verified would convert an existing "All values found"
  mapping to single-value (per R3), the UI warns the admin that the released
  email claim changes from an array of addresses to a single value before the
  change is saved.
- R7. Changing the Source away from EmailAddress clears the Assert Verified
  state so no stale flag persists on a claim whose source no longer supports
  it.

**cfg and QDL**

- R8. When Assert Verified is ticked, the marshalled cfg carries the signal into
  the `dynamodb_claims.qdl` arguments for that claim mapping.
- R9. When signalled, `dynamodb_claims.qdl` emits the standard `email_verified`
  claim in addition to the mapped email claim, set to the `cm_verified` boolean
  of the specific email address released in the email claim. The released
  address is whichever is first in stored order; that ordering is not currently
  guaranteed, so a deterministic order (for example primary-first) is a planning
  consideration.
- R10. First-value selection for the released address must operate on the
  candidate email record (retaining `cm_verified`), not on a projected list of
  address strings, so `email_verified` is read from the same record that
  produced the released address.
- R11. `email_verified` is independent of the existing Verified filter: it
  reflects the released address's true status. If no email value is released
  (no candidate passes the configured filters), no `email_verified` claim is
  emitted.
- R12. `email_verified` is emitted as a JSON boolean, not a string.

**Migration and compatibility**

- R13. Assert Verified defaults off for all existing clients; no `email_verified`
  is emitted for any existing claim until an admin enables it.
- R14. The updated `dynamodb_claims.qdl` behaves identically to today for claim
  mappings without the signal — no `email_verified` emitted and the email claim
  unchanged.
- R15. Marshalling of claims without the flag produces output identical to the
  pre-enhancement cfg, so existing clients do not falsely report out of sync on
  their next edit and no bulk cfg re-push is required.

## Acceptance Examples

- AE1. **Covers R3.** Selector is "All values found"; admin ticks Assert
  Verified. Selector switches to "First value found" and is disabled. Admin
  unticks; the Selector becomes changeable again and returns to "All values
  found", its pre-tick value.
- AE2. **Covers R4.** Multiple Value Format is set to JSON Array; admin ticks
  Assert Verified. Multiple Value Format is cleared and hidden. Admin unticks;
  the element reappears restored to JSON Array, its pre-tick value.
- AE3. **Covers R5.** Opening the edit page for an EmailAddress claim already
  saved with Assert Verified on shows the Selector locked to "First value found"
  and Multiple Value Format hidden on initial load, before the admin touches the
  checkbox.
- AE4. **Covers R9, R11.** A released email with `cm_verified` true yields
  `email_verified: true`. With the Verified filter relaxed so an unverified
  address is released, `email_verified: false`. With no candidate email, no
  `email_verified` claim appears in the token.
- AE5. **Covers R10.** With multiple candidate emails of mixed `cm_verified`
  status (Verified filter relaxed), the address released in the `email` claim
  and the emitted `email_verified` value come from the same underlying record,
  not from independently selected entries.
- AE6. **Covers R14, R15.** An existing email claim with no Assert Verified
  flag, after the updated QDL is deployed, emits no `email_verified` and an
  unchanged email claim; re-marshalling its cfg matches the server's stored cfg,
  so Sync verification does not block editing it.

## Scope Boundaries

- LDAP-backed clients: the LDAP claims QDL is not updated in this work. The
  checkbox still shows and persists for such clients but has no effect until a
  future update; the CLAIMS form surfaces this limitation inline (R2) so the
  no-op is disclosed to the admin rather than silent — deferred, not silently
  broken.
- Assert Verified is offered only for the EmailAddress source; no companion-claim
  behavior is added for other sources.
- The existing Verified filter constraint keeps its current semantics; this work
  does not change which emails are eligible to release.

## Dependencies / Assumptions

- The DynamoDB user record stores per-email verified status as a `cm_verified`
  BOOL inside each map of the `cm_emailAddresses` list, written by the
  DynamoProvisioner (`Model/CoDynamoProvisionerTarget.php` in the
  DynamoProvisioner plugin). `dynamodb_claims.qdl` already reads this flag for
  filtering.
- Every DynamoDB-backed client's cfg loads `dynamodb_claims.qdl` by the shared
  path `COmanageRegistry/default/dynamodb_claims.qdl`; updating that file
  affects all such clients on deploy.
- The claims view already has lock-and-hide helpers for the value selector and
  serialization (used by the Name "primary" and Terms and Conditions sources),
  which R3, R4, and R5 can reuse rather than inventing new UI logic.

## Outstanding Questions

**Deferred to planning**

- Persistence mechanism for the flag: a new `oa4mp_client_claims` column versus a
  row in the constraint child table. The choice must satisfy the round-trip
  symmetry constraint in Key Decisions. The constraint-table option inherits the
  existing constraint round-trip machinery for free; a new column requires
  adding the key to the unmarshall allow-list and the sync-compare normalizer,
  and storing `true`/`false` strings (never `0`/empty, which PHP `empty()` drops
  during marshalling).
- If a new column is chosen, the schema-migration mechanics and default-off
  backfill for existing rows.
- Whether to proactively re-verify or re-sync existing DynamoDB-backed clients
  after the updated QDL is deployed, as a deployment-verification step.

## Sources / Research

- Claims view and existing conditional-field logic:
  `View/Oa4mpClientClaims/fields.inc` — Source select (`source_model`), the
  Verified filter as constraint 1, Selector (`claim_value_selection`), Multiple
  Value Format (`claim_multiple_value_serialization`), and the
  `applySourceModel` / lock-and-hide jQuery pattern.
- Claim model and schema: `Model/Oa4mpClientClaim.php`,
  `Config/Schema/schema.xml` (`oa4mp_client_claims`,
  `oa4mp_client_claim_constraints`) — no boolean column exists on the claim
  today.
- cfg marshalling and round-trip: `Model/Oa4mpClientOa4mpServer.php` —
  `oa4mpMarshallCfgQdl` (copies claim columns into `claim_mappings` args),
  `oa4mpUnMarshallCfgQdlv3` (explicit per-key allow-list), and the
  sync-comparison normalization.
- QDL claim source (separate `cilogon-service-config-us` repo):
  `roles/oa4mp-server/files/qdl/COmanageRegistry/default/dynamodb_claims.qdl` —
  `handle_email_address` reads per-email `cm_verified` and reduces candidates to
  `cm_address` strings before selection.
- DynamoDB record shape (separate DynamoProvisioner plugin):
  `Model/CoDynamoProvisionerTarget.php` and `README.md` — `cm_emailAddresses`
  list of maps, each with `cm_address`, `cm_type`, `cm_verified`.
- Prior related learnings: `docs/solutions/logic-errors/` —
  `oa4mp-dynamo-config-hasone-phantom-null-array-2026-06-30.md` and the
  writer-vs-comparator symmetry docs it links, which motivate the round-trip
  constraint on the persistence mechanism.
