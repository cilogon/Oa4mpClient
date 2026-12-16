---
title: DynamoDB Key Claim Collision - Plan
type: fix
date: 2026-11-10
topic: dynamodb-key-claim-collision
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-brainstorm
execution: code
---

# DynamoDB Key Claim Collision - Plan

## Goal Capsule

- **Objective:** An OIDC client backed by DynamoDB can populate `sub`, or whatever claim its DynamoDB configuration uses to find the user, from the user's record, and its users still get tokens, refresh them and call userinfo (cilogon/Oa4mpClient#67).
- **Means:** `dynamodb_claims.qdl` saves the original key claim value in a reserved copy claim and finds the user by that copy. The plugin refuses a configured claim with the reserved name, and warns about it in the browser first (KD1-KD5, KTD1-KTD7).
- **Product authority:** The project maintainer.
- **Execution profile:** Two deliverables.
  - **QDL deliverable.** A drop-in `dynamodb_claims.qdl` built from the `us-east-2-dev` HEAD of `cilogon-service-config-us`, and a new QDL test file. That repository's `origin` is canonical, so both are handed to the maintainer as files and never pushed. `us-east-2-dev` is the only branch this work reads or targets. The team syncs the other tier branches, Sydney's included, by hand.
  - **Plugin deliverable.** One Oa4mpClient pull request from the `skoranda-agent` fork, per AGENTS.md "Git, Remotes, and Pushing".
- **Stop conditions:** Stop and ask in any of these cases:
  - a unit would change the claims or the allow or deny result for a client without a collision;
  - the QDL conformance check reports a new failure;
  - the full suite cannot reach `ALL_TESTS_PASSED`.
- **Finisher:** `ce-work` builds both deliverables and opens the plugin PR. The maintainer applies the QDL to `us-east-2-dev`, tests it on DEV and TEST (including AE9), promotes it, and merges the PR.
- **Open blockers:** None.

---

## Product Contract

Product Contract preservation: changed R9 and AE10, which the user added after the brainstorm review (a browser-side warning that blocks Save). The execution profile now names only `us-east-2-dev`, per the user. The two planning questions are resolved by KTD3 and KTD5.

### Summary

When a client configures a claim with the same name as its DynamoDB key claim, the DynamoDB claims script first saves the original value in a claim named `cilogon_<key claim>`, which is `cilogon_sub` in the usual case. It then uses that saved value to find the user in every phase. The saved claim cannot be overwritten by configuration. The Claims tab refuses the reserved name, and its form warns about the name and blocks Save before the admin submits it.

### Problem Frame

`dynamodb_claims.qdl` finds the user's DynamoDB record by a key built from the claim named in the client's `partition_key_claim_name`. That is conventionally `sub`, though the plugin sets no default and each DynamoDB configuration chooses its own. The plugin runs the script at `post_auth`, `post_token`, `post_refresh` and `post_user_info`. Only `post_auth` starts from the authenticated subject. OA4MP saves the claims at the end of `post_auth`, and the later phases start from that saved copy.

A subscriber configured a claim named `sub` carrying the user's ePPN. At `post_auth` the script found the user, then replaced `sub` with the ePPN. At `post_token` it built the key from the ePPN, found no record, and refused the user with "User has no CO Person record". TEST logs from two probe runs confirmed this sequence. The same failure follows from any configured claim whose name equals the client's key claim, and today such a client cannot work at all.

Research ruled out other places to keep the original subject. OA4MP does not expose the authenticated username to scripts, and it never saves `xas.` back from a script; `xas.` is client-supplied input anyway. The findings are in `docs/grounding/issue-67-original-sub-across-phases.md`.

### Key Decisions

- KD1. **Keep the original key value in a released copy claim.** (session-settled: user-directed -- chosen over an access-token payload stash, an OA4MP change exposing the username, and a second DynamoDB key template: it works today with no OA4MP or cfg change, and releasing the copy claim to clients that request `org.cilogon.userinfo` is acceptable.) Governs R1-R4.
- KD2. **Cover every key claim, not only `sub`.** (session-settled: user-directed -- chosen over handling `sub` only, and over handling `sub` in the QDL while the plugin refuses other collisions: one QDL change fixes the whole class the issue describes.) Governs R1, R2.
- KD3. **Protect the copy in both places.** (session-settled: user-directed -- chosen over protecting it only in the QDL, only in the plugin, or not at all: the QDL protects every plugin version on a tier, and the plugin tells the admin why the name is refused.) Governs R4, R7.
- KD4. **Make the copy only when a collision exists.** Clients whose configured claims do not collide with the key claim never receive the copy claim, so nothing new is released to them. Governs R1, R5.
- KD5. **Warn in the browser as well, without relying on it.** (session-settled: user-directed -- chosen over a server-side refusal alone: a visible warning that blocks Save is the better experience, while R7 stays the real guard.) Governs R9.

### Requirements

**Finding the user (QDL)**

- R1. A client has a collision when its configured claims include one named the same as its `partition_key_claim_name`. For such a client, the script sets `cilogon_<partition_key_claim_name>` from the key claim's current value before it looks the user up. At `post_auth` it always does this, replacing any value already present, because that is the phase that starts from the authenticated subject. In later phases it does this only when the copy claim is not yet defined.
- R2. For a client with a collision, the script builds the DynamoDB key from the copy claim instead of from the key claim.
- R3. After `post_auth`, the copy claim keeps its value for the rest of the flow, through every later phase and refresh.
- R4. For a client with a collision, the script never writes a configured claim named `cilogon_<partition_key_claim_name>`; it skips that claim and logs that it did.
- R5. For a client with no collision, the script behaves exactly as it does today: it defines no copy claim, ignores any claim already named like one, and writes a configured claim of that name as it does now.

**Compatibility and rollout**

- R6. The QDL change only adds behavior: every cfg an already-deployed plugin version emits produces the same claims and the same allow or deny result as before, unless it has the collision.
- R7. The Oa4mpClient Claims tab refuses to save a claim named `cilogon_<key claim>`, where the key claim is the `partition_key_claim_name` of the DynamoDB configuration that applies to the client, and tells the admin the name is reserved.
- R8. The QDL change reaches each tier (DEV, TEST, PROD, and Sydney) before any plugin release that depends on it. R7 and R9 do not depend on it and may ship in either order.

**Claims form (plugin)**

- R9. When the name typed into the Claims form equals the client's reserved name, the form shows a visible warning that the name is reserved and disables Save until the name changes.

### Acceptance Examples

- AE1. **Covers R1, R2, R3.** Given a client whose key claim is `sub` and which configures `sub` from the user's ePPN, when a user logs in, exchanges the code and later refreshes, then each step finds the user, the ID token's `sub` is the ePPN, and `cilogon_sub` holds the CILogon subject.
- AE2. **Covers R1, R3.** Given a client whose users already hold refresh tokens, when an admin adds a `sub` claim and a user then refreshes, then the refresh finds the user. The stored `sub` is still the original, so it is copied before the configured value replaces it.
- AE3. **Covers R4.** Given a client that configures both `sub` and a claim named `cilogon_sub`, when a user logs in, then `cilogon_sub` holds the CILogon subject, the configured `cilogon_sub` is not applied, and the log records the skip.
- AE4. **Covers R5.** Given a client whose configured claims do not include its key claim, when a user logs in, then the issued claims are identical to today's and contain no `cilogon_` copy claim.
- AE5. **Covers R2.** Given a client whose key claim is `eppn` and which configures a claim named `eppn`, when a user exchanges the code, then the user is found by `cilogon_eppn`.
- AE6. **Covers R7.** Given a client whose applicable DynamoDB configuration uses `sub` as its key claim, when an admin saves a claim named `cilogon_sub`, then the save is refused with a message that the name is reserved.
- AE7. **Covers R5.** Given a client that configures a claim named `cilogon_sub` but no claim named `sub`, when a user logs in and exchanges the code, then the user is found by `sub` as today and the configured `cilogon_sub` is released as today.
- AE8. **Covers R1, R2.** Given a client whose `sub` claim arrives at `post_auth` alongside a `cilogon_sub` that something else already wrote, when the user logs in, then the copy is replaced with the authenticated `sub` and later phases find the user's own record.
- AE9. **Covers R1-R3.** Given a strict-scopes client that configures `sub` and does not request `org.cilogon.userinfo`, when a user logs in, exchanges the code, refreshes and calls userinfo, then each step finds the user.
- AE10. **Covers R9.** Given a client whose key claim is `uid`, when an admin types `cilogon_uid` into the claim name, then a warning appears under the field and Save is disabled. Changing the name back to anything else hides the warning and enables Save again.

### Scope Boundaries

- Flows that began before the QDL change is deployed may already hold the overwritten key value. They keep failing as today until the user logs in again; no repair is attempted.
- Accepted: when an admin deletes or renames the colliding claim, users in flows that began while it existed are refused until they log in again.
  - Their stored claims still hold the overwritten key value, and without a collision the script builds the key from it (R5), so refreshes and userinfo calls find no record.
  - A fresh login works.
  - Using the copy whenever it is present was considered and declined.
- Accepted residual risk: suppose a client already released a configured `cilogon_sub`, and an admin then adds a colliding `sub`.
  - Refreshes in flows that began earlier use that stored value as the lookup key.
  - They fail, or, if the value equals another user's key, load that user's record, until the next login. The `post_auth` rule in R1 then repairs the copy.
  - The wrong-record case needs the configured claim's source to hold another user's key value.
- The LDAP claims script, Named configurations' own QDL, and token exchange (`post_exchange`, which the plugin does not run the script in) are out of scope.
- The plugin does not refuse a configured claim named the same as the key claim. That collision is the supported case.
- Considered and not built:
  - **No refusal when a DynamoDB configuration's key claim changes.** Changing `partition_key_claim_name` can make an existing claim reserved without any warning. The QDL skip (R4) still protects the copy, so the cost is a claim that silently stops being released. Evidence that admins change key claims on live clients would justify a check on the DynamoDB configuration forms.
  - **No refusal on the legacy LDAP-to-claim migration.** `toClaim()` in `Model/Oa4mpClientCoSearchAttribute.php` copies legacy return names, and nothing creates new search attributes any more. R4 covers the improbable case of one already named `cilogon_<key>`.

### Dependencies / Assumptions

- Unverified assumption: the OA4MP server releases `cilogon_<key claim>` under the same rule as other non-standard claims, so a client receives it only when it has and requests `org.cilogon.userinfo`. The plugin's only reference to this rule is dialog text (`Lib/lang.php:345`), and the plugin itself does not filter claims, so the rule lives in the server. The user accepted releasing the copy on these terms.
- R2 and R3 depend on the copy claim surviving from `post_auth` to later phases for every client, including strict-scopes clients without `org.cilogon.userinfo`. The TEST probes only showed this for `sub`, which OA4MP always keeps. The OA4MP source suggests it holds for any claim:
  - `HandlerRunner.doAuthClaims` runs the strict-scopes filter (`IDTokenHandler.restrictiveFinish`) before saving claims only when the ID-token handler has claim sources.
  - The plugin gives DynamoDB clients a QDL script and no claim sources.
  - So the full claim set is saved at `post_auth`, and the filter only trims each issued token. AE9 checks this.
- The plugin's `exec_phase` list (`Model/Oa4mpClientOa4mpServer.php:1894-1898`) and the claim persistence across phases stay as observed on OA4MP v6.0 on TEST.
- QDL changes deploy per tier and serve every subscriber's plugin version at once, which is why R6 and R8 exist.

### Outstanding Questions

- Deferred to Implementation: the maintainer confirms AE9 on TEST with a colliding strict-scopes client that does not request `org.cilogon.userinfo`, because the persistence evidence for that case comes from reading the source only. Run it before the QDL is promoted to PROD.

### Sources / Research

- `docs/grounding/issue-67-original-sub-across-phases.md`: OA4MP state persistence across phases, with file:line evidence.
- `dynamodb_claims.qdl` on `us-east-2-dev` at `dbf4cff`:
  - The key is built at lines 122-130 and read at line 134.
  - Configured claims are written later, by the main loop at lines 1062-1068.
  - `claim_mappings.` is first assigned at line 355, after the gates.
- `Model/Oa4mpClientClaim.php:62-66`: the only rule on a claim's name today is that it is not blank.
- `Model/Oa4mpClientDynamoConfig.php:94`: `partition_key_claim_name` is a per-configuration field.

---

## Planning Contract

### Key Technical Decisions

- KTD1. **The new QDL logic runs at the top level, in a marked region, not inside a `define[]`.**
  - The local `qdl-run` (QDL 1.6.2.3) gives functions their own scope: a `define[]` body cannot read script-level variables, and a write to `claims.` inside one changes only a local copy. The production handlers depend on OA4MP's embedded interpreter behaving otherwise.
  - Top-level code behaves the same under both interpreters, so a harness that lifts the region and runs it locally proves what OA4MP will run.
  - New `// BEGIN partition key copy` and `// END partition key copy` markers enclose everything from the template read (line 122) through the key build (ending at line 130).
    - Inside are the two existing reads, their two log lines, the new collision and copy logic, and the key build, now choosing the copy on a collision.
    - No key assignment survives outside the region, so the lifted text is exactly the code that builds the production key.
  - Implements R1, R2, R5.
- KTD2. **The skip for a configured copy-named claim lives in the main loop, in its own marked region.**
  - The guard goes before `dispatch_claim_mapping` is called, at lines 1062-1068, not inside that function, for the same scoping reason as KTD1.
  - The loop gets `// BEGIN claim dispatch` and `// END claim dispatch` markers. The harness can then lift it with a recording stub for `dispatch_claim_mapping`.
  - Implements R4, R5.
- KTD3. **The QDL is tested by a sibling harness, `roles/oa4mp-server/tests/qdl/test_partition_key_copy.qdl`.**
  - It reuses the extract-and-`interpret` pattern of `test_authorization_gates.qdl`: find the markers, wrap the region in a function that takes `config_params.`, `claims.` and `exec_phase`, and return the key and the claims.
  - Fixtures use the types OA4MP actually supplies: strings for claim values and the phase, and the `claim_mappings` list shape the plugin emits (`docs/solutions/integration-issues/oa4mp-group-gate-string-group-id-never-matches.md`).
  - Covers R1-R5.
- KTD4. **QDL reads stay inside the declared vocabulary.**
  - `bin/qdl-conformance.php` fails closed on any read off `config_params.`, `claim_mapping.` or `x.` that is not a quoted literal, `has_key`, or a whole-stem pass. The new code reads only `config_params.'claim_mappings'`, `config_params.'partition_key_claim_name'` and `claim_mapping.'claim_name'` in those forms. Every one of them is already declared.
  - `cfg_contract.json` and `contract_version` do not change, because the plugin emits no new cfg name.
  - Implements R6.
- KTD5. **The server-side refusal is an explicit check before the OA4MP write, built on `resolveDynamoConfig()`.**
  - The Claims controller calls `oa4mpEditClient()` before `saveAssociated()` (`Controller/Oa4mpClientClaimsController.php:331` then `:350`, and `:631` then `:651`). A model validation rule would fire only after OA4MP had accepted the claim, which leaves the client out of sync (`docs/solutions/logic-errors/oa4mp-url-whitespace-server-first-write-drift-2026-11-02.md`).
  - A new predicate on `Oa4mpClientOa4mpServer`, beside `resolveDynamoConfig()` (`Model/Oa4mpClientOa4mpServer.php:724`), returns the client's reserved claim name, or nothing when no DynamoDB configuration applies.
  - `add()` and `edit()` call it on the POST path, after `claimDataForStoredClient()` and before the server write.
  - The predicate shares the cfg builder's resolver, so the plugin and the QDL always agree on the key claim (CONCEPTS.md "Sync verification").
  - The comparison is exact and case-sensitive, on the name as `claimDataForStoredClient()` hands it over, matching the QDL's `==`.
  - Implements R7.
- KTD6. **A refused save flashes an error and redirects to the claims list.**
  - This mirrors `_blockIfPublicClient` and `_requireClientClaim` in the same controller. The admin's typed input is lost.
  - That is acceptable because R9's warning blocks Save first, so the server refusal is reached only when the browser check is bypassed.
  - No general `validates()` is added before the server write. Three existing tests rely on a blank name reaching the server (`Test/Case/Controller/ClaimsWritePathTest.php:105`, `:173`, and the matrix at `:741-746`).
  - Implements R7.
- KTD7. **The browser warning gets the reserved name from the server.**
  - The controller passes the reserved name, computed by KTD5's predicate, to the form as a view variable, so a client keyed on `uid` is warned about `cilogon_uid`.
  - The form compares the trimmed input exactly against that name, on input and change.
  - On a match it shows a persistent message styled like the existing standard-claim override message (`#ClaimNameOverrideMessage`, `.oa4mp-override-message` in `webroot/css/oa4mpclient.css`), and disables the submit button.
  - It does nothing when no reserved name is set.
  - The message text lives in `Lib/lang.php`, per AGENTS.md.
  - Implements R9.

### Sequencing

U1 and U2 depend only on the `us-east-2-dev` HEAD, and U3 tests them. U4-U6 are independent of the QDL work (R8), so the two deliverables can be built in either order. U7 comes last, because it records what the others built.

---

## Implementation Units

### U1. Copy the key claim and build the lookup key from it

- **Goal:** For a client with a collision, find the user by the saved original key value in every phase.
- **Requirements:** R1, R2, R3, R5, R6; KD1, KD2, KD4.
- **Dependencies:** None.
- **Files:**
  - Source: `roles/oa4mp-server/files/qdl/COmanageRegistry/default/dynamodb_claims.qdl` in `cilogon-service-config-us`, from its `us-east-2-dev` HEAD.
  - Output: a complete drop-in copy written to the session scratchpad, never into that checkout.
- **Approach:**
  1. Add the `partition key copy` markers around lines 122-130: the two reads, their log lines and the key build (KTD1).
  2. Inside the region, decide whether there is a collision. Guard `claim_mappings` with `has_key`, because this runs before the existing assignment at line 355. Then filter the mappings on `'claim_name'` equal to the key claim name, using the filter-and-count idiom from line 251.
  3. On a collision, set `cilogon_<key claim>` from the key claim. Always do so at `post_auth`; in other phases only when the copy is absent.
  4. Rewrite the existing key build inside the region so it uses the copy on a collision and the key claim otherwise.
  5. Log the collision, the copy decision and which claim the key came from with `log_line`. Leave the existing log lines unchanged.
  6. Read `exec_phase` as injected, as `syngenta.qdl` does; the script does not read it today.
- **Patterns to follow:** the gate region's marker comments at lines 139-145; the `has_key` guards before every dereference (lines 267-272); the variable-indexed stem writes such as `claims.claim_name := ...` at line 491.
- **Test scenarios:** These are in U3, which lifts this region.
- **Verification:**
  - For a cfg without a collision, the region leaves `claims.` unchanged and gives today's key.
  - The drop-in assigns `key` exactly once, and that assignment is inside the markers.
  - `bin/qdl-conformance.php` reports no new failure (Verification Contract).

### U2. Skip a configured copy-named claim for colliding clients

- **Goal:** A configured claim can never overwrite the copy, while non-colliding clients keep writing such a claim as today.
- **Requirements:** R4, R5; KD3.
- **Dependencies:** U1, which provides the collision flag and the copy name.
- **Files:** The same drop-in `dynamodb_claims.qdl` as U1.
- **Approach:**
  1. Wrap the main loop (lines 1062-1068) in the `claim dispatch` markers (KTD2).
  2. Before each `dispatch_claim_mapping` call, skip the mapping and log the skip when the client has a collision and the mapping's `'claim_name'` equals the copy name.
  3. Reuse the wording of the existing skip-and-log guard at the top of `dispatch_claim_mapping` (lines 358-367).
- **Patterns to follow:** the skip-and-log guard in `dispatch_claim_mapping`.
- **Test scenarios:** These are in U3.
- **Verification:** Without a collision the loop dispatches every mapping exactly as before.

### U3. QDL harness for the copy and the skip

- **Goal:** Prove R1-R5 locally against the real regions of the drop-in script, without DynamoDB.
- **Requirements:** R1-R5; AE1-AE5, AE7, AE8.
- **Dependencies:** U1, U2.
- **Files:** a new `roles/oa4mp-server/tests/qdl/test_partition_key_copy.qdl`, written to the scratchpad beside the drop-in.
- **Approach:**
  - Mirror `test_authorization_gates.qdl`: the `marker_line` helper, a loud failure when a marker is missing or ambiguous, the `check` and `failures` accumulation, and a raise at the end so a failure never prints PASS (KTD3).
  - The copy region is wrapped to take `config_params.`, `claims.` and `exec_phase`, and to return the key and `claims.`. The region reads the template and the key claim name itself. Its log function is stubbed.
  - The dispatch region is wrapped with `dispatch_claim_mapping` stubbed to record the claim names it receives.
  - Run it with `/opt/qdl/bin/qdl-run` from a scratch tree that mirrors the repository paths, so the shared checkout stays untouched.
- **Execution note:** Write the harness against the unmodified `us-east-2-dev` script first. The copy scenarios must fail there, with missing markers or a key built from the configured value, before U1 and U2 make them pass (`docs/solutions/test-failures/oa4mp-green-run-does-not-prove-a-test-can-fail.md`).
- **Test scenarios:**
  - Collision on `sub` at `post_auth`, with `claims.sub` set to the CILogon subject: the copy equals the subject and the key uses the subject (AE1).
  - Collision at `post_token`, with the copy present and `claims.sub` set to the configured ePPN: the copy is kept and the key uses the copy, not the ePPN (AE1).
  - Collision at `post_refresh` with no copy and `claims.sub` still the original: the copy is created from `sub` and the key uses it (AE2).
  - Collision at `post_auth` with a stale `cilogon_sub` already present: the copy is replaced with the authenticated `sub` (AE8).
  - Collision on `eppn`, with key claim `eppn` and a mapping named `eppn`: the copy is `cilogon_eppn` and the key uses it (AE5).
  - No collision, with mappings that do not include the key claim: `claims.` is unchanged, no `cilogon_` key is added, and the key equals today's (AE4).
  - No collision but a `cilogon_sub` already in `claims.`: it is ignored for the key and left unchanged (AE7).
  - A cfg with no `claim_mappings` key, or an empty list: the region behaves as with no collision.
  - Dispatch with a collision and a mapping named `cilogon_sub`: that mapping is not dispatched, and the others are, in order (AE3).
  - Dispatch without a collision and a mapping named `cilogon_sub`: every mapping is dispatched, that one included (AE7).
  - The harness does not reach the real interpreter's scoping inside `dispatch_claim_mapping` or OA4MP's claim persistence. AE9 on TEST covers the latter.
- **Verification:**
  - The harness prints its PASS line and exits 0 against the drop-in, and fails against the unmodified script.
  - `test_authorization_gates.qdl` still passes against the drop-in.

### U4. Server-side refusal of the reserved name

- **Goal:** The Claims tab never sends a claim named `cilogon_<key claim>` to OA4MP and never saves one.
- **Requirements:** R7; AE6; KD3.
- **Dependencies:** None.
- **Files:**
  - `Model/Oa4mpClientOa4mpServer.php`
  - `Controller/Oa4mpClientClaimsController.php`
  - `Lib/lang.php`
  - `Test/lib/Oa4mpClaimsControllerHarness.php`
  - `Test/Case/Controller/ClaimsWritePathTest.php`
  - `Test/lib/Oa4mpClaimsControllerTestCase.php`, if a per-client DynamoDB fixture is needed
- **Approach:**
  1. Add the reserved-name predicate beside `resolveDynamoConfig()` (KTD5).
  2. In `add()` and `edit()` POST, after `claimDataForStoredClient()` and before `oa4mpEditClient()`, compare the submitted name against it. On a match, flash a new `pl.oa4mp_client_claim.er.reserved_name` message naming the reserved claim, and redirect to the claims index (KTD6).
  3. Add a forwarder for the predicate to the harness's fake server (`Test/lib/Oa4mpClaimsControllerHarness.php:156-180`); without one, every claims-controller test fatals.
  4. Delete stays allowed, so an existing claim with the name can be removed.
- **Patterns to follow:** `_blockIfPublicClient` and `_requireClientClaim` for the flash-and-redirect; the forwarders already in the harness; the refusal assertions in `ClaimsWritePathTest`, such as "the refusal came before any server call" (`:308`).
- **Execution note:** Write the refusal tests first, and see them fail against the current controller.
- **Test scenarios:**
  - Add of `cilogon_sub`, with the admin Default key claim `sub`: no server call, no new claim row, the reserved-name flash, and a redirect to the index (AE6).
  - Edit renaming an existing claim to `cilogon_sub`: no server call, and the stored claim is unchanged.
  - Per-client DynamoDB configuration with key `uid` and the Default with `sub`:
    - `cilogon_uid` is refused;
    - `cilogon_sub` is accepted and sent to the server.

    The two configurations use different values so the test shows which one was read.
  - Per-client row that is an all-null phantom: the Default's key claim applies.
  - No DynamoDB configuration at all: a claim named `cilogon_sub` is accepted as today.
  - Near misses `CILOGON_SUB` and `cilogon_sub2`: accepted, because the comparison is exact.
  - A claim named `sub` (the collision itself): accepted and sent, as today.
  - Delete of an existing `cilogon_sub` claim: still allowed.
  - These tests drive the controller through the harness with a fake server, which proves the call order. They do not catch a live OA4MP rejecting the claim for other reasons.
- **Verification:**
  - The new tests pass, along with the existing `ClaimsWritePathTest` cases, the three blank-name drift tests included.
  - The fake server records no call on any refusal.

### U5. Browser warning in the Claims form

- **Goal:** An admin sees that the name is reserved and cannot press Save while it is typed.
- **Requirements:** R9; AE10; KD5.
- **Dependencies:** U4, which supplies the predicate.
- **Files:**
  - `Controller/Oa4mpClientClaimsController.php`, for the view variable in add and edit
  - `View/Oa4mpClientClaims/fields.inc`
  - `webroot/css/oa4mpclient.css`, only if the existing override style needs a persistent variant
  - `Lib/lang.php`
  - a new test file under `Test/Case/View/`
- **Approach:**
  - Set the reserved name as a view variable on add and edit GET and on re-render (KTD7).
  - In `fields.inc`, next to `checkClaimNameOverride`, compare the trimmed name against it on input and change. On a match, show a message element beside `#ClaimNameOverrideMessage` and disable the submit button. Otherwise hide the message and enable the button.
  - The message stays visible while the name matches; the override message fades after five seconds, and this one does not.
  - Run the check once on page load, so an edit form opened on an existing reserved-name claim shows the warning.
  - Do nothing when the variable is empty.
- **Patterns to follow:** `checkClaimNameOverride` and `showClaimOverrideMessage` in `View/Oa4mpClientClaims/fields.inc` (around lines 342-396); `json_encode(_txt(...))` for passing strings into the script; the view source checks in `Test/Case/View/ClientTabVisibilityTest.php`.
- **Test scenarios:**
  - The rendered form for a client keyed on `uid` carries the reserved name `cilogon_uid` and the warning text.
  - The rendered form for a client with no DynamoDB configuration carries no reserved name.
  - The form script disables the submit control on a match and re-enables it otherwise.
  - These are source and render checks: they catch a missing variable, string or wiring, but not real browser behavior, which the manual check below covers.
- **Verification:**
  - The tests pass.
  - A manual check in a running Registry: typing the reserved name shows the warning and disables Save, and changing the name restores both (AE10).

### U6. Test count floor, changelog and learning

- **Goal:** The suite's count gate reflects the new tests, and the fix is recorded.
- **Requirements:** R7, R9 (record); the project's rule that every bug fix gets a learning.
- **Dependencies:** U4, U5.
- **Files:**
  - `Test/run.sh` (`min_tests_run` and its dated comment)
  - `CHANGELOG.md` (Unreleased)
  - a new learning under `docs/solutions/logic-errors/`
- **Approach:**
  - Raise `min_tests_run` to the new count, with a comment naming cilogon/Oa4mpClient#67 and the new test files. More than seven new tests would otherwise trip `testRunShRequiresAPlausibleTestCount`.
  - The changelog entry describes the reserved name and the browser warning, and points to the QDL change that ships separately.
  - The learning records three lessons:
    - claims a QDL script writes at `post_auth` become the next phase's input, so a script must never overwrite a value it later reads as a lookup key;
    - a released copy claim is the only script-writable place to keep the original;
    - the local `qdl-run` scopes functions differently from OA4MP.
  - The learning carries no personal data from the TEST logs.
- **Test expectation:** none -- these are records and a gate threshold, exercised by the full suite.
- **Verification:** `Test/run.sh` prints `ALL_TESTS_PASSED` with the raised floor.

### U7. Hand off the QDL drop-in

- **Goal:** The maintainer gets ready-to-place files and the checks they need.
- **Requirements:** R6, R8; AE9.
- **Dependencies:** U1-U3.
- **Files:** none in either repository. The scratchpad holds the drop-in script and the new test file, and each is also copied to a short `/tmp` name, as the user asked earlier in the session.
- **Approach:**
  - Report the absolute paths, the `us-east-2-dev` commit they were built from, and the harness and conformance results.
  - List the maintainer's steps:
    1. place both files on `us-east-2-dev`;
    2. confirm on DEV that the admin client loads the edited script;
    3. deploy the drop-in to TEST and confirm TEST loads it;
    4. on TEST, run AE9;
    5. on TEST, inspect the ID token and userinfo of a colliding client twice: with `org.cilogon.userinfo` requested, `cilogon_<key claim>` is present; without it, absent;
    6. sync Sydney and promote by hand.
- **Test expectation:** none -- delivery only.
- **Verification:** The hand-off names both files, the base commit, and the results of U3 and the conformance check.

---

## Verification Contract

| Check | Applies to | Done signal |
|---|---|---|
| `Test/run.sh` (Docker, about 2 minutes) | U4-U6 | Prints `ALL_TESTS_PASSED` with the raised `min_tests_run` |
| `php -l` on every changed PHP file | U4-U6 | No syntax errors |
| `/opt/qdl/bin/qdl-run roles/oa4mp-server/tests/qdl/test_partition_key_copy.qdl`, run from a scratch tree that mirrors the repository | U1-U3 | PASS against the drop-in; fails against the unmodified `us-east-2-dev` script |
| `/opt/qdl/bin/qdl-run roles/oa4mp-server/tests/qdl/test_authorization_gates.qdl`, same scratch tree | U1, U2 | PASS against the drop-in |
| `php bin/qdl-conformance.php --tier us-east-2-dev --config-repo <scratch git repo>` | U1, U2 | No failure beyond any the unmodified tier already reports. The checker reads with `git show`, so it runs against a throwaway repository whose `us-east-2-dev` branch holds the drop-in. |
| Manual check in a running Registry | U5 | AE10 behaves as stated |
| Maintainer checks on TEST, after the drop-in is deployed there and confirmed loaded | U7 | Before promotion to PROD, AE9 holds, and the copy claim appears in the ID token and userinfo only when `org.cilogon.userinfo` is requested |

---

## Definition of Done

- Every unit's verification holds, and the Verification Contract checks above report their done signals.
- The plugin PR is open from the `skoranda-agent` fork against `cilogon/Oa4mpClient` main, ready for review. It cites the merge as pending and says that the QDL ships separately as a drop-in.
- The QDL drop-in and its harness are delivered as files, and nothing is written to or pushed from the `cilogon-service-config-us` checkout.
- The `cfg_contract.json` and `contract_version` are unchanged.
- No abandoned-attempt code, probe lines or debugging output remain in either deliverable.
