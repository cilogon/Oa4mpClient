---
title: OIDC Clients Main-Menu Link for Admins - Plan
type: fix
date: 2026-11-16
topic: oidc-clients-menu-for-admins
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-plan-bootstrap
execution: code
---

# OIDC Clients Main-Menu Link for Admins - Plan

## Goal Capsule

- **Objective:** Platform admins, and CO admins of a CO that uses the plugin, find "OIDC Clients" in the main (left-hand) menu whether or not a delegated management group is set (cilogon/Oa4mpClient#78).
- **Means:** The plugin's menu hook also adds its main-menu link for those admins. Who may open, edit or delegate is unchanged (KD1, KTD1).
- **Product authority:** The project maintainer.
- **Execution profile:** One Oa4mpClient pull request from the `skoranda-agent` fork, branched in place from `main` per AGENTS.md "Git, Remotes, and Pushing". The PR closes #78.
- **Stop conditions:** Stop and ask if a unit would change any value `permissionSet()` returns, change the menu for a person who is neither an admin nor in a management or authorization group, or if `Test/run.sh` cannot reach `ALL_TESTS_PASSED`.
- **Finisher:** `ce-work` implements, verifies and opens the PR. The maintainer merges it and checks the menu in a running Registry.
- **Open blockers:** None.

## Product Contract

### Summary

The main-menu "OIDC Clients" link is shown to platform admins in every CO, and to CO admins in their CO when it has at least one OIDC admin client. Delegated managers and authorization-group editors keep seeing it as today. The Configuration menu entry and every permission stay as they are.

### Problem Frame

CO admins and platform admins can always open the OIDC Clients page: `permissionSet()` lets them in, and the plugin always lists the page under Configuration, which core shows only to them. The plugin's menu hook in `Model/Oa4mpClient.php` adds the main-menu link only for active members of an admin client's management group or an OIDC client's authorization group. That link was added with delegated management (`4cb64bd`) so delegates, who have no Configuration menu, could find the page.

As a result an admin sees the shortcut only by coincidence. Where the management group happens to be CO:admins, or the admin belongs to the chosen group, the link is there. Otherwise it is not, which is what the reporter of #78 hit.

### Key Decisions

- KD1. **Change the menu only.** (session-settled: user-directed -- chosen over the issue's proposal to treat an unset management group as CO:admins: that would make CO:admins managers and leave the delegate page showing no group while one was in effect, a heavier change than a menu shortcut needs.) Governs R1, R2, R4.
- KD2. **Include platform admins, in every CO.** (session-settled: user-directed -- chosen over limiting them to COs with an admin client, to COs they belong to, or guessing the CO from the page URL: the menu hook cannot reliably tell which CO a platform admin who is not a member of it is viewing, and this matches the Configuration menu.) Governs R2.
- KD3. **CO admins get the link only where their CO has an OIDC admin client, and COU admins do not get it.** (session-settled: user-approved -- the link would otherwise lead to an empty page, and COU admins cannot open the page.) Governs R1, R3.

### Requirements

**Who sees the main-menu link**

- R1. A CO admin, meaning an active member of the CO's own admins group with no COU, sees the main-menu "OIDC Clients" link when their CO has at least one OIDC admin client.
- R2. A platform admin sees the main-menu link in every CO, whether or not they are a member of the CO they are viewing, and whether or not it has an admin client.
- R3. A COU admin who is not otherwise covered does not see the link.
- R4. Delegated managers and authorization-group editors see the link exactly as today. A person who matches none of the rules sees no link.

**What does not change**

- R5. The Configuration menu entry, `permissionSet()`, and the delegate page behave exactly as before.

### Scope Boundaries

- Treating an unset management group as CO:admins (the issue's proposal) is not built. See KD1.
- The existing per-page cost of loading every admin client, OIDC client and group membership stays as it is. The new checks only add small lookups.
- Considered and not built: making the link conditional on the CO being viewed for platform admins. The menu hook has no reliable way to know that CO (KTD3). A core change passing the current CO to `cmPluginMenus()` would allow it.

### Deferred to Follow-Up Work

- A delegated manager of CO A viewing a page in CO B may have the main menu worked out from CO A's clients, because the hook uses the CO of the session's CO person. Record only; no evidence it misleads anyone today.
- `Oa4mpClientAuthzComponent::isOa4mpAdmin()` compares the result of `Session->check()` (a boolean) against the configured username list, so with `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` set it reports every logged-in user as an OA4MP admin. Nothing reads `$p['oa4mp_admin']` today. Worth its own issue.

## Planning Contract

### Key Technical Decisions

- KTD1. **Split the hook into a session reader and a testable decision.** `cmPluginMenus()` reads `Auth.User.co_person_id` and `Auth.User.username` from the session and hands them to a new model method that returns the menus. Tests call that method with fixture ids and usernames, because the thin runner has no controller session. Governs R1-R4.
- KTD2. **Detect a platform admin the way core does.** Core's `RoleComponent::identifierIsCmpAdmin()` finds the login identifier's CO person in the COmanage CO (`Co.name` = `DEF_COMANAGE_CO_NAME`, status Active) and checks membership of that CO's admins group. The model repeats that lookup with `CoPerson::idsForIdentifier($username, null, true)` and a CoGroup query, since a model cannot use the controller component. Like core, it answers "not a platform admin" for an empty username and when `idsForIdentifier()` throws `InvalidArgumentException` (no matching login identifier, core `Model/CoPerson.php:910`), because the hook runs on every page. Governs R2, R4.
- KTD3. **Platform admins get the link regardless of the CO in the session.** When a platform admin views a CO they are not a member of, core writes their COmanage-CO person into `Auth.User.co_person_id` (core `RoleComponent.php:542-552`), so the hook cannot tell which CO is on screen. Core adds the on-screen CO to the link itself (core `Lib/util.php:434`), so it still opens the right page (KD2). Governs R2.
- KTD4. **CO admin check uses the session person's CO.** For a CO admin, `Auth.User.co_person_id` is their person in the CO being viewed, set by core on every request. The hook already derives `coId` from it and already loads that CO's admin clients, so R1's "has an admin client" test is that list being non-empty. The admins group is the CoGroup with `group_type` `GroupEnum::Admins` and no `cou_id`. Governs R1, R3.
- KTD5. **One membership predicate.** The "active, current, not deleted, not an archived row" test on a group member is written out twice today. Extract it into one private helper used by the two existing loops and the new admins check, without changing its conditions. Governs R1, R4.

### Assumptions

- The test database has, or a fixture can create, a COmanage CO with an Active status and a login identifier for a test CO person. If the suite cannot create one safely, the platform-admin scenarios exercise the lookup through a seam and the remaining gap is recorded in the PR.

## Implementation Units

### U1. Show the main-menu link to admins

- **Goal:** The menu hook adds the main-menu "OIDC Clients" link for platform admins and for CO admins of a CO with an admin client, as well as for delegates.
- **Requirements:** R1, R2, R3, R4, R5; KTD1-KTD5.
- **Dependencies:** None.
- **Files:**
  - `Model/Oa4mpClient.php`
  - `Test/Case/Model/MenuVisibilityTest.php` (new). This seam calls the model's decision method against real fixture rows, so it catches who gets the link. It does not render the menu, so it misses core's placement and URL building.
  - `Test/lib/Oa4mpFixtures.php`, only if an identifier or COmanage-CO fixture helper is needed.
  - `Test/run.sh` (raise `min_tests_run` with a dated comment).
- **Approach:**
  1. Move the body of `cmPluginMenus()` into a decision method that takes the CO person id and username (KTD1). `cmPluginMenus()` keeps returning the base menus when nobody is logged in.
  2. Extract the membership predicate (KTD5) and use it in both existing loops.
  3. Add the platform-admin check (KTD2, KTD3) and the CO-admin check (KTD4). Either one adds the same `comain` entry the existing loops add.
- **Patterns to follow:** the existing `comain` entry and membership conditions in `Model/Oa4mpClient.php`; fixture helpers `co()`, `adminClient()`, `person()`, `group()` and `member()` in `Test/lib/Oa4mpFixtures.php`; an existing model test such as `Test/Case/Model/RequireActivePredicateTest.php` for runner shape.
- **Execution note:** Write the CO-admin and platform-admin scenarios first and see them fail against the current hook.
- **Test scenarios:**
  - A CO admin of a CO with one admin client and no management group gets the `comain` link.
  - A CO admin of a CO with no admin client gets no `comain` link.
  - A platform admin whose session person is in the COmanage CO gets the `comain` link, including when the session CO has no admin client.
  - A platform admin who is an ordinary member of the CO in the session gets the link.
  - A COU admin who is in no other qualifying group gets no link.
  - A CO admin whose admins-group membership has expired (`valid_through` in the past) or is deleted gets no link.
  - A delegated manager (member of the management group) still gets the link, and an authorization-group editor still gets it.
  - An ordinary CO member in no qualifying group gets no link.
  - With no CO person in the session, only the `cmp` and `coconfig` menus are returned.
  - A session username with no matching login identifier, or an empty username, raises no exception and gives no platform-admin link.
  - The `cmp` and `coconfig` entries are the same in every scenario.
- **Verification:** Every scenario passes, and the existing suite still passes unchanged.

### U2. Record the change

- **Goal:** The changelog and a learning record why admins now see the link and why the issue's proposal was not taken.
- **Requirements:** R5 (records that permissions are unchanged).
- **Dependencies:** U1.
- **Files:**
  - `CHANGELOG.md` (Unreleased entry citing #78).
  - `docs/solutions/` learning on plugin main-menu links: `cmPluginMenus()` has no current-CO input, and `Auth.User.co_person_id` holds the COmanage-CO person when a platform admin views a CO they are not in.
- **Approach:** Follow the format of the existing Unreleased entries and of the learnings under `docs/solutions/logic-errors/`.
- **Test expectation:** none -- documentation only.
- **Verification:** The entry and the learning exist and match what U1 built.

## Verification Contract

| Gate | Command or check | Applies to |
|---|---|---|
| Hermetic suite | `Test/run.sh` prints `ALL_TESTS_PASSED` with the raised `min_tests_run` | U1 |
| Syntax | `php -l` on every changed PHP file | U1 |
| Manual | In a running Registry, as a CO admin of a CO with an admin client and no management group, "OIDC Clients" appears in the main menu; as a platform admin it appears in another CO's main menu and opens that CO's OIDC Clients page | Maintainer, after merge |

## Definition of Done

- U1 and U2 are complete and every U1 test scenario passes.
- `Test/run.sh` reaches `ALL_TESTS_PASSED`, and `php -l` is clean.
- No permission value or Configuration-menu behavior changed (R5).
- No abandoned or experimental code is left in the diff, and the user's untracked files are not committed.
- The PR closes #78 and explains why the menu-only fix was chosen over the issue's proposal.
