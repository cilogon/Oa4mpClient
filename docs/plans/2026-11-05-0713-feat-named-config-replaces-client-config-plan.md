---
title: Named Configuration Replaces Client Configuration - Plan
type: feat
date: 2026-11-05
topic: named-config-replaces-client-config
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-brainstorm
execution: code
---

# Named Configuration Replaces Client Configuration - Plan

## Goal Capsule

- **Objective:** Once a Named configuration has been confirmed applied to a client, or confirmed removed from it, the client carries none of the configuration the Named configuration replaces, so nothing hidden can come back into force later, and its users see only the tabs that still apply.
- **Means:** Confirm before applying or removing a Named configuration, delete the replaced rows on apply, hide their tabs while it is applied, and reset the client to new-client defaults on removal (KTD1-KTD4).
- **Product authority:** The project maintainer. This plan supersedes the read-only-tabs decisions in `docs/plans/2026-10-14-1946-feat-named-config-read-only-tabs-plan.md` (cilogon/Oa4mpClient#39) where they conflict.
- **Execution profile:** One pull request, opened from the `skoranda-agent` fork per AGENTS.md "Git, Remotes, and Pushing". Plugin code only; no QDL or `cfg_contract.json` change.
- **Stop conditions:** Stop and ask if a unit would change what the server is sent for a client with no Named configuration, or if the full suite cannot reach `ALL_TESTS_PASSED`.
- **Finisher:** `ce-work` implements and opens the PR; the maintainer merges and runs the public-client cleanup in Operational Notes.
- **Open blockers:** None.

---

## Product Contract

### Summary

Applying a Named configuration to a confidential client asks for confirmation, then deletes the client's own scopes, claims, authorization settings, access token settings, LDAP configuration and DynamoDB configuration, and hides the Scopes, Claims, Access Tokens and Authorization tabs while it stays applied. Removing it also asks for confirmation and starts the client over with new-client defaults. Callbacks, Refresh Tokens and Access Control stay available throughout, and public clients cannot use a Named configuration at all.

### Problem Frame

The most common use of a Named configuration is custom QDL that builds a claim the plugin cannot otherwise produce. The platform administrator sets the scopes such a client needs on the Named configuration itself, and the plugin sends those scopes and the Named configuration's cfg in place of the client's own.

Today the client's own scope, claim, authorization, access token, LDAP and DynamoDB rows survive the switch. Most are not sent, but they stay in the database, and since #39 several are shown on read-only tabs with a notice. Two problems follow. Users see settings that do nothing. And removing the Named configuration sends every stored row live in the same request, with no review: claims added long ago, some of them while the Named configuration was already applied and so never live, start being released without anyone noticing (cilogon/Oa4mpClient#58). Stale rows also cannot be pruned while the Named configuration is applied, because the tabs are read-only. The edit page can even recreate claims: it converts unconverted LDAP search attributes into claim rows whether or not a Named configuration is applied.

A second, quieter problem is the JWT access token setting. The plugin writes it into the cfg and then merges the Named configuration's JSON on top. A Named configuration that sets the access token format itself collides with it instead of replacing it.

### Key Decisions

- **A Named configuration replaces the client's own scopes, claims, authorization settings and access token settings, and the replaced rows are deleted rather than kept.** Governs R3, R4, R8, R9. (session-settled: user-directed — chosen over #39's keep-and-show-read-only design: kept rows confuse users and come back into force on removal.)
- **The client's own LDAP configuration (with its search attributes) and DynamoDB configuration are replaced too.** Neither is sent while a Named configuration is applied, and leftover LDAP search attributes would turn back into claims. Governs R3, R8, R10, R13. (session-settled: user-approved — chosen over keeping both and only stopping the LDAP conversion: kept rows would still be inert configuration.)
- **Refresh Tokens stays available and sent; Access Tokens is replaced.** A Named configuration's cfg cannot carry the refresh token lifetime, which is sent outside the cfg, but it can carry the access token format. Governs R4, R5. (session-settled: user-approved — chosen over keeping both tabs or removing both: removing refresh tokens would take them away from clients that use them.)
- **Applying and removing both ask for confirmation.** Governs R1, R2, R6. (session-settled: user-approved — chosen over confirming only on apply: removal also changes what the server releases.)
- **Removal starts the client over with new-client defaults instead of reviving anything.** Governs R7, R8. (session-settled: user-approved — chosen over `openid` only with Require Active Status off: it matches what a newly created client gets.)
- **Clients that already have a Named configuration lose their leftover rows the next time they are touched, not in a one-time upgrade step.** Governs R10. (session-settled: user-directed — chosen over deleting on upgrade or leaving the rows: no upgrade step, and removal resets anyway.)
- **Public clients cannot use a Named configuration, and the maintainer clears existing ones by hand.** A public client gets no cfg, so a Named configuration has nothing to supply. Governs R11, R12. (session-settled: user-directed — chosen over showing public clients a removal-only tab: the client type is fixed at creation, and the few existing cases are cleared outside the plugin.)
- **Server first, then the Registry.** Rows are deleted or reset only after the OA4MP server accepts the change, the same check-first order as cilogon/Oa4mpClient#49 and cilogon/Oa4mpClient#51. The one exception is R10's cleanup of leftover rows that were never sent, a Registry-only write. Governs R3, R7.

### Requirements

**Applying a Named configuration**

- R1. Choosing a Named configuration on a client's Named Configuration tab, including switching from one Named configuration to another, shows a confirmation before anything is sent to the OA4MP server. It says that the Named configuration takes the place of the client's own scopes, claims, authorization settings and access token settings, that those will be deleted, and that their tabs will not be available while it is applied. It also says that the client's Require Active Status and Authorized User Group stop being enforced, so the Named configuration's own script must enforce them if they are still needed (cilogon/Oa4mpClient#59). When the client currently has JWT access tokens turned on, it also says the client will stop getting them unless the Named configuration provides them.
- R2. Cancelling either confirmation changes nothing on the server or in the Registry.
- R3. On confirm, the change sent to the OA4MP server already leaves out the client's own scopes, claims, authorization settings, access token setting, LDAP configuration and DynamoDB configuration, so the server receives the Named configuration's cfg and scopes plus the client's callbacks and refresh token setting (R5). Once the server accepts it, those rows of the client's own are deleted, claims with their constraints and the LDAP configuration with its search attributes. If the server refuses the change, nothing is deleted and the Named configuration is not applied.
- R4. While a Named configuration is applied, the Scopes, Claims, Access Tokens and Authorization tabs are not shown for that client, and opening their pages directly or posting to them is refused.
- R5. While a Named configuration is applied, the client's edit page, Callbacks, Refresh Tokens and Access Control stay available, and the client's callbacks and refresh token setting are still sent to the server.

**Removing a Named configuration**

- R6. Choosing no Named configuration shows a confirmation before anything is sent. It says that the Named configuration's scopes, claims, authorization rules and access token format stop, and that the client starts over with the `openid` scope only, Require Active Status on, and no JWT access tokens.
- R7. On confirm, once the server accepts the change, the client has the same settings a newly created confidential client gets: the `openid` scope, Require Active Status on, no claims, no JWT access tokens, and a copy of the Admin client's default DynamoDB configuration. The four tabs from R4 are available again.
- R8. Removal never brings back a scope, claim, authorization, access token, LDAP or DynamoDB setting the client held before or during the Named configuration. Any such rows still stored are deleted as part of the reset.

**Sync check**

- R9. For a client with a Named configuration applied, the sync check keeps treating the Named configuration as the source of the scopes, the claims, the authorization script and the access token format: it compares the client's scopes with the Named configuration's and stops there. This already holds today and must stay true, so such a client never reads as out of sync because the server holds something the Named configuration supplies.

**Clients that already have a Named configuration**

- R10. A confidential client that already has a Named configuration applied when this ships, and still holds its own scope, claim, authorization, LDAP or DynamoDB rows, has those rows deleted the next time it is touched; they were never sent, so the server is unaffected. Its access token row is the exception: it is still sent today, so it stays, and keeps being sent, until the client's Named configuration is next applied or removed through a confirmation that warns about JWT access tokens (R1, R6). The R4 tabs are hidden for it immediately, whether or not its rows are gone yet.

**Public clients**

- R11. A public client is never offered the Named Configuration tab, and a request to apply a Named configuration to a public client is refused before anything is sent.
- R12. Any public client that already has a Named configuration when this ships is cleared by the maintainer outside the plugin; the plugin does not change such a client's rows on touch.

**Edit page**

- R13. While a Named configuration is applied, the client's edit page neither converts LDAP search attributes into claims nor creates or saves a per-client LDAP or DynamoDB configuration.

### Key Flows

- F1. Apply a Named configuration
  - **Trigger:** A user with access to the client's Named Configuration tab chooses a Named configuration and saves.
  - **Steps:** Confirmation (R1); on confirm the change is sent; on acceptance the replaced rows are deleted (R3) and the four tabs disappear (R4). On cancel or refusal nothing changes (R2, R3).
  - **Covered by:** R1-R5
- F2. Remove a Named configuration
  - **Trigger:** The user chooses no Named configuration and saves.
  - **Steps:** Confirmation (R6); on confirm the change is sent with new-client defaults; on acceptance the client is reset and the four tabs return (R7, R8).
  - **Covered by:** R2, R6-R8
- F3. An older client is touched
  - **Trigger:** A confidential client that had a Named configuration before this shipped is opened or saved.
  - **Steps:** Its leftover scope, claim, authorization, LDAP and DynamoDB rows are deleted; any access token row stays until the next confirmed apply or removal (R10).
  - **Covered by:** R10

### Acceptance Examples

- AE1. **Covers R1, R3.** Given a confidential client with three claims, JWT access tokens on, and Require Active Status on, when the user chooses Named configuration "QDL-A" and confirms, then the confirmation mentioned losing JWT access tokens, the server receives the client with "QDL-A" and no access token setting, and afterwards the client has no scope, claim, authorization, access token, LDAP or DynamoDB rows of its own.
- AE2. **Covers R2, R3.** Given the same client, when the user confirms but the server refuses the change, then the client still has its three claims, JWT on, and no Named configuration.
- AE3. **Covers R4, R5.** Given a client with "QDL-A" applied, the tab bar shows the client's edit page, Callbacks, Refresh Tokens, Access Control and Named Configuration, and posting directly to the Claims add page is refused.
- AE4. **Covers R1.** Given a client with "QDL-A" applied, when the user chooses "QDL-B", the apply confirmation is shown again before anything is sent.
- AE5. **Covers R6, R7, R8.** Given a client that had "QDL-A" applied before this shipped and was never touched since, so it still holds old claims, when the user removes the Named configuration and confirms, then the server receives the `openid` scope, Require Active Status on and no claims, and none of the old claims are sent or kept.
- AE6. **Covers R9.** Given a client with "QDL-A" applied, where "QDL-A" sets the access token format to JWT, the client reads as in sync.
- AE7. **Covers R11.** Given a public client, its tab bar has no Named Configuration tab, and a hand-built request to apply one is refused with nothing sent.

### Scope Boundaries

- What a Named configuration contains and how administrators create or edit one, including its scope list, is unchanged.
- Access Control (who may edit the client) and Callbacks behave as today.
- No audit trail or history of deleted rows; the confirmation is the only warning before rows are deleted, apart from R10's cleanup of leftover rows that were never sent.
- Showing on the client's tabs what the Named configuration itself provides (its scopes or claims) stays deferred, as it was in #39.
- Considered and not built: a database transaction around the Registry writes. The server write comes first and cannot be rolled back, and the plugin's convention is to finish every row and report a failed save (#49, #51). Evidence that partial cleanups happen in practice would change this.
- Considered and not built: a removal-only Named Configuration tab for public clients (R12 is a manual step instead).

### Dependencies / Assumptions

- "Touched" in R10 means any of the client's pages is opened or the client is saved. Deleting the leftover rows on a page view is a Registry-only write: those rows were never sent, so the server copy does not change. The access token row is sent today even with a Named configuration applied, which is why R10 keeps it.
- The Named configuration's own scope list is what makes every scope the custom claim needs available. The administrator sets it when creating the Named configuration.

### Sources / Research

- `Controller/Oa4mpClientCoNamedConfigsController.php` `manage()`: the apply and remove choice; it sends to the server before saving `named_config_id`, with no confirmation.
- `Model/Oa4mpClientOa4mpServer.php`: JWT access token written into the cfg at `:1708-1710` before the Named configuration JSON is merged at `:1805`; refresh token lifetime sent outside the cfg at `:2021-2025`; Named configuration scopes used in place of the client's at `:2029-2057`; cfg omitted for public clients at `:2092-2108`; the sync check returns in sync for a Named-configuration client after comparing scopes, at `:1140-1142`, before the access token, authorization and claim comparisons; new-client defaults in `newClientData` at `:809-848`.
- `Controller/Oa4mpClientCoOidcClientsController.php`: every new client gets the `openid` scope at `:132-139`; the edit-page GET converts LDAP search attributes into claims at `:497-517` with no Named-configuration check.
- `View/Oa4mpClientCoOidcClients/fields.inc`: the client type cannot be changed after creation.
- `docs/plans/2026-10-14-1946-feat-named-config-read-only-tabs-plan.md`: the #39 design this plan supersedes in part.
- `docs/solutions/logic-errors/oa4mp-named-config-claims-inert-2026-08-22.md`: the inert-claims defect and its open remedy list; this plan closes its remaining point.
- cilogon/Oa4mpClient#58 and cilogon/Oa4mpClient#59: the issues this plan resolves.
- cilogon/Oa4mpClient#65 changes the same OIDC client `add()` and Callbacks actions this plan touches; land it first or after, not in parallel.

Product Contract preservation: changed: R3, R7, R8, R10, R12, new R13 — planning surfaced the client's own LDAP and DynamoDB rows and the public-client removal gap; the maintainer chose to replace both rows and to clear public clients by hand. Clarified in review, no scope change: R3 names what the apply update still carries, and the Objective holds once an apply or removal is confirmed. Added by the maintainer: R1's warning about authorization gates, which resolves cilogon/Oa4mpClient#59.

---

## Planning Contract

### Key Technical Decisions

- KTD1. **The confirmation is a server-side two-step in `manage()`, not a script dialog.** The first POST validates the choice and renders a confirmation page carrying the choice in a hidden field; only a second POST with a `confirmed` flag sends anything. A script-only dialog can be skipped by a hand-built POST and can only be checked in source, while this one runs through the controller harness (it records `render()` names). Cancel is a link back to the Named Configuration page. Covers R1, R2, R6.
- KTD2. **Apply and removal each send one server update built in the controller; the cfg builder does not change.** Apply sends a copy of the client with the replaced sections removed; removal sends a copy with `named_config_id` cleared and the new-client defaults in place of the client's own sections. The cfg builder must keep merging the access token setting for R10's older clients, so stripping belongs in the controller. Absent sections must be `unset` or emptied, because `current()` returns null-valued arrays for an absent hasOne. Covers R3, R6, R7, R10.
- KTD3. **Registry writes after server acceptance run in a fixed order, row by row, and any failure gets its own error.** Apply: save `named_config_id`, then delete the LDAP configuration and search attributes, claims (constraints cascade), scopes, authorization, DynamoDB rows and the access token row. Removal: a confirmed removal is sent only if the KTD4 prune that ran right after loading the client succeeded, because once `named_config_id` is cleared no later prune would retry a never-sent leftover; if the prune failed, nothing is sent and the cleanup-incomplete error is flashed. After the server accepts, delete the access token row, then clear `named_config_id`, then create the defaults. Deletes find rows by the stored client id, not by the single id `current()` returns, because some clients hold several DynamoDB rows. A failed delete or save flashes a distinct "server accepted, Registry cleanup incomplete" error and never success, following the #49/#51 convention; no transaction (Scope Boundaries). After an apply, never-sent leftovers are retried by the next touch (KTD4). A failed access token delete after an apply leaves the client in R10's older-client state, with the row kept and still sent; its error tells the user to re-save the applied Named configuration, which runs the confirmed apply again (KTD8). Covers R3, R7, R8.
- KTD4. **One model helper prunes never-sent leftovers, and every client action calls it right after loading the client.** It runs only for a confidential client with a Named configuration, deletes LDAP rows before claims so a half-finished prune cannot let the edit page recreate claims, and never touches the access token row. It is not placed in `beforeFilter` (the harness never runs it) or in `current()` (authorization also calls that getter, so it must not write). Covers R10, R12.
- KTD5. **New-client defaults come from one shared model helper used by both client creation and removal.** It returns the `openid` scope, the Require Active Status row for a confidential client, and the copy of the Admin client's default DynamoDB configuration, so creation and the R7 reset cannot drift apart. The harness fakes must forward it. Covers R7.
- KTD6. **Tab visibility comes from view variables one helper sets, and the single `tabs.inc` treats an unset variable as "show".** The bar is drawn by about twelve actions, including Registry core's Standard edit view, so a missing variable must fail safe to today's behavior. A source check asserts that every controller that draws the bar calls the helper. Covers R4, R11.
- KTD7. **A refused tab page redirects a confidential client to its Named Configuration page and a public client to its edit page.** Today's guards redirect to their own tab, which would loop once that tab's page is refused too, and a public client cannot open the Named Configuration page. Covers R4, R11.
- KTD8. **Choosing the state the client is already in does nothing, with one exception.** Saving "none" on a client with no Named configuration, or re-saving the applied Named configuration, flashes that nothing changed and sends nothing. The exception is re-saving the applied Named configuration on a client that still holds an access token row: that runs the full confirmed apply, so R10's row can be cleared with a warning. Covers R2, R10.

### High-Level Technical Design

The `manage()` POST path after this change:

```mermaid
flowchart TB
  P[POST to manage] --> V{choice is none or one of this Admin client's Named configurations?}
  V -- no --> E1[flash selection error; render form; nothing sent]
  V -- yes --> PUB{public client?}
  PUB -- yes --> E2[refuse; redirect to edit page; nothing sent]
  PUB -- no --> SAME{choice equals current state?}
  SAME -- "yes, and no access token row" --> NOOP[flash nothing changed; nothing sent]
  SAME -- "no, or same with access token row" --> C{confirmed flag present?}
  C -- no --> CP[render confirmation page; nothing sent]
  C -- yes --> S[send one stripped or reset update]
  S -- refused or out of sync --> E3[flash server error; nothing written]
  S -- accepted --> W[Registry writes in KTD3 order]
  W -- any write fails --> E4[flash cleanup-incomplete error]
  W -- all succeed --> OK[flash success; redirect to manage]
```

Where each kind of row ends up:

| Rows of the client's own | Apply | While applied | Removal |
|---|---|---|---|
| Scopes, claims, authorization | deleted | tabs hidden; leftovers pruned on touch | defaults created (`openid`, Require Active Status) |
| Access token | deleted | tab hidden; an older client's row is kept and still sent | leftover row deleted (R8) |
| LDAP configuration, search attributes | deleted | pruned on touch; no conversion on edit page | leftover rows deleted (R8) |
| DynamoDB configuration | deleted | pruned on touch; not saved from edit page | copy of Admin client default |
| Callbacks, refresh token, access control | kept | available and sent | kept |

### Assumptions

- No public client relies on its Named configuration's scopes in a way the maintainer cannot fix by hand (R12).
- The fake OA4MP server in the test harness accepts an update with no scope section exactly as it accepts the real payload; units assert on the payload the fake records rather than on server behavior.

### System-Wide Impact

- **Data lifecycle:** this is the first plugin path that deletes several kinds of a client's rows at once. Every delete is scoped to the stored client id, never to a posted id (#53, #54, #56).
- **Tab bar:** shared by every client page, including Registry core's Standard edit view (KTD6).
- **Sync check:** unchanged (R9); it already returns in sync for a Named-configuration client after the scope comparison.
- **Operators:** older clients change on first page view (R10). Clients with JWT access tokens keep them until a confirmed apply or removal.

### Risks

- A test that pins #39's read-only pages fails once the pages are refused. Those tests are rewritten in U3, not deleted.
- A page that draws the tab bar but never sets the new variables would still show the four tabs. KTD6's fail-safe and the source check bound this.
- Prune-on-view writes during a GET. The plugin already writes on GET (`oa4mp_server_extra`), and the prune deletes only rows that were never sent.

---

## Implementation Units

### U1. Shared helpers: new-client defaults and the leftover prune

**Goal:** One place builds new-client defaults and one place prunes never-sent leftovers.

**Requirements:** R7, R8, R10, R12; KTD4, KTD5.

**Dependencies:** none.

**Files:**
- `Model/Oa4mpClientOa4mpServer.php` (new-client defaults helper; `newClientData` uses it)
- `Model/Oa4mpClientCoOidcClient.php` (leftover prune helper)
- `Controller/Oa4mpClientCoOidcClientsController.php` (`add()` takes `openid` from the helper)
- `Test/lib/Oa4mpWritePathHarnesses.php`, `Test/lib/Oa4mpClaimsControllerHarness.php` (forward the new helper; add a failing Authorization model)
- `Test/Case/Model/NamedConfigLeftoverPruneTest.php` (new)

**Approach:**
1. Extract the defaults: the `openid` scope, Require Active Status for a confidential client, and a copy of the Admin client's DynamoDB default, matching what `add()` and `newClientData` build today.
2. Add the prune: for a confidential client with `named_config_id` set, delete the LDAP configuration with its search attributes, then claims, scopes, authorization and DynamoDB rows, all found by the stored client id. It does not touch the access token row and does nothing for a public client or a client with no Named configuration. It returns whether every delete succeeded.
3. Forward the defaults helper in both harness fake servers, as `newClientData` is forwarded today.

**Patterns to follow:** the per-row delete loop in `Controller/Oa4mpClientCoScopesController.php` (process every row, record failure); claim deletion with cascade as in `Controller/Oa4mpClientClaimsController.php` `delete()`.

**Test scenarios:**
- A confidential client with a Named configuration, two claims with constraints, scopes, an authorization row, an LDAP configuration with search attributes, two DynamoDB rows and an access token row: after the prune only the access token row remains.
- The same rows on a client with no Named configuration: nothing is deleted.
- A public client with a Named configuration and scopes: nothing is deleted.
- A forced failure deleting a claim: the prune reports failure, and the LDAP rows are already gone.
- Another client's rows are untouched by the prune.
- Creating a confidential client still sends and saves `openid` and Require Active Status on, and a public client gets no authorization row (existing creation tests stay green).

**Verification:** the new model test passes and the existing create-path tests are unchanged.

### U2. Tab visibility for every client page

**Goal:** The tab bar hides the four replaced tabs while a Named configuration is applied and hides the Named Configuration tab for public clients.

**Requirements:** R4, R11; KTD6.

**Dependencies:** U1.

**Files:**
- `View/Oa4mpClientCoOidcClients/tabs.inc` (the single real copy; the other `tabs.inc` files are symlinks)
- every client controller that draws the bar: `Controller/Oa4mpClientCoOidcClientsController.php`, `Oa4mpClientCoScopesController.php`, `Oa4mpClientClaimsController.php`, `Oa4mpClientCoCallbacksController.php`, `Oa4mpClientRefreshTokensController.php`, `Oa4mpClientAccessTokensController.php`, `Oa4mpClientAuthorizationsController.php`, `Oa4mpClientAccessControlsController.php`, `Oa4mpClientCoNamedConfigsController.php`
- `Test/Case/View/ClientTabVisibilityTest.php` (new)

**Approach:**
1. Add one helper that, given the loaded client, sets two view variables: whether a Named configuration is applied, and whether the client is public.
2. Call it in every client action after the client is loaded, together with the U1 prune.
3. In `tabs.inc`, skip Scopes, Claims, Access Tokens and Authorization when a Named configuration is applied, and skip Named Configuration for a public client; an unset variable shows the tab.

**Patterns to follow:** the existing `vv_public_client` and `vv_named_config` view variables; source checks in `Test/Case/View/ClientScopedLinksTest.php`.

**Test scenarios:**
- Source check: each of the four tabs in `tabs.inc` sits inside a condition on the Named-configuration variable, and the Named Configuration tab inside a condition on the public-client variable.
- Source check: each condition treats an unset variable as "show".
- Source check: every controller that draws the bar calls the helper.
- Harness: Callbacks index for a Named-configuration client sets the variable to applied; for an ordinary client, not applied. Covers AE3.

**Verification:** the source checks pass and fail when a condition or a call site is removed.

### U3. Refuse the four replaced tabs and prune on touch

**Goal:** The Scopes, Claims, Access Tokens and Authorization pages refuse every request while a Named configuration is applied, and every client action prunes leftovers.

**Requirements:** R4, R5, R10, R12; KTD4, KTD7.

**Dependencies:** U1, U2.

**Files:**
- `Controller/Oa4mpClientCoScopesController.php`, `Oa4mpClientClaimsController.php`, `Oa4mpClientAccessTokensController.php`, `Oa4mpClientAuthorizationsController.php`
- `Controller/Oa4mpClientCoCallbacksController.php`, `Oa4mpClientRefreshTokensController.php`, `Oa4mpClientAccessControlsController.php` (prune call only)
- `View/Oa4mpClientCoScopes/fields.inc`, `View/Oa4mpClientClaims/index.ctp`, `View/Oa4mpClientAuthorizations/manage.ctp` (remove the #39 Named-configuration notice and read-only branches; keep the public-client ones)
- `Lib/lang.php` (one refusal message; retire the #39 notice keys)
- `Test/Case/Controller/ScopesNamedConfigGuardTest.php`, `AuthorizationsNamedConfigGuardTest.php`, `ClaimsWritePathTest.php` (rewrite the Named-configuration cases), new cases for Access Tokens

**Approach:**
1. Replace each tab's Named-configuration guard with one that runs on GET and POST, before any server call, and redirects per KTD7.
2. Add the guard to Access Tokens, which has none today.
3. Call the U1 prune right after loading the client in every client action; a failed prune logs and flashes the cleanup-incomplete error but does not block the page.
4. Remove the #39 read-only Named-configuration markup from the three views.

**Execution note:** Rewrite each #39 test to assert refusal before changing the guard, and confirm it fails against the current read-only behavior.

**Patterns to follow:** `_blockIfNamedConfigClient` in `Controller/Oa4mpClientClaimsController.php`; guard-before-server-call tests in `Test/Case/Controller/ClaimsWritePathTest.php`.

**Test scenarios:**
- Scopes GET and POST for a Named-configuration client: redirected to its Named Configuration page, no server call, no rows changed.
- Claims index, add, edit and delete for a Named-configuration client: each refused with no server call. Covers AE3.
- Access Tokens and Authorization GET and POST for a Named-configuration client: refused the same way.
- A public client with a Named configuration opening Scopes: redirected to its edit page.
- Control: the same Scopes, Claims, Access Tokens and Authorization saves for an ordinary client still reach the server.
- Refresh Tokens and Callbacks saves for a Named-configuration client still reach the server. Covers R5.
- Opening Callbacks for a Named-configuration client that holds leftover claims and an access token row deletes the claims and keeps the access token row. Covers F3.
- Source checks for the three views no longer reference the Named-configuration variable; the public-client parts are still checked.

**Verification:** every rewritten #39 test passes against refusal and failed against the old read-only pages.

### U4. Confirmed apply and removal in `manage()`

**Goal:** `manage()` confirms, then applies or removes in one server update with the KTD3 Registry writes.

**Requirements:** R1, R2, R3, R6, R7, R8, R11; KTD1, KTD2, KTD3, KTD8.

**Dependencies:** U1.

**Files:**
- `Controller/Oa4mpClientCoNamedConfigsController.php`
- `View/Oa4mpClientCoNamedConfigs/manage.ctp`, new `View/Oa4mpClientCoNamedConfigs/confirm.ctp`
- `Lib/lang.php` (confirmation text for apply and removal, the JWT sentence, nothing-changed, cleanup-incomplete, public refusal)
- `Test/Case/Controller/NamedConfigApplyRemoveTest.php` (new); update the Named-config `manage()` cases in `Test/Case/Controller/ValidateBeforeServerWriteTest.php`

**Approach:**
1. Keep the existing allow-list check first, then refuse a public client, then apply KTD8's no-op rule.
2. Without the `confirmed` flag, render the confirmation page: apply text, removal text, and the JWT sentence when the client has an access token row with `is_jwt` set.
3. With the flag, build the stripped or reset payload (KTD2), send it, and on acceptance run the Registry writes in KTD3 order, removal using the U1 defaults helper. A removal is not sent when the prune that ran after loading the client failed (KTD3).
4. The confirmation page re-posts the choice; the server re-validates it rather than trusting the hidden field.

**Patterns to follow:** the current `manage()` allow-list and error flashes; payload assertions via the fake server's recorded edit data in `Test/Case/Controller/ValidateBeforeServerWriteTest.php`.

**Test scenarios:**
- Apply without the flag on a client with JWT on: confirmation page rendered with the JWT sentence; no server call; nothing written. Covers AE1, R1.
- Apply without the flag on a client with Require Active Status on: the confirmation page says Require Active Status and the Authorized User Group stop being enforced and the Named configuration's script must enforce them. Covers R1 (cilogon/Oa4mpClient#59).
- Apply confirmed: the sent payload carries the Named configuration and no scope, claim, authorization, access token, LDAP or DynamoDB section; afterwards those rows are gone and `named_config_id` is set. Covers AE1.
- Apply confirmed, server returns 0, then 2: nothing deleted; `named_config_id` unchanged. Covers AE2.
- Switching from one Named configuration to another without the flag: confirmation page. Covers AE4.
- Removal without the flag: removal confirmation page; nothing sent.
- Removal confirmed on an older client still holding claims: the payload carries `openid`, Require Active Status and no claims; afterwards the old claims are gone and the defaults exist. Covers AE5, R8.
- Choosing "none" on a client with no Named configuration: nothing-changed flash; no server call; its claims are untouched.
- Re-saving the applied Named configuration with no access token row: nothing sent. With an access token row: confirmation page, and the confirmed apply deletes the row.
- A public client posting a Named configuration, with or without the flag: refused, nothing sent. Covers AE7.
- A confirmed post naming another Admin client's Named configuration: refused by the allow-list, nothing sent.
- Server accepts, then a claim delete fails: cleanup-incomplete error, no success flash.
- Server accepts removal, then creating the defaults fails: cleanup-incomplete error, no success flash.
- Confirmed removal on an older client whose leftover claim delete is forced to fail: no server call, `named_config_id` unchanged, the claim row still exists, cleanup-incomplete error.

**Verification:** the new test file passes and the updated `ValidateBeforeServerWriteTest` cases pass with the confirmation flag.

### U5. Edit page while a Named configuration is applied

**Goal:** The edit page cannot recreate replaced rows.

**Requirements:** R13; KTD4.

**Dependencies:** U1.

**Files:**
- `Controller/Oa4mpClientCoOidcClientsController.php` (skip LDAP conversion)
- `Test/Case/Controller/NamedConfigEditPageTest.php` (new)

**Approach:**
1. Skip the LDAP-to-claim conversion when `named_config_id` is set.
2. No POST or view change is needed: `editDataForStoredClient()` (#53) already drops any posted LDAP or DynamoDB section, the edit form has no claim-source fields, and the edit POST's DynamoDB refresh does nothing for a client with no per-client row, which is the state after the U1 prune.

**Patterns to follow:** the existing LDAP conversion block in the same controller.

**Test scenarios:**
- GET for a Named-configuration client with an unconverted LDAP search attribute: no claim row created.
- POST for a Named-configuration client carrying a DynamoDB section: no DynamoDB row created or changed; name and home URL still saved. This pins existing behavior, so it is exempt from the red-proof gate.
- Control: GET for an ordinary client with an unconverted search attribute still converts it.

**Verification:** the new tests pass; existing LDAP conversion tests stay green.

### U6. Characterization tests, learnings and project docs

**Goal:** Tests, learnings and the glossary describe the new behavior.

**Requirements:** R9; supports R1-R13.

**Dependencies:** U3, U4.

**Files:**
- `Test/Case/Model/NamedConfigClaimSyncTest.php`, `Test/Case/Model/ClaimCfgContractTest.php` (`cfg_shape/named_config` row), `Test/Case/Model/NamedConfigAuthorizationCfgTest.php` (reword; behavior unchanged)
- `docs/solutions/logic-errors/oa4mp-named-config-claims-inert-2026-08-22.md` (mark the remedy done, citing this work)
- `CONCEPTS.md` ("Named configuration" entry)
- `CHANGELOG.md`, `Test/run.sh` (floor and dated history paragraph)

**Approach:**
1. Reword the three characterization tests so their docblocks describe current intent: the cfg builder still never emits a Named-configuration client's own claims or authorization args, and removal now sends defaults instead of reviving them.
2. Update the learning and the glossary entry to the replaced-and-deleted model.
3. Raise `min_tests_run` to three below the new total with a dated paragraph.

**Test expectation:** none beyond the rewording -- these tests keep their assertions.

**Verification:** the suite passes at the new floor; grep finds no remaining "kept but not sent" wording in `CONCEPTS.md` or the learning.

---

## Operational Notes

- **Public clients with a Named configuration (R12):** before or right after merge, the maintainer finds public clients whose `named_config_id` is set, clears it, and sets their scopes on both the Registry and the OA4MP server copy to what they should send. The plugin will otherwise show such a client as out of sync once its stored scopes differ from the Named configuration's.
- **Older clients (R10):** cleanup happens on first page view, so no deploy step is needed. Clients with JWT access tokens keep them until a confirmed apply or removal.
- **No QDL or cfg contract change:** the plugin emits no new cfg keys; it only stops emitting a Named-configuration client's own access token setting after a confirmed apply.

---

## Verification Contract

| Gate | Command or check | Applies to |
|---|---|---|
| Full hermetic suite | `Test/run.sh` prints `ALL_TESTS_PASSED` | all units |
| Test-count floor | `min_tests_run` in `Test/run.sh` raised with a dated paragraph | U6 |
| Syntax | `php -l` on every changed PHP file | all units |
| Red proof | each new or rewritten test seen failing before its change, except tests the plan marks as pinning existing behavior | U1-U5 |
| Source checks | tab conditions and helper call sites (U2); #39 view checks rewritten (U3) | U2, U3 |
| Docs | learning and `CONCEPTS.md` updated; CHANGELOG entry cites cilogon/Oa4mpClient#58 and #59 | U6 |

---

## Definition of Done

- Every requirement R1-R13 is covered by a passing test or, for R12, by the Operational Notes step.
- `Test/run.sh` passes with the raised floor, and `php -l` is clean.
- No #39 read-only test is deleted without a replacement asserting the new behavior.
- No code from abandoned approaches remains in the diff.
- The PR body says "Fixes #58" and "Fixes #59", links the updated learning, and lists the R12 manual step for the maintainer.
