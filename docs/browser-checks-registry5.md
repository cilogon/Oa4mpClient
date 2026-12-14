# Browser role checks, Registry 5 edition

Every behavior of the plugin that depends on who is logged in, checked in a
real browser as each role it distinguishes. The scenarios come from the
Registry 4 browser checklist of November 2026, without its LDAP items, with
page details re-derived from this edition's controllers and templates and
from the role rules in `src/Lib/Authz/RoleResolver.php`.

## Run

| | |
|---|---|
| Date | 2026-12-14 |
| Plugin commit | `b46b4c5` (`registry-5` after cilogon/Oa4mpClient#96) |
| Registry core | image built with the core plugin menu hook, commit `d638e4e6` (`oa4mp-workbench-registry:d638e4e67b98`, rebuilt with `workbench/bin/build-image` for this run) |
| Listener | test login, port 8444 |
| Browser | `agent-browser` 0.43.0 (headless Chrome 158), one session per test person through `workbench/bin/browser-session` |

Every outcome below was recorded against that plugin commit and that core
commit. A first run on 2026-11-21 used plugin commit `4e2f3fa`, from before
the pull request stack was rebased and simplified; since then the role
resolver gained its per-request cache and `isMemberOfAny`, saves moved to the
shared step in `ServerWriteTrait`, and the Claims tab setup changed. This run
(cilogon/Oa4mpClient#97) repeated every scenario against the merged code and
every outcome matched the first run. Screenshots were kept outside every
repository; none was taken of an Admin client or DynamoDB configuration page.

### Roles

| Role | Test login |
|---|---|
| Platform administrator on the Admin client allowlist | `wb-platform-admin` |
| Platform administrator not on the allowlist | `wb-platform-admin-unlisted` |
| CO administrator of Workbench CO | `wb-co-admin` |
| Manager (member of the Admin client's management group) | `wb-manager` |
| Editor (member of `Workbench OIDC Client Editors`) | `wb-editor` |
| Ordinary member | `wb-member` |
| Suspended person | `wb-inactive` |
| Login with no Registry record | `wb-no-record` |

Neither platform administrator has a Person record in Workbench CO.

### Workbench data at the time of the run

- Workbench CO has one live Admin client, "Workbench OA4MP Admin Client". Its
  server URL and issuer are placeholders; no OA4MP server answers them. It has
  a DynamoDB Default configuration and is delegated to `Workbench OIDC Client
  Managers`.
- There is no live OIDC client: every OIDC client row from earlier workbench
  work is soft-deleted, and with it every Editor group setting. No live
  client names `Workbench OIDC Client Editors`, so `wb-editor` holds no
  plugin role at all.
- There is no live Named configuration definition.
- No development OA4MP credentials are available here, and no real OA4MP or
  DynamoDB host was contacted. A new OIDC client cannot be created, and the
  edit page of an existing one checks the server's copy before it is shown.

The data was not repaired. Scenarios that need a live client are listed under
"Not run" with what they need.

### What a refusal looks like

Registry 5 core answers a page the logged-in person may not open with a
redirect to `/traffic/prepare-login`, which logs the person in again and
returns to the same page. The browser stops the loop and shows "This page
isn't working" (too many redirects); the access log shows repeated `302`
responses. That is core's behavior, not the plugin's. Below, "refused" means
that response.

## Results

Outcomes: **pass**, **fail**, or **not run** (with the reason).

### Menus

| Scenario | Role | Outcome | Evidence |
|---|---|---|---|
| M1. "OIDC Clients" in the Workbench CO main menu | platform admin | pass | Link present, opens `/oa4mp-client/oa4mp-oidc-clients?co_id=2` |
| | unlisted platform admin | pass | Link present (any platform administrator gets it) |
| | CO admin | pass | Link present |
| | manager | pass | Link present |
| | editor | not run | Needs a live client whose Editor group is `Workbench OIDC Client Editors`; none exists. Observed: no link, which matches the data |
| | member | pass | No link |
| | suspended | pass | Never reaches a CO page: lands on "You are not an active member in any collaboration" |
| | no record | pass | Same notice as suspended |
| M2. "OIDC Clients" on the CO configuration page | CO admin | pass | Listed on `/dashboards/configuration?co_id=2` |
| | platform admin | pass | Listed on the COmanage CO configuration page |
| | unlisted platform admin | pass | Listed on the COmanage CO configuration page |
| M3. CO whose Admin client has no management group (delegation cleared through the Delegate page, then restored) | CO admin | pass | Main-menu link and configuration-page link still present |
| | manager | pass | No main-menu link; OIDC Clients index and add page refused. Link back once the delegation was restored |
| M4. CO admin in a CO with no Admin client: no main-menu link, configuration link present | CO admin | not run | No CO in the workbench where `wb-co-admin` is an administrator and no Admin client exists |
| M5. "OA4MP Admin Clients" in the platform section of the COmanage CO configuration page | platform admin | pass | Listed between COs and Plugins |
| | unlisted platform admin | pass | Absent; COs, Plugins and Traffic Detours only |
| M6. Platform admin opens the OIDC Clients page of a CO they are not a member of | platform admin | pass | Workbench CO index opens. In the COmanage CO the index opens and the add page says no OAuth2 server is configured for this CO |
| | unlisted platform admin | pass | Workbench CO index opens |

### Page access

Pages: OIDC Clients index (`/oa4mp-client/oa4mp-oidc-clients?co_id=2`), add
page (`.../oa4mp-oidc-clients/add?co_id=2`), Admin clients index
(`/oa4mp-client/oa4mp-admin-clients?co_id=1`) and edit page
(`.../oa4mp-admin-clients/edit/1`), Delegate page
(`.../oa4mp-admin-clients/delegate/1`), Named configurations
(`/oa4mp-client/oa4mp-named-configs?oa4mp_admin_client_id=1`) and DynamoDB
Default configuration (`/oa4mp-client/oa4mp-default-dynamo-configs?oa4mp_admin_client_id=1`).

| Scenario | platform admin | unlisted platform admin | CO admin | manager | editor | member | suspended | no record |
|---|---|---|---|---|---|---|---|---|
| P1. OIDC Clients index | pass: opens | pass: opens | pass: opens | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused |
| P2. Add an OIDC client | pass: opens | pass: opens | pass: opens | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused |
| P3. Admin clients index and edit | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused |
| P4. Delegate an Admin client | pass: opens | pass: refused | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused |
| P5. Named configurations | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused |
| P6. DynamoDB Default configuration | pass: opens | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused | pass: refused |

For the editor, P1 and P2 are refused because no live client names the
Editor group; the refusal is right for this data. The editor's own access is
under "Not run".

### Adding an OIDC client

| Scenario | Role | Outcome | Evidence |
|---|---|---|---|
| N1. Add with a refresh token lifetime over one year (40000000) | platform admin | pass | Page shows "Please supply a value less than one year (31536000)", keeps name, home URL, email and lifetime; no client row created |
| | unlisted platform admin | pass | Same |
| | CO admin | pass | Same |
| | manager | pass | Same |

The add action validates the whole new client before it builds a server
request, so these posts sent nothing to OA4MP. No client row with the test
names exists, and the log has no "creating a new OIDC client failed" line.

### Admin client and delegation

| Scenario | Role | Outcome | Evidence |
|---|---|---|---|
| D1. Edit the Admin client and save without changes | platform admin | pass | "Saved"; the stored secret was kept with the secret field left blank. Local save only, no server call |
| D2. Save the Delegate page | CO admin | pass | "Saved", management group unchanged |
| D3. Delegate to a group of another CO, by editing the form's option value in the browser to the COmanage CO's admin group | CO admin | pass | "Please choose an active group of this CO"; management group unchanged |

## Not run

Each needs a live OIDC client, the development OA4MP tier, or both. Creating
or editing a client, and opening an existing client's edit page, ask the
OA4MP server; none may be contacted here. Run these in the workbench against
the development OA4MP tier, through an Admin client no other Registry uses.

| Scenario | Role | Needs |
|---|---|---|
| X1. Correct the refused value and save: exactly one client created, nothing left from the refused try | CO admin | development OA4MP tier |
| X2. Edit a client whose home URL has leading or trailing spaces: saved trimmed, next edit not refused as out of sync | CO admin | live client, development OA4MP tier |
| X3. Edit an existing client's refresh token lifetime to an invalid value: error, nothing saved, client not left out of sync | CO admin | live client, development OA4MP tier |
| X4. Callbacks: add with a stray space (saved trimmed), edit, delete, list links open the right client | CO admin | live client, development OA4MP tier |
| X5. Authorization: Require Active Status on from creation; unchecking clears the Active Status Redirect URL; No Record Redirect URL saves trimmed; read-only on a public client | CO admin | live confidential and public clients, development OA4MP tier |
| X6. Access Token: read-only on a public client; JWT Format saves on a confidential client | CO admin | live clients, development OA4MP tier |
| X7. Claims: `cilogon_sub` as a claim name shows a warning and disables Save; a forced post is refused before the server; add, edit, delete touch only that client | CO admin | live client with a DynamoDB configuration, development OA4MP tier |
| X8. Scopes, refresh token and Editor group pages: invalid input shown with input kept; a failed save after the server accepted is reported; the group list holds only the CO's groups | CO admin | live client, development OA4MP tier |
| X9. Named configuration: apply with confirmation and warning, tabs hidden or read-only, remove back to new-client defaults, not offered on a public client | CO admin | live clients, a Named configuration definition, development OA4MP tier |
| X10. Rotate the AWS credentials in the DynamoDB Default configuration, then edit an existing DynamoDB client: edit succeeds, no out-of-sync error | platform admin | live DynamoDB client, development OA4MP tier |
| X11. Hand-edited ids in client forms (client edit, callback, claim): only the client in the address changes; a group from another CO is refused on the Editor group page; the other client stays in sync | CO admin | two live clients, development OA4MP tier |
| X12. The index lists every client to an administrator, a manager's managed clients, an editor's own clients | platform admin, CO admin, manager, editor | live clients, one with the Editor group |
| X13. Editor gets the main-menu link and may edit their client; a manager not in that client's Editor group loses edit rights on it | editor, manager | live client whose Editor group is `Workbench OIDC Client Editors` |
| X14. Login through a client requiring a group or Active status: no-record login sent to the No Record Redirect URL, or refused (`access_denied`) without it | no record | development OA4MP tier and a client registered there |
| X15. Login through a client requiring Active status with an Active Status Redirect URL: suspended person sent there; Active check comes before the group check | suspended | development OA4MP tier and a client registered there |
| X16. Login through a client with an Authorized User Group: a member of the group is admitted | member | development OA4MP tier, DynamoDB records |
| X17. Key claim: a DynamoDB client with a claim named `sub` works through login, token, refresh and userinfo; `cilogon_sub` appears only with `org.cilogon.userinfo` | member | development OA4MP tier, DynamoDB records |

## Counts by role

| Role | Pass | Fail | Not run |
|---|---|---|---|
| platform admin | 12 | 0 | 2 |
| unlisted platform admin | 11 | 0 | 0 |
| CO admin | 12 | 0 | 12 |
| manager | 9 | 0 | 2 |
| editor | 6 | 0 | 3 |
| member | 7 | 0 | 2 |
| suspended | 7 | 0 | 1 |
| no record | 7 | 0 | 1 |

## Observations

Not role-dependent and not counted above.

- The Named configurations page of an Admin client with no live definitions
  shows "Oa4mpNamedConfigs" as its heading. Core's subnavigation falls back to
  the controller name when a nested plugin index has no rows; the page title
  is right ("Named Configurations").
- The add page's breadcrumb reads "Oa4mpOidcClients" rather than "OIDC
  Clients", and the Delegate page's reads "Oa4mpAdminClients" rather than
  "OA4MP Admin Clients".
- A refused page ends in a redirect loop in the browser (see "What a refusal
  looks like"). That is core's handling of a permission failure when debug is
  off.

## Running these again

1. Start the workbench on an image with the core menu hook
   (`WORKBENCH_IMAGE=<image> workbench/bin/up`) and run `workbench/bin/seed`.
   If the image is gone, rebuild it from the hook checkout with
   `workbench/bin/build-image --registry <checkout> --commit <hook commit>`.
2. Open a session per test person with `workbench/bin/browser-session <login>`
   and drive it with `agent-browser --session <login> ...`.
3. Keep screenshots outside the repository and never take one of an Admin
   client or DynamoDB configuration page.
4. Put the workbench back on the pinned image with `workbench/bin/up`.
