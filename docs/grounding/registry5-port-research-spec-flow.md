# Spec-flow gaps: Oa4mpClient port to Registry 5

Scope: user and operator flows F1-F4 plus the eight flow areas in the brief. Only gaps that would make an implementer invent behavior or produce a wrong outcome. Already settled by the requirements text, CONCEPTS.md or the 7.0.0 manual and so not listed: public/confidential and Admin client are immutable after create (manual:60-75, 255-262); Server-only client is a defined state (CONCEPTS.md:139); three-valued Sync verdict (learnings.md item 4).
Evidence pointers: RR5 = repo-research-registry5.md, RP = repo-research-plugin.md, DY = dynamo.md, LR = learnings.md, MN = manual.md.
Marking: [MAINT] needs the maintainer; [PLAN] planner can decide from evidence (decision given).

## Flows mapped (short)
1. Setup: platform admin activates plugin -> creates Admin client (a Server row of the plugin's `server`-type entry point) -> Dynamo Default -> delegation -> CO admin/manager/editor add or edit clients.
2. Client lifecycle: validate -> server write -> local save -> verify on next edit; delete; failure branches.
3. Named configuration apply/remove, tabs hidden.
4. Claims editor fed by Types, Groups, DynamoDB config.
5. Deletes of referenced things.
6. Catch-up pass (ledger, parity, Hermetic tier).
7. Import and cutover.
8. Workbench up / seed / reset / login switch.

## Gaps, most consequential first

### G1 [MAINT] Where the DynamoDB Default configuration comes from, and what a later change does to existing clients
- Steps: F2 "platform administrator sets Admin client with a DynamoDB Default configuration"; Claims editor; later a provisioner credential or table change.
- Undefined: (a) whether the Default is typed in on the Admin client (7.0.0, a second copy of AWS credentials) or resolved from the CO's DynamoProvisioner target (RR5 s12 gives the lookup idiom; the deferred question R14 is still open); (b) 0 targets, 2+ targets in a CO: not stated; (c) after a change, whether clients keep a per-client snapshot (7.0.0, learnings "snapshot never refreshed") or resolve live.
- Why it matters: `dynamo_module_config` (region, keys, table, partition key) is emitted into every client's cfg. If resolved live, one provisioner change makes every client's expected cfg differ from the server's, every client reports out of sync, and out of sync blocks edits, so no client can be repaired through the plugin (the only 7.0.0 repair text is "email support"). If copied, a rotation leaves server cfgs pointing at dead credentials until each client is edited, and QDL logins fail with no signal. It also decides the shape of AE1 parity fixtures (snapshot present or not).
- Smallest decision: Default is stored on the Admin client and entered by the platform admin (no live lookup of the provisioner); a changed Default is applied by an explicit operator action "re-push Default to clients" that edits each client through the normal write path; the Claims editor shows the Default's table/partition key read-only; with no Default the Claims editor says so and offers no Dynamo claims. A mismatch with the CO's provisioner target (0 or 2+, or different table) is shown as a warning on the Admin client page, never an error. If the maintainer prefers live resolution, he must also say how drift is repaired.

### G2 [MAINT] Manager scope with several Admin clients, and the 7.0.0 manager-loses-edit rule
- Steps: role closure (R16) when the CO has more than one Admin client, and when a client has an Editor group.
- Undefined: 7.0.0 `isManager` is "member of ANY Admin client's manage group in this CO" (RP s.105) and managers lose edit/delete/manage on a client once it has an Editor group unless they are also editors (RP:117-118). Registry 5 chains each client under one Admin client (Server row). R16 says "keep 7.0.0 meaning" but never says whether manager power is per CO or per Admin client, nor whether the lose-edit quirk is intended.
- Why it matters: per-CO means a manager of Admin client A can delete clients under B; per-Admin-client is safer but changes 7.0.0 and the import (clients stay under their own Admin client, so import is unaffected either way). The quirk is surprising and would be silently "fixed" or kept by whoever writes the closure.
- Smallest decision: manager power is scoped to the Admin client whose manage group they belong to (list shows only those clients); keep the editor-exclusion rule exactly as 7.0.0 with a test. Maintainer confirms or reverts to per-CO.

### G3 [MAINT] How Registry 4's management is stopped (R37), and the rollback point of a cutover
- Steps: F4 step 1 and failure after it.
- Undefined: the "means" in R37 is unnamed; Registry 4 still holds the Admin client secrets (R4 plugin copy is not removed, deferred question) and can edit or delete clients on the shared server. No state table says what to do when Transmogrify, the import, Sync verification, or the Dynamo reprovision fails.
- Why it matters: the cutover is destructive in one direction only after R4 is retired. Between "R4 stopped" and "R5 verified" no Registry manages clients and no Registry writes the table, so DynamoDB items go stale (a member removed from an Authorized User Group in that window still logs in). After a mid-way failure the operator needs to know whether to retry, wipe R5 and resume R4, or fix forward.
- Smallest decision (maintainer picks the stop means; planner drafts the matrix): stop = deactivate the plugin in R4 and set R4's DynamoProvisioner target to Disabled (both delete nothing; confirm Disabled does not delete items, DY T4:456-474 says non-handled ops return true). Define three states and what to do in each: (1) before import commit: wipe the empty R5 database, reactivate R4 plugin and target, nothing lost; (2) import committed but Sync verification fails: R5 stays, fix client or re-run import after wiping plugin tables only; (3) after the first R5 write to a client: no automatic rollback, fix forward. State the stale-item window as expected and bound it (reprovision everyone immediately after step 4).

### G4 [MAINT] What the rehearsal runs against
- Steps: R39 "one full rehearsal on a non-production copy"; AE9, AE10, AE12.
- Undefined: a copy of a production Registry 4 database refers to production OA4MP client IDs, production Admin client secrets and real people; the workbench only has a development-tier Admin client (R7) and a development table. Sync verification (R35) of imported clients would hit production, or fail because dev OA4MP has no such clients.
- Why it matters: either the rehearsal touches production credentials and personal data on the maintainer's machine, or it cannot prove R35, R40 or AE12.
- Smallest decision: rehearsal source is a synthetic Registry 4 deployment built in the Registry 4 test container with the 7.0.0 plugin creating real clients on the development OA4MP (includes one LDAP-claim client for AE9, one Named configuration, one Editor group, a group with a colon in its name, a Dynamo-claims client, one drifted client), then Transmogrify + import into the workbench. No production dump is used. Maintainer confirms.

### G5 [PLAN] Who can create, edit, delete an Admin client through core Server pages, and half-made rows
- Steps: setup step 3; R14 allowlist.
- Undefined: Admin clients are Server entry points, so core's Servers index/add/delete (CO admin permission, RR5 finding 3, MN "Instantiation") exist beside the plugin's pages. Core creates a skeletal entry-point row with no validation or rules (MN) and redirects to the plugin edit action. A CO admin who is not on the allowlist can therefore create or delete a Server row of this type; if the plugin edit is denied, a skeletal Admin client is left behind. The type-specific "Server Plugins (PE)" manual page was not read, so the `server` type's required interface is unverified.
- Why it matters: R14 is violated through core pages, and a skeletal Admin client (empty OA4MP URL, no secret) could be picked in the OIDC add form and produce a server call to nothing.
- Decision: read the Server Plugins (PE) page and the Servers add/delete path early; make the entry-point permission closure enforce the allowlist for add-edit-delete, while `delegate` stays CO admin or platform admin as in 7.0.0 (RP:123-124); treat a row with no URL/credentials as "not configured", never offered when adding clients; refuse delete while clients exist (see G7).

### G6 [PLAN] Reaching the plugin for managers and editors, and what each role sees
- Steps: setup item 1 of the brief.
- Undefined: RR5 findings 6: the main menu renders only for administrators (`getMenuPermissions`, `menuMain.php`), and the only coMember-visible page is the CO dashboard. R22/R23 promise a link for "the same people" and say the plugin is usable by direct URL without the patch, but nothing says (a) what URL a manager or editor is given and where it lands, (b) that the patch must add a new permission key to `getMenuPermissions` computed from group membership, change `menuMain.php`, and hide the link when the plugin is inactive, (c) what an ordinary member or an inactive person sees on a plugin URL (403 page vs redirect), (d) that the manual (R33) must tell non-admins the URL because the menu will not show it on a non-CILogon image.
- Why it matters: AE3 and R26 cannot be verified for editors without a defined landing page; implementers will invent one per controller.
- Decision: single landing action `oidc_clients index` for everyone; it lists only what the role can reach (admin: all, manager: their Admin clients, editor: clients whose Editor group they belong to; empty list for others with a plain "no access" message and HTTP 403 for any record action); menu patch adds one `getMenuPermissions` key computed by the same closure used by the controllers (one function, two callers, so the link and the permission cannot differ); manual lists the URL pattern. Role closure requires an Active person and a currently valid membership (valid_from/through).

### G7 [PLAN] Deleting an Admin client, a CO, or deactivating the plugin
- Steps: item 5 of the brief.
- Undefined: core entry-point deletion cascades (AR-Plugin-10, `hasMany ... dependent`) and CO deletion would cascade to Server rows; nothing in the requirements says that plugin-side deletes must not leave live clients on OA4MP with no Registry record (a new Server-only mass). `Plugins::ruleInUse` blocks deactivation while Server rows of the type exist (RR5 s1), which is the right default, but then deactivation requires deleting every Admin client first. RR5 finding 2 also notes CosTable never binds plugin relations, so CO delete behavior depends on the Server-type chain.
- Why it matters: silent cascade orphans server clients whose logins keep working and cannot be edited or revoked; the manual and operator steps differ by choice.
- Decision: a before-delete rule on the Admin client refuses while OIDC clients exist, naming the count; deleting a client calls the server first and only then deletes the row (as R11 order); CO delete and plugin deactivation are therefore blocked until clients are deleted, and the operator doc says so; the manual gets an "Admin client with clients" paragraph. A test creates a CO with a client and asserts the refusal.

### G8 [PLAN] Deleting or changing a group used as management group, Editor group or Authorized User Group; nesting
- Steps: item 5; Claims; AE3, AE12.
- Undefined: the three uses are plain id columns. A deleted or archived group leaves (a) manage group: delegation silently ends, (b) Editor group: editors silently lose access, (c) Authorized User Group id stays in the server cfg, so the QDL gate matches nobody and everyone is locked out of the client (QDL compares `cm_group_id`, DY:25-27). Registry 5 also has nested groups (`group_members.group_nesting_id`) and `isMember` may or may not count nested members, while the gate sees only what DynamoProvisioner writes in `cm_memberships`; the three uses could disagree on nested members.
- Why it matters: a lockout or a role change with no message, and an editor role that differs from the login gate.
- Decision: declare `hasManyPlugins` for Groups with a restrict (no cascade, no null-out) rule that blocks group deletion while referenced, listing the Admin client or client; verify from `PeopleTable::marshalProvisioningData` whether nested memberships are written, and use the same membership test for the editor closure as the Dynamo gate (document nested behavior in the manual).

### G9 [PLAN] Named configuration ownership, tabs hidden under it, and its relation to client type
- Steps: item 3.
- Undefined: 7.0.0 Named configuration definitions are per CO (RP:150) but no Registry 5 plugin table may hang directly off a CO (RR5 finding 1), so they must hang off an Admin client (Server) or be re-parented; this changes who sees which names, import mapping, and whether two Admin clients in a CO share definitions. Also: whether a public client can have one (public carries no cfg, R21), and whether tab pages (Scopes, Claims, Access Tokens, Authorizations) refuse on a forged direct URL and on a forged post while a Named configuration is applied (7.0.0: claims refused, leftovers deleted on touch, RP s.77), not just hidden from the tab bar.
- Why it matters: wrong parent means wrong deletion and import behavior; a hidden-but-reachable tab violates R17 ("not enforced") and R11.
- Decision: Named configuration definitions belong to the Admin client (their names are OA4MP-server side and the Admin client is the server); not offered to public clients; every tab action checks the applied state server-side and refuses with the 7.0.0 message; deleting a definition in use is refused with the client list.

### G10 [PLAN] Validation, server write and local save in one request under Registry 5's save pipeline
- Steps: item 2 failure paths.
- Undefined: StandardController edit patches the entity and saves in a transaction with `_accessible` open (RR5 finding 4); the order trim -> validate -> build payload from validated data -> server -> local save (LR item 2) has no natural hook, and a server call inside `beforeSave` runs inside the DB transaction: a later rule failure rolls the local row back after OA4MP accepted (Server-only on create, drift on edit). For create, the secret exists only in the server reply; if local save fails the secret is lost (that is the Server-only definition). For delete, order and the case "Sync verdict is failed or out of sync" (may the user still delete?) are not stated. Per-client failure messages for claim saves after the server accepted need the repair text.
- Why it matters: this is where the hidden wrong outcomes live (permanent drift, lost secrets, a client undeletable because it is out of sync).
- Decision: implement write actions as explicit controller actions (not StandardController edit), with `_accessible` false for every FK and server-owned field, local rules run first via `validate()` before any server call, server call outside any open transaction, then one local save; on local failure after the server accepted, show the 7.0.0 repair text and log client id without secrets. Delete: server delete (expects 204) then local delete; allow delete of an out-of-sync client only if 7.0.0 allows it (check RP pre-flight guards list before coding; if 7.0.0 blocks, carry that and document it), because a client that cannot be edited or deleted is the F2 outcome the manual must name.

### G11 [PLAN] Claim sources whose availability changes after claims exist, and Types as claim values
- Steps: item 4; R19, AE4.
- Undefined: the detection of "Registry 5 can supply it" is not stated for Unix cluster accounts (cluster plugin present, DynamoProvisioner writes them: two facts on two codebases) or SSH keys (SshKeyAuthenticator active, DY M3). If the source disappears later (plugin deactivated) existing claims are still in cfg: the editor must still list, show and delete them, and the marshaller must still send them. Claim constraints and the partition key template name Types by machine value (R5 `Types.value`), while R4 stored extended type names; a deleted or renamed Type leaves a constraint that never matches (DY P-notes, "type names must survive migration"). The "effective filter" rule (empty filter suppresses the claim, CONCEPTS.md) must be reproduced from R5 Types.
- Why it matters: silent empty claims; a claim the editor cannot display.
- Decision: availability = a function of installed/active plugins only (Plugins table status + a capability constant shipped with the DynamoProvisioner `registry-5` fix), evaluated at editor render; stored claims of an unavailable source stay visible with a "source unavailable" note and remain deletable; a Type referenced by a claim blocks Type deletion through `hasManyPlugins` for Types or, if that hook is unusable, the editor flags it; import refuses a claim whose type value has no match in R5 (see G13).

### G12 [PLAN] The catch-up pass is only checkable if the record is machine-checked against `main`
- Steps: F3, R27, R28, AE7.
- Undefined: where the ported / not-applicable / pending record lives, its granularity (PR, commit, or file change; some changes land without a PR, such as QDL repo changes, `cfg_contract.json` and its `contract_version`, docs), and what enforces "release waits". The parity check's Registry 4 side must be run from `main` at the tip, not from 7.0.0, or it cannot see new Registry 4 behavior; `cfg_contract.json` exists on two branches and can drift.
- Why it matters: "judged complete from the record alone" (success criterion) is not true if the record is prose.
- Decision: a ledger file on `registry-5` (one row per merge commit on `main` since `d173290`, key = upstream PR number or commit hash, status, Registry 5 reference); a script lists `git log --merges` on `main` since the last pass and fails if any hash is missing or `pending`; the release tag step and the registry-5 PR gate both run it; the parity run uses `main` HEAD for the Registry 4 side and fails if the two `cfg_contract.json` files differ.

### G13 [PLAN] Import refusal set, ordering inside the import, and what "all-or-nothing" covers
- Steps: F4 step 3; R34-R36; deferred question on rejected groups.
- Undefined: ordering (plugin tables and Server rows must exist before plugin rows; core `servers` rows for each Admin client must be created by the import itself because Transmogrify does not know these tables, RR5 s11; Transmogrify takes one `--tables-config` file); the refusal list beyond LDAP: a client whose Authorized/Editor/manage group was rejected or renamed by Transmogrify (colon in name), a claim naming a Type absent in R5, a Named configuration, an Admin client with LDAP Default, a client that is already out of sync in Registry 4 (R35 then fails after the fact), a Dynamo config that no longer has credentials; and whether "carries nothing" is one DB transaction (raw DBAL inserts bypass entity rules, so the import must call the same validators).
- Why it matters: a partially imported deployment is the worst state (R37 stops R4 first).
- Decision: import runs a dry-run phase that evaluates every refusal rule and runs the R5 Sync verifier against every client (read-only GETs) before any write, prints all refusals at once (not first-only), then writes everything in one transaction; the cutover runbook runs the dry run before step 1 of F4 (while R4 is still running), and the precondition list in R39 adds "every client in sync in Registry 4".

### G14 [PLAN] Parity check scope: marshal output only, input translation, generated values
- Steps: F3, AE1, R24.
- Undefined: the parity compares what is sent, but the two plugins take different data shapes (R4 `current()` arrays, R5 entities), so a fixture translator exists and is itself unverified; it does not exercise the comparator, so R10 (no False drift) and the marshaller-comparator asymmetry class (LR item 1) are outside AE1; generated values (client ID, secret, timestamps, random ordering) and the `contract_version` stamp need normalization; the snapshot-vs-live Dynamo config decision (G1) changes the fixture.
- Why it matters: a green parity run could coexist with a permanent False drift.
- Decision: fixtures are neutral JSON consumed by two thin adapters; the parity check also does marshal -> unmarshal -> compare on the R5 side for every fixture and asserts "in sync"; cases include sub-from-Identifier key claim, half-populated constraint, value "0", public client, int `authorization_group_id`, Named config; normalize generated fields explicitly; run under the existing 562-test Registry 4 container with no network.

### G15 [PLAN] Workbench login switching, seeding and reset
- Steps: F1; R1-R5, R26.
- Undefined and risky points:
  - Login switch: both logins live in one app on `localhost`; browser cookies are not port-isolated, so the maintainer's CILogon session cookie (`REGISTRYPECAKEPHP`) and the agent's collide if they use different ports; basic-auth credentials are cached per browser context, so switching roles in one browser silently keeps the previous user; the CILogon OIDC redirect URI is fixed to one host.
  - Seeding: eight R3 situations need identifiers, groups, memberships and statuses created idempotently; `SetupCommand` makes one admin; the maintainer's CILogon subject must be seeded as platform admin; "person not active" and "no Registry record" behavior at login in 5.3.0 is unverified; the "not on the allowlist" case needs the env var set to someone else.
  - Reset: dropping the database leaves external state behind: clients created on the development OA4MP, items in the development DynamoDB table (R41), and the maintainer's secrets. Reset must not need the maintainer.
  - Bring-up from nothing: image build, `SetupCommand`, `plugin activate`, Admin client and Default (secrets from an untracked env file) must be one documented sequence (R1).
- Decision: two hostnames on 127.0.0.1 (for example `registry.localhost` for CILogon, `test.localhost` for the test vhost, each with its own session cookie name or domain), published only as `127.0.0.1:port`; the agent opens one fresh browser context per role; one seed script (idempotent, outside the image) creates the eight people and groups and prints their logins; a reset script drops the DB volume, deletes OA4MP clients and Dynamo items by a recorded name prefix, and re-seeds; verification of the "inactive" and "no record" situations is the first workbench task, with the observed result written into the checklist rather than assumed.

## Challenges to research conclusions
- "Admin client as a `server`-type entry point" holds for CO delete/clone (RR5 finding 2-3) but is not proven for access control: core Server pages bypass the allowlist (G5) and the Server Plugins (PE) manual page was not read (MN header). Treat as accepted but add an early spike: create, delete and CO-delete a skeletal row.
- "Computed roles in a permission closure" holds, but a closure alone does not make the plugin reachable (G6); menu patch and closure must share one function.
- "Bind-mounted Apache virtual host with basic auth" holds for REMOTE_USER (RR5 finding 7), but needs the cookie and browser-context rules in G15.
- "Parity runs the Registry 4 marshaller in the existing container": valid for send-side only (G14); the comparator is outside it.
- "Secrets stored as core stores them": acceptable, but RR5 s13 says core's `LabeledLogTrait` and query log can leak them; the plan needs one redaction point and a test (7.0.0 already stopped logging secrets, CHANGELOG rc6). Not a flow gap, so not numbered.

## Needs the maintainer (first)
G1 Default Dynamo config source and change behavior; G2 manager scope and the lose-edit rule; G3 how R4 is stopped and the cutover rollback states; G4 rehearsal source (synthetic, no production copy).
