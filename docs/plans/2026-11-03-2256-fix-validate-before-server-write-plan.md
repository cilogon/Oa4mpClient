---
title: Validate Before Every OA4MP Server Write - Plan
type: fix
date: 2026-11-03
topic: validate-before-server-write
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-brainstorm
execution: code
---

# Validate Before Every OA4MP Server Write - Plan

## Goal Capsule

- **Objective:** On the pages this work covers, input the Registry's rules would refuse never reaches the OA4MP server. So such input can no longer leave a client out of sync, and a rejected "add client" no longer leaves a client behind on the server. A save that fails for some other reason after the server accepted the change is reported rather than hidden (R4).
- **Means:** Apply the pattern from cilogon/Oa4mpClient#49 to every remaining page that writes to the OA4MP server (KTD1, KTD2, KTD4).
- **Product authority:** The developer. The Product Contract wins on product behavior; the Planning Contract's KTDs win on mechanism.
- **Execution profile:** One branch and one pull request in this repo, pushed to `bot` and opened against `cilogon/Oa4mpClient` (AGENTS.md "Git, Remotes, and Pushing"). Units land as separate commits in the order U1-U7.
- **Stop conditions:** Stop and report if a valid submission would send the server anything different from what it sends today (R10). Also stop if an existing test has to change its expected server payload or its source-text expectations to pass (KTD3).
- **Finishing:** `ce-work` implements and verifies with `Test/run.sh` and `php -l`. The developer merges the pull request.
- **Open blockers:** None.

---

## Product Contract

Product Contract preservation: restructured, no scope change. The four "Deferred to Planning" questions are answered by KTD5, KTD6, KTD1 and KTD4, and were removed from Outstanding Questions. The harness assumption was corrected to what research found. Scope Boundaries gained the non-goals and follow-ups found in planning.

### Summary

The remaining pages that send a change to the OA4MP server now check it against the Registry's rules first: refresh tokens, access tokens, access controls, scopes, named config selection, and OIDC client add and edit. Rejected input never reaches the server, stays in the form, and comes back with field errors. A Registry save that fails after the server accepted the change is reported as an error, never as success.

### Problem Frame

cilogon/Oa4mpClient#48 showed what goes wrong when a page sends a change to the OA4MP server before the Registry checks it. The server accepts the change, the Registry refuses to save it, and the two disagree. The synchronization check then blocks every later edit of that client, and an operator has to correct the server copy by hand. cilogon/Oa4mpClient#49 fixed this for callbacks and the Authorization tab only.

The same order is still used everywhere else the plugin writes to the server. Three of those pages can drift through ordinary use:

- **Refresh tokens:** the lifetime is a free-text field. A value over one year (31536000) or a non-integer goes to the server, then fails the Registry's rule, and the page still reports success.
- **OIDC client edit:** a blank name, a home URL the URL rule refuses (such as `not a url`), or a bad contact address goes to the server, then fails the Registry save. The page does show an error, but the server already holds the new values.
- **OIDC client add:** the same invalid input creates the client on the server before the Registry save fails. Nothing undoes the creation, and the client ID and any secret are never shown. Each corrected retry creates another server-only client that the Registry cannot see, edit, or delete.

Access tokens, access controls, scopes, and named config selection use checkbox and select inputs whose ordinary values always pass. They drift only from a hand-built request. Of these, only the named config page checks its save result.

### Key Decisions

- **Cover all six controllers in this work.** The four pages that drift only from a hand-built request are small once the shared test harness exists, and leaving them would keep the unsafe order in the codebase. Governs R1-R11. (session-settled: user-directed -- chosen over fixing only refresh tokens and OIDC client add/edit, and over fixing refresh tokens alone)
- **Ship as one pull request.** One fix, one regression test file, one changelog entry. (session-settled: user-directed -- chosen over two pull requests split by risk and over one pull request per controller)
- **Fix each page, following #49, rather than adding a shared gate in front of the server or saving locally first.** It reuses the pattern and harness that just shipped and keeps each change local. Governs R1-R3. (session-settled: user-approved -- chosen over one shared validation gate before every server call, which still needs each model's rules and departs from #49, and over saving locally in a transaction first, which reverses the existing order and makes rollback hard in CakePHP 2)
- **A failed save after the server accepted is reported, not undone.** Once the input has been checked, such a failure means a fault such as a database error. Trying to undo the server change could fail in turn and mask the original fault. Governs R4, R5. (session-settled: user-approved -- chosen over attempting to revert the server change)
- **OIDC client add checks the whole client before asking the server to create it.** This is the only way to stop server-only clients from appearing. Governs R7. (session-settled: user-approved -- chosen over creating first and deleting the server client when the save fails)

### Requirements

**Check before sending**

- R1. Before it contacts the OA4MP server, each in-scope action checks against the Registry's validation rules all the data its later save will write, including every associated row that save writes. The in-scope actions are refresh tokens `manage()`, access tokens `manage()`, access controls `manage()`, scopes `edit_scopes()`, named configs `manage()`, and OIDC clients `add()` and `edit()`.
- R2. When the check fails, nothing is written to the OA4MP server (no edit or create request is sent), the page shows the field errors, and the submitted values stay in the form. The read-only synchronization check that runs when the page is shown again still runs, as on the pages fixed by #49.
- R3. When the check passes, the server receives the input exactly as the check left it, so the server and the Registry store the same values.

**Reporting the save**

- R4. When the server accepts a change and the Registry save then fails, the page reports an error and never a success message.
- R5. A failure under R4 does not try to undo the change on the server.
- R6. On the scopes page, a failure to add or remove any scope row counts as a failed save under R4.

**Per-page behavior**

- R7. On OIDC client add, data that fails the check creates nothing on the OA4MP server; the check covers the whole new client, including its contact email and the configuration rows copied from the admin client's defaults.
- R8. On OIDC client edit, the refreshed DynamoDB configuration is still saved only after the server accepts the edit, as today; only the check from R1 is added in front of the server call.

**Unchanged behavior**

- R9. The pages already fixed by #49 (callbacks and the Authorization tab), the claims pages, admin clients, and named config add and edit keep their current behavior.
- R10. A valid submission on any in-scope page sends the server the same data, shows the same success message, and lands on the same page as it does today.

**Regression coverage**

- R11. Each in-scope action has regression tests that drive it through a fake OA4MP server. They cover three cases: rejected input never reaches the server and is kept in the form; valid input reaches the server and succeeds; and a server-accepted change followed by a failed save reports an error.

### Acceptance Examples

- AE1. **Covers R1, R2.** **Given** a confidential client, **when** an admin enters a refresh token lifetime of `99999999` and saves, **then** nothing is written to the OA4MP server, the page shows the lifetime error with `99999999` still in the field, and the client's next edit is not blocked as out of sync.
- AE2. **Covers R1, R2, R7.** **Given** the add client form, **when** an admin submits a blank name or the home URL `not a url`, **then** no client is created on the OA4MP server, and the form comes back with the field errors and the entered values.
- AE3. **Covers R1, R2.** **Given** an existing client, **when** an admin edits it and clears the name, **then** nothing is written to the OA4MP server, and the client can be edited normally once the name is filled in.
- AE4. **Covers R4, R5.** **Given** valid refresh token input, **when** the server accepts it but the Registry save fails, **then** the page shows an error rather than success, and nothing is sent to the server to undo the change.
- AE5. **Covers R1, R2.** **Given** the scopes page, **when** a hand-built request posts a scope value outside the allowed list, **then** nothing is written to the OA4MP server and the page shows an error.

### Scope Boundaries

- No repair path for clients already out of sync; the server copy is still corrected by hand.
- Server-only clients left by earlier failed adds are not found or removed.
- No shared validation gate in front of the server; that is a possible later refactor if more write paths appear.
- The claims controller stays as it is under R9; it already reports drift after the fact (see `docs/solutions/logic-errors/oa4mp-claim-migration-three-latent-bugs-2026-05-18.md`).
- No change to the delete paths or to the synchronization check itself.
- Considered and not built: keeping the typed values when a rejected post finds the client already out of sync. The page redirects on an unsynchronized client today, and that guard stays first. Evidence that would change this: operators losing input on clients that are out of sync for reasons they can't fix themselves.
- Considered and not built: a specific field highlight when an admin client has no default DynamoDB configuration. The add form shows the generic "recheck the highlighted fields" error with nothing highlighted, but nothing is created on the server, which is the outcome R7 needs. Evidence that would change this: admins hitting it in practice.

#### Deferred to Follow-Up Work

- OIDC client edit saves the posted hidden `oa4mp_identifier` and `admin_id` as posted, while the server receives the stored values. A hand-built post can make them disagree. That is the same class of drift, but through fields no form shows, so it is outside R1.
- The access control page does not check that a posted group is one the editor may choose. That is a permissions gap, not drift.
- Pre-existing redirect defects that the harness cannot see: the refresh tokens page's unsynchronized redirect lacks plugin and controller, and `beforeFilter` in the named configs controller clears `cur_co`.

### Dependencies / Assumptions

- Ordinary use of the access token, access control, scopes, and named config pages cannot submit a value that fails validation: their inputs are a checkbox, selects, and checkboxes (`View/Oa4mpClientAccessTokens/manage.ctp`, `View/Oa4mpClientAccessControls/manage.ctp`, `View/Oa4mpClientCoScopes/fields.inc`). Among these four pages, only the refresh token lifetime is free text (`View/Oa4mpClientRefreshTokens/manage.ctp`).
- The #49 harness (`Test/lib/Oa4mpWritePathHarnesses.php`) drives the manage and edit pages once each has a server factory. OIDC client add and the failed-save case need it extended (U1, KTD7).

### Sources / Research

- cilogon/Oa4mpClient#48 (issue of record for the original drift) and cilogon/Oa4mpClient#49 (the fix pattern being reused).
- `docs/solutions/logic-errors/oa4mp-url-whitespace-server-first-write-drift-2026-11-02.md`: the learning from #49. It covers why a model-side normalization alone can create drift wherever data is marshalled for the server before validation runs.
- `docs/solutions/` entries on the DynamoDB refresh ordering on OIDC edit (#25) and Require Active Status on new confidential clients (#31). The ordering stays (R8). New confidential clients must still be saved and sent with `require_active` set.
- Current server-first sites:
  - `Controller/Oa4mpClientRefreshTokensController.php:72-84`
  - `Controller/Oa4mpClientAccessTokensController.php:71-83`
  - `Controller/Oa4mpClientAccessControlsController.php:107-119`
  - `Controller/Oa4mpClientCoScopesController.php:80-118`
  - `Controller/Oa4mpClientCoNamedConfigsController.php:283-298`
  - `Controller/Oa4mpClientCoOidcClientsController.php:152-184` (add) and `:455-507` (edit)
- Validation rules relied on:
  - `Model/Oa4mpClientRefreshToken.php` (`token_lifetime`: natural number, at most 31536000)
  - `Model/Oa4mpClientAccessToken.php` (`is_jwt`)
  - `Model/Oa4mpClientAccessControl.php` (`co_group_id`)
  - `Model/Oa4mpClientCoScope.php` (`scope` list)
  - `Model/Oa4mpClientCoOidcClient.php` (`name`, `home_url`, required `proxy_limited`)
  - `Model/Oa4mpClientCoEmailAddress.php` (`mail`)
  - `Model/Oa4mpClientDynamoConfig.php` (required credentials and table)
- Pattern and harness to reuse:
  - `Controller/Oa4mpClientCoCallbacksController.php` and `Controller/Oa4mpClientAuthorizationsController.php`, which have the check-first, report-save version and a `_oa4mpServer()` factory.
  - `Test/lib/Oa4mpWritePathHarnesses.php`, `Test/lib/Oa4mpClaimsControllerHarness.php` (base fake server) and `Test/Case/Controller/UrlWhitespaceWritePathTest.php`.
- CakePHP 2.10.24 behavior the plan relies on:
  - `Model::create()` clears `validationErrors`, and `saveField()` calls `create(false)`.
  - `validateAssociated()` takes its data by reference and rewrites it.
  - `saveAssociated()` has no validate-only mode.

---

## Planning Contract

### Key Technical Decisions

- KTD1. **Each action checks with the same model validation its save runs, on the exact data it will save.** This instantiates the per-page Key Decision (R1-R3). How each page does it:
  - The single-model pages (refresh tokens, access tokens, access controls) use the #49 shape: `create(false)`, `set`, then `validates()`, after which the model's data is copied back into the request.
  - OIDC client add and edit validate a copy of the associated payload with `validateAssociated(..., deep)`. A copy, because that call rewrites its argument. `proxy_limited` is set to `'0'` on the copy, because the model requires it and today it is set only after the server call.
  - On add, the checked payload is the `$saveData` from `newClientData()`, so the check, the server call, and the save all use the same data.
  - The OIDC copy's rewrite is structural only: none of the models in those payloads changes a value while validating. The Authorization model trims redirect URLs, but neither OIDC payload carries one. So sending and saving the original data meets R3. If any of these models gains value-changing validation, its checked values must be carried back before the server call, as the single-model pages do.
  - Rationale: `saveAssociated(..., validate 'first')` already runs this same pass, so the check accepts exactly what the save accepts.
- KTD2. **Rejected input is captured before the GET tail and restored after it.** Every GET tail ends by replacing `request->data` with the stored client. On OIDC edit (and on named config manage), the tail's `saveField('oa4mp_server_extra')` also clears `validationErrors`. On a rejected post, each action keeps the posted section and the errors in locals and lets the tail run (sync verify, extras). It then lays the posted section over the stored client data and restores the errors. Governs R2. The Authorization page's late read of `validationErrors` is not copied, because it is unsafe wherever the tail saves the same model.
- KTD3. **Every in-scope controller gets a `_oa4mpServer()` factory, and its call sites keep the local name `$oa4mpServer`.** The harness needs the factory. Three source-text tests pin OIDC controller strings and their order, so they must pass without edits:
  - `Test/Case/Model/CreateTimeCfgTest.php`: the add window from `function add()` to `function calculateImpliedCoId(`.
  - `Test/Case/Model/DynamoDefaultRotationTest.php`: the first occurrences across the whole file.
  - `Test/Case/Controller/UrlWhitespaceWritePathTest.php`: the `home_url` trims.

  Because of them, new OIDC check and form-setup code lives in helper methods defined after `edit()`. No new `try {` goes inside the add window, and no new literal `oa4mpEditClient(` or `saveAssociated($this->request->data)` appears before the existing ones.
- KTD4. **A post-accept save failure flashes a new per-page error and then follows the success path's redirect.** Each page gets a key in the `pl.<model>.er.edit.save` (or `.er.add.save`) style, worded like #49's. The wording says the Registry and the server copies now disagree and that the client must be repaired by hand. After the flash, the page redirects exactly where success would, so the next page load's sync check shows the drift. Governs R4, R5. Per-page notes:
  - Named config's existing failure branch currently `return`s with a broken view. It changes to this shape.
  - OIDC edit shows the new save error in place of `er.fields`, because the input already passed the check.
  - OIDC add never redirects on success: it renders the secret page, which needs the Registry row id. On a failed save it also writes the new OA4MP client ID, never the secret, to the Registry log, so the leftover server-only client can be found. It then redirects to the CO's OIDC client index, not to the secret page and not back into the add form, which would invite a retry that creates another server-only client.
- KTD5. **The scopes check validates every selected row, and rejects a row whose id does not match the stored scope with that id.** Today such a row reaches the server as posted, and the save skips it. Governs R1, AE5. The save loop records any `save()` or `delete()` that returns false and keeps going through every row. It then reports once under KTD4. Governs R6.
- KTD6. **On named config manage, the check is that the selection is `none` or one of the admin client's named configurations.** No model rule runs here: `saveField` skips validation, and the `named_config_id` rule is update-only. The check sets a field error on `Oa4mpClientCoNamedConfig.selected_config_id`, which the view renders. Governs R1.
- KTD7. **The harness forces "server accepted, then save failed" by swapping a model for a test subclass whose write methods return false.** The fake server stays unaware of the database. After `wire()`, the swap replaces either the controller's own model property or a model at an association path. Named config manage writes through `Oa4mpClientCoNamedConfig->Oa4mpClientCoAdminClient->Oa4mpClientCoOidcClient`, so it needs the association path. The subclass returns false from whichever write the page uses (`save`, `saveAssociated`, `saveField`, `delete`). Also in U1:
  - The fake server gains `newClientData()`, delegating to the real model the way `requiresActiveStatus()` does, and a recording `oa4mpNewClient()` with a configurable return.
  - A shared stub `Role` reports a CO admin, so neither the access controls page nor the OIDC add form setup reads the session.
  - The shared trait overrides `render()` to record the view name without rendering, because the thin runner cannot render a full plugin view.
  - Seam limits: it proves the controller's reporting and its order of calls. It does not prove that a real database fault reaches that branch.
- KTD8. **A rejected OIDC add re-renders through the same form setup the GET branch runs.** That setup moves into a helper called from both branches, so a rejected add has the view variables the form needs (`vv_admin_id`, `vv_admin_issuer`, `vv_default_contact_email`, the named config choices). Governs R2, AE2. The helper's limits:
  - It takes the chosen admin client as an argument. A rejected post passes the one matched from the posted `admin_id`, not the named parameter or the first admin client.
  - It sets only view variables and `request->data['Oa4mpClientCoNamedConfig']`.
  - `parent::add()` stays in the GET branch. On a POST, `StandardController::add()` would run `saveAll` on the rejected input and flash duplicate errors.
  - The rejected-post branch returns after the helper so the add view renders.

### High-Level Technical Design

Every in-scope action follows this flow after the change. The only differences between pages are what the check covers (KTD1, KTD5, KTD6) and which save runs.

```mermaid
flowchart TB
  P[POST] --> C{Check all data the save will write}
  C -->|fails| K[Keep posted values and errors in locals]
  K --> T[GET tail: sync verify, server extras]
  T -->|client out of sync| R1[Redirect as today]
  T -->|in sync| O[Overlay posted values, restore errors, render form]
  C -->|passes| S{Server write}
  S -->|0 error or 2 out of sync| T2[Flash as today, fall through to GET tail]
  S -->|accepted| L{Registry save}
  L -->|ok| OK[Success flash, redirect as today]
  L -->|fails| F[Save-error flash, redirect as on success; add logs client ID and redirects to index]
```

### Assumptions

- The contact email's validation error reaches the form. The suite cannot render a full plugin page (see `ViewTitleEncodingTest`), so tests assert model state instead: after a rejected post, the email model's `validationErrors` holds `[0]['mail']`, and so do the restored client errors under `Oa4mpClientCoEmailAddress`. FormHelper resolves `Oa4mpClientCoEmailAddress.0.mail` from that shape, so the input's message shows. The form-error class lookup in `View/Oa4mpClientCoOidcClients/fields.inc`, which reads `['Oa4mpClientCoEmailAddress']['mail'][0]`, misses it. U5 changes that lookup to `['Oa4mpClientCoEmailAddress'][0]['mail'][0]`.

---

## Implementation Units

### U1. Extend the write-path harness

- **Goal:** Let tests drive every in-scope action and force a save failure after the server accepted the change.
- **Requirements:** R11; enables U2-U6.
- **Dependencies:** None.
- **Files:**
  - `Test/lib/Oa4mpWritePathHarnesses.php` (modify)
- **Approach:**
  1. Add one harness class per controller, in the existing `build()` shape: refresh tokens, access tokens, access controls, scopes, named configs, OIDC clients. Each overrides `_oa4mpServer()` through the shared trait.
  2. Extend the fake server with `newClientData()`, delegating to the real model, and a recording `oa4mpNewClient()` whose returned client ID and secret are configurable (KTD7).
  3. Add the model-swap seam: a helper that swaps the controller's model property, or a model at an association path, for a subclass whose named write method returns false (KTD7).
  4. Add a shared `Role` stub that reports a CO admin, used by the access controls and OIDC harnesses. Let the OIDC harness build without a `clientid` named parameter.
  5. Override `render()` in the shared trait to record the view name and return without rendering (KTD7).
- **Patterns to follow:** `Oa4mpCallbacksControllerHarness`, `Oa4mpAuthorizationsControllerHarness`, and `requiresActiveStatus()` delegation in `Oa4mpWritePathOa4mpServer`.
- **Test expectation:** none -- harness only; U2-U6 tests exercise every addition, and an unused seam would show up there as a missing case.
- **Verification:** The existing `UrlWhitespaceWritePathTest` and claims harness tests still pass unchanged.

### U2. Refresh token, access token, and access control pages

- **Goal:** These three `manage()` actions check first, send the checked data, keep rejected input, and report a failed save.
- **Requirements:** R1, R2, R3, R4, R5, R10, R11; AE1, AE4.
- **Dependencies:** U1.
- **Files:**
  - `Controller/Oa4mpClientRefreshTokensController.php` (modify)
  - `Controller/Oa4mpClientAccessTokensController.php` (modify)
  - `Controller/Oa4mpClientAccessControlsController.php` (modify)
  - `Lib/lang.php` (modify)
  - `Test/Case/Controller/ValidateBeforeServerWriteTest.php` (create)
- **Approach:**
  1. Add the `_oa4mpServer()` factory and route each `new Oa4mpClientOa4mpServer()` through it (KTD3).
  2. Before `oa4mpEditClient`, run the single-model check (KTD1). On failure, flash `er.fields` and fall through to the GET tail.
  3. Check the `save()` result and flash the new per-page save error on failure (KTD4).
  4. In the GET tail, keep and restore the rejected section and errors (KTD2), as the Authorization page keeps `$client` underneath for the view's client id and name.
- **Patterns to follow:** `Controller/Oa4mpClientAuthorizationsController.php` `manage()`; the lang keys from #49.
- **Test scenarios:**
  - Covers AE1. Refresh token lifetime `99999999`: no `oa4mpEditClient` call, the stored lifetime is unchanged, `er.fields` is flashed, there is no success flash, and `99999999` is still in `request->data`.
  - A non-integer refresh token lifetime (`abc`) is rejected the same way.
  - A valid refresh token lifetime (`3600`): the server receives `3600`, the stored row holds `3600`, the success flash fires, and the page redirects to manage.
  - Covers AE4. A valid lifetime with the save forced to fail: exactly one `oa4mpEditClient` call, the save-error flash, no success flash, and no second server write.
  - Access token: a hand-built `is_jwt` of `maybe` is rejected with no server write. A valid toggle succeeds. A forced save failure reports the save error.
  - Access control: a hand-built non-numeric `co_group_id` is rejected with no server write. A valid group or blank succeeds. A forced save failure reports the save error.
  - A rejected post whose fake verify reports out of sync still redirects as today, and there is no server write.
- **Verification:** All scenarios pass, and each new test fails when its controller change is reverted.

### U3. Scopes page

- **Goal:** `edit_scopes()` checks every selected row before the server call, and reports any failed row save or delete.
- **Requirements:** R1, R2, R3, R4, R5, R6, R10, R11; AE5.
- **Dependencies:** U1.
- **Files:**
  - `Controller/Oa4mpClientCoScopesController.php` (modify)
  - `Lib/lang.php` (modify)
  - `Test/Case/Controller/ValidateBeforeServerWriteTest.php` (modify)
- **Approach:**
  1. Add the factory (KTD3).
  2. After filtering unchecked rows, validate each selected row's `scope`, and check each id-bearing row against the stored scope with that id (KTD5). Report errors per row index so they map to `Oa4mpClientCoScope.N.scope`.
  3. In the save loop, track every false return from `save()` and `delete()`, finish the loop, then flash the new save error once (KTD4).
  4. Keep and restore the rejected rows over the stored client data in the GET tail (KTD2).
- **Patterns to follow:** the per-row validation loop in `Controller/Oa4mpClientCoNamedConfigsController.php` `validatePost()`.
- **Test scenarios:**
  - Covers AE5. A posted scope value `bogus` (a non-zero string, so it survives the unchecked-row filter): no server write, an error on that row, and the stored scopes unchanged.
  - A posted row with an existing scope's id but a different allowed value is rejected, with no server write.
  - Adding `email` to a client with `openid` and `profile`: the server receives all three, a new row is stored, and the success flash fires.
  - Removing `profile`: the server receives `openid` only, and the `profile` row is deleted.
  - A forced `save()` failure on an added row: one server write, the save-error flash, no success flash, and the remaining rows are still processed.
  - A forced `delete()` failure on a removed row is reported the same way.
- **Verification:** All scenarios pass, and each fails when the scopes controller change is reverted.

### U4. Named config selection page

- **Goal:** `manage()` refuses a selection that isn't `none` or one of the admin client's named configurations, and its failed-save branch reports and redirects.
- **Requirements:** R1, R2, R4, R5, R10, R11.
- **Dependencies:** U1.
- **Files:**
  - `Controller/Oa4mpClientCoNamedConfigsController.php` (modify)
  - `Lib/lang.php` (modify)
  - `Test/Case/Controller/ValidateBeforeServerWriteTest.php` (modify)
- **Approach:**
  1. Add the factory (KTD3).
  2. Before the server call, check the selection against the admin client's named configurations (KTD6). On failure, set the field error, flash `er.fields`, and fall through to the GET tail with the posted selection kept (KTD2).
  3. Replace the failed `saveField` branch's `return` with the KTD4 shape, using a new `pl.oa4mp_client_co_named_config.er.edit.save` key worded like #49's.
- **Patterns to follow:** U2's rejected-input handling.
- **Test scenarios:**
  - Selecting a named config id that belongs to another admin client: no server write, the selection error shown, and the stored `named_config_id` unchanged.
  - Selecting a nonexistent id is rejected the same way.
  - Selecting one of the admin's configs: the server receives that id, it is stored, and the success flash fires.
  - Selecting `none` on a client with a config: the server receives none, and `null` is stored.
  - A forced `saveField` failure: one server write, the save-error flash, a redirect, and no fatal error from a missing view variable.
- **Verification:** All scenarios pass, and each fails when the controller change is reverted.

### U5. OIDC client edit

- **Goal:** `edit()` checks the client and its contact email before the server call, keeps rejected input with its errors, and reports a failed save, keeping the DynamoDB refresh order.
- **Requirements:** R1, R2, R3, R4, R5, R8, R10, R11; AE3.
- **Dependencies:** U1.
- **Files:**
  - `Controller/Oa4mpClientCoOidcClientsController.php` (modify)
  - `Lib/lang.php` (modify)
  - `View/Oa4mpClientCoOidcClients/fields.inc` (modify: the email form-error class lookup; see Assumptions)
  - `Test/Case/Controller/ValidateBeforeServerWriteTest.php` (modify)
- **Approach:**
  1. Add the factory and keep `$oa4mpServer` as the local name (KTD3).
  2. After the existing `home_url` trim, run the associated check on a copy of the posted data with `proxy_limited` set to `'0'` (KTD1). Put it in a helper defined after `edit()`. On failure, flash `er.fields` and fall through to the GET tail without touching the server or the DynamoDB refresh.
  3. Leave the DynamoDB refresh, the server call, the DynamoDB persist, and `saveAssociated` in their current order (R8). On a `saveAssociated` failure, flash the new save error rather than `er.fields` (KTD4).
  4. Capture the rejected data and errors before the GET tail's `saveField`, and restore them after it (KTD2).
- **Execution note:** Run `CreateTimeCfgTest`, `DynamoDefaultRotationTest` and `UrlWhitespaceWritePathTest` after each edit to this file; they pin its text.
- **Patterns to follow:** the `home_url` trim placement from #49; the existing DynamoDB ordering comments.
- **Test scenarios:**
  - Covers AE3. Clearing the name: no `oa4mpEditClient` call, no DynamoDB persist, the name error shown, and the stored name unchanged.
  - A home URL the URL rule refuses (`not a url`; the rule accepts `example.org/app`, since a scheme is optional) is rejected the same way.
  - An invalid contact email (`not-an-email`) is rejected, with no server write. The email model's `validationErrors` holds `[0]['mail']`, and so do the restored client errors under `Oa4mpClientCoEmailAddress` (see Assumptions).
  - A rejected post on a client whose server extras differ from the stored ones still renders the field errors, which proves the restore after `saveField`.
  - A valid edit of the name: the server receives the new name, it is stored, and the success flash fires.
  - A valid edit with the client save forced to fail: one server write, the refreshed DynamoDB row still persisted, the save-error flash, and no success flash.
- **Verification:** All scenarios pass. The three source-text tests pass unchanged. Each new test fails when its part of the change is reverted.

### U6. OIDC client add

- **Goal:** `add()` checks the whole new client before asking the server to create it, re-renders a rejected form fully, and on a failed save after creation reports the error and logs the new client ID.
- **Requirements:** R1, R2, R3, R4, R5, R7, R10, R11; AE2.
- **Dependencies:** U1, U5 (shared factory and check helper).
- **Files:**
  - `Controller/Oa4mpClientCoOidcClientsController.php` (modify)
  - `Lib/lang.php` (modify)
  - `Test/Case/Controller/ValidateBeforeServerWriteTest.php` (modify)
- **Approach:**
  1. After `newClientData()`, run the associated check on a copy of `$saveData` with `proxy_limited` set to `'0'` (KTD1), through the helper from U5. It goes before the existing `try {`, and adds no `try {` of its own (KTD3).
  2. On failure, flash `er.fields`, then run the shared form setup with the posted admin client (KTD8) and return so the add form renders, with nothing sent to the server.
  3. On a `saveAssociated` failure after creation, flash the new add save error, log the new client ID without the secret, and redirect to the CO's OIDC client index (KTD4).
  4. Keep `require_active` set on confidential clients exactly as `newClientData()` builds it.
- **Patterns to follow:** the form-setup code the GET branch already runs; the create-time order that `CreateTimeCfgTest` pins.
- **Test scenarios:**
  - Covers AE2. A blank name: no `oa4mpNewClient` call, the name error shown, the entered home URL still in the form, the form's view variables set for the posted admin client, and no Registry save attempted.
  - Covers AE2. The home URL `not a url` is rejected the same way.
  - An invalid contact email is rejected with no create call, and the email model's `validationErrors` holds `[0]['mail']`.
  - An admin client whose default DynamoDB configuration is missing a required credential: no create call, and the generic field error.
  - A valid confidential client: one create call, the stored client carries the returned client ID and `require_active` set, and the recorded view is `secret`.
  - A valid public client (`public_client` of `1`) creates with no Authorization row. A posted `public_client` of `0` and an absent one both create a confidential client.
  - A valid client with the save forced to fail: one create call, the add save-error flash, the returned client ID written to the log, the secret absent from the log, a redirect to the CO's OIDC client index, and no `secret` view.
- **Verification:** All scenarios pass. `CreateTimeCfgTest` passes unchanged. Each new test fails when its part of the change is reverted.

### U7. Changelog, test floor, and learning

- **Goal:** Record the change for operators, keep the test-count gate honest, and update the #49 learning's follow-up list.
- **Requirements:** R11 (the gate).
- **Dependencies:** U2-U6.
- **Files:**
  - `CHANGELOG.md` (modify)
  - `Test/run.sh` (modify)
  - `docs/solutions/logic-errors/oa4mp-url-whitespace-server-first-write-drift-2026-11-02.md` (modify)
- **Approach:**
  1. Add one Unreleased bullet in the existing style: what failed, for whom, and that clients already out of sync still need the server copy corrected by hand. No PR number until it merges.
  2. Raise `min_tests_run` to the new hermetic count minus 3, with a dated comment paragraph like the #49 one.
  3. In the learning, replace the list of remaining server-first controllers with a pointer to this branch, merge pending.
- **Test expectation:** none -- documentation and gate configuration; `ClaimsControllerHarnessTest::testRunShRequiresAPlausibleTestCount` checks the floor.
- **Verification:** The floor test passes, and the suite reports `ALL_TESTS_PASSED`.

---

## Verification Contract

| Check | Command or evidence | Applies to |
|---|---|---|
| Hermetic suite | `Test/run.sh` reports `ALL_TESTS_PASSED`, with the run count at or above `min_tests_run` | U1-U7 |
| Syntax | `php -l` on every changed PHP file | U1-U6 |
| Source-text pins | `CreateTimeCfgTest`, `DynamoDefaultRotationTest` and `UrlWhitespaceWritePathTest` pass with no edits to those files | U5, U6 |
| Red proof | Each new test fails against the pre-change controller, by stash or revert | U2-U6 |
| No payload change | Existing tests that assert server payloads pass unchanged (R10) | U2-U6 |

## Definition of Done

- Every in-scope action meets R1-R8, and each scenario in its unit passes.
- The Verification Contract rows all hold.
- `CHANGELOG.md`, `Test/run.sh` and the #49 learning are updated (U7).
- No file outside the units' lists changed.
- No abandoned-attempt or debugging code is left in the diff.
