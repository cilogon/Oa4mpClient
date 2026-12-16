---
title: Oa4mpClient Port to COmanage Registry 5 - Plan
type: feat
date: 2026-11-20
topic: registry5-port
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-brainstorm
execution: code
---

# Oa4mpClient Port to COmanage Registry 5 - Plan

> **Status: in progress (2026-12-16).** U1-U25 have merged on `registry-5`. U26's cutover runbook merged as cilogon/Oa4mpClient#102; its rehearsal has not been run.

## Goal Capsule

- **Objective:** A CILogon subscriber can manage OIDC clients from COmanage Registry 5 as they do from Registry 4 today, and a subscriber's existing clients can be moved from Registry 4 to Registry 5 by a tested procedure.
- **Means:** A Registry 5 edition of the plugin on a long-lived `registry-5` branch, built and verified in a local Registry 5 workbench (KTD1, KTD2, KTD11).
- **Product authority:** The plugin maintainer decides product behavior and scope, and owns every merge, tag, push to a canonical repository, and production action.
- **Authority inside this plan:** Requirements decide behavior and Key Technical Decisions decide mechanism. A unit overrides neither.
- **Execution profile:** Ten pull request groups across three repositories. An agent builds and verifies each group; the maintainer reviews and merges on `cilogon/Oa4mpClient`, pushes the local commits for `cilogon/registry` and `cilogon/DynamoProvisioner`, and tags releases.
- **Stop and ask the maintainer when:** the skeleton of U2 cannot activate as a Server type; evidence shows a decision marked session-settled cannot work; a change would alter behavior no requirement covers; or a step needs a credential, a tool installed on the maintainer's machine, or a push the machine account cannot make.
- **Open blockers:** None for starting. The maintainer supplies these before the units that need them: the `registry-5` branch on `cilogon/Oa4mpClient` (U1), a CILogon OIDC client for workbench login (U1), approval to install `agent-browser` (U3), an OA4MP development-tier Admin client that no other Registry uses (U12), a development DynamoDB table that no other Registry writes, with credentials (U19), and a second development Admin client and table for the rehearsal deployment (U26).

---

## Product Contract

### Summary

Build a Registry 5 edition of the Oa4mpClient plugin that behaves toward OA4MP exactly as release 7.0.0 does and is rebuilt on the Registry side with Registry 5 pages, permissions and data layout, sourcing claims from DynamoDB only.
The work starts with a local Registry 5 workbench that an agent can drive through a browser, includes a menu patch on CILogon's Registry branch and a gap assessment of DynamoProvisioner on Registry 5, and ends with an import and cutover procedure proven on a made-up Registry 4 deployment.
The subscriber sees the plugin once every in-scope feature is ported.

### Problem Frame

CILogon subscribers are starting to explore Registry 5 on a development service the CILogon team runs.
One subscriber has asked for OIDC client management there now.

The plugin runs only on Registry 4.
Registry 5 is a rewrite on a different framework, so almost no plugin file carries over unchanged.
An earlier port attempt from mid 2026 was a scaffold that was never loaded in a real Registry 5; its branches were deleted on 2026-11-20 and only its plan survives as an input.

Nothing on the maintainer's machine can run Registry 5 yet.
The only Registry image present is Registry 4.6.2, and the Registry 5 checkout has build files but no way to start a full local service.
The repository's own guidance says client behavior cannot be verified from the repository alone, so a port built without a running Registry 5 repeats the earlier failure.

The Registry 4 plugin stays in production for every current subscriber and keeps changing: 70 pull requests merged between 2026-05-19 and 2026-11-16.
A port therefore chases a moving target, and both plugins send client configurations to the same OA4MP servers, where one QDL script per tier serves every subscriber.

```mermaid
flowchart TB
  R4[Registry 4 with Oa4mpClient 7.x] -->|client and cfg| OA[OA4MP server, one QDL per tier]
  R5[Registry 5 with Oa4mpClient registry-5] -->|same client and cfg| OA
  R4 -->|DynamoProvisioner main| DDB[(DynamoDB)]
  R5 -->|DynamoProvisioner registry-5| DDB
  OA -->|QDL reads claim records| DDB
  R4 -.->|import, one Registry 4 deployment at a time| R5
```

### Key Decisions

- **One plan covers the workbench, the port, and the production move through cutover.** (session-settled: user-directed -- chosen over a plan for the port and workbench only: the maintainer wants the whole path in one plan.) Governs R1-R42.
- **The first subscriber starts fresh on Registry 5; import is built later, before any production move.** (session-settled: user-approved -- chosen over importing before first use: the subscriber is on a development service and nothing forces their existing clients to move yet.) Governs R34-R41.
- **Claims are sourced from DynamoDB only.** (session-settled: user-directed -- chosen over porting LDAP later or from the start: LDAP claim sourcing is not wanted on Registry 5.) Governs R19, R20, R36.
- **Registry 4 keeps evolving and the port catches up in batches.** (session-settled: user-directed -- chosen over freezing Registry 4 features: production subscribers still need features there.) Governs R27, R28.
- **The workbench has two logins: CILogon for the maintainer and a local test login for agents.** (session-settled: user-approved -- chosen over the agent taking over the maintainer's session: role checks need several identities and unattended runs.) Governs R2-R4.
- **Menu links come from a patch on CILogon's Registry branch.** (session-settled: user-directed -- chosen over proposing an upstream hook and using a direct URL meanwhile: links appear at once in CILogon-built images.) Governs R22, R23.
- **The port lives on a long-lived `registry-5` branch of `cilogon/Oa4mpClient`; `main` stays the Registry 4 plugin.** (session-settled: user-approved -- chosen over moving Registry 4 to a maintenance branch or a separate repository: it matches DynamoProvisioner and keeps one issue tracker.)
- **The subscriber sees the plugin only when every in-scope feature is ported.** (session-settled: user-directed -- chosen over an early slice of Admin client plus basic confidential clients: that slice would be usable, but no schedule pressure calls for it.) Governs R28, R33.
- **A blocking DynamoProvisioner gap is fixed inside this work.** (session-settled: user-directed -- chosen over calling the port done with the end-to-end proof waiting on a separate fix: the subscriber cannot use the result otherwise.) Governs R29-R31.
- **Parity is defined toward OA4MP, not on screen.** (session-settled: user-approved -- chosen over a screen-for-screen port and over extracting a shared engine first: wire behavior is what must not drift, and a shared engine would restructure the production plugin before the port delivers anything.) Governs R8-R12, R18, R24.
- **Unix cluster account claims are offered when Registry 5 can supply them.** (session-settled: user-directed -- chosen over leaving the claim source out for the whole effort: the Registry 5 Unix cluster work is underway and may arrive during this effort.) Governs R19.
- **The port starts fresh from release 7.0.0.** The archived mid-2026 plan is an input document, not a base; one of its recorded answers is wrong for Registry 5.3.0 (see Dependencies / Assumptions).
- **"Through cutover" ends at a proven procedure.** Real production cutovers happen on CILogon's schedule. Governs R39.
- **The cutover unit is one Registry 4 deployment.** (session-settled: user-approved -- chosen over one CO at a time: Transmogrify moves a whole Registry into an empty Registry 5 and has no CO selector.) Governs R34, R37, R38.
- **An import refusal blocks the whole cutover.** (session-settled: user-approved -- chosen over leaving refused clients under Registry 4: no Registry could edit them once Registry 4 is retired.) Governs R36, R39.
- **Two deletions are refused in Registry 5.** (session-settled: user-approved -- chosen over letting the deletion go through: it would leave live clients on OA4MP that no Registry manages, or a login gate that matches nobody.) Governs R42.

### Actors

- A1. Platform administrator: sets up Admin clients and delegation in Registry.
- A2. CO administrator: creates and manages OIDC clients in a CO.
- A3. Manager: a member of an Admin client's delegated management group, who may create and manage OIDC clients.
- A4. Editor: a member of one OIDC client's Editor group, who may edit that client and cannot create clients.
- A5. Operator: a CILogon team member who deploys the plugin, runs the import, and carries out a cutover.
- A6. Maintainer: develops the plugin, logs into the workbench through CILogon, and pushes and merges all work.
- A7. Agent: a coding agent that builds the port and drives a browser against the workbench through the local test login.
- A8. OA4MP server: stores each client and runs the tier's QDL at login.
- A9. DynamoProvisioner: the Registry plugin that writes person and group records to DynamoDB for the QDL to read.

### Requirements

**Local workbench**

- R1. A Registry 5 service runs locally from an image built from CILogon's Registry branch, with its own database, and one documented command starts or rebuilds it.
- R2. The maintainer logs into the workbench through CILogon OIDC with their federated identities.
- R3. A local test login lets an agent sign in unattended as a test person in each situation the plugin distinguishes: platform administrator, CO administrator, manager, editor, ordinary CO member, a person who is not active, a login with no Registry record, and a platform administrator who is not on the Admin client allowlist of R14.
- R4. The local test login exists only in the workbench's local configuration and is absent from every image and every branch that gets deployed. The workbench accepts connections only from the maintainer's own machine.
- R5. An agent can drive a browser against the workbench: open pages, fill and submit forms, read results, and capture screenshots. Screenshots are kept outside the repository, and one that shows an Admin client or DynamoDB configuration page is never committed or attached to a pull request or issue.
- R6. The plugin under development loads into the workbench from the working copy, so a code change shows without rebuilding the image.
- R7. The workbench's plugin talks to a real OA4MP development-tier server through an Admin client that no other Registry uses.

**Behavior toward OA4MP**

- R8. For the same client settings, the Registry 5 plugin sends OA4MP the same client representation, including the same `cfg`, as the Registry 4 plugin at 7.0.0.
- R9. The Registry 5 plugin emits nothing that `cfg_contract.json` does not declare and stamps each `cfg` with the `contract_version` it was built against.
- R10. Sync verification blocks an edit to a client that has drifted from the server and reports no False drift for a client the plugin itself wrote.
- R11. Every rule 7.0.0 applies around a server write carries over, and so does every 7.0.0 rule that binds a save to the record and the choices the page authorized, whether or not the save reaches OA4MP. The 7.0.0 Hermetic tier tests and `CHANGELOG.md` are the inventory of those rules.
- R12. The QDL deployed on each tier serves clients created by the Registry 5 plugin without a change made for this port, unless R31 applies.

**Registry 5 surface**

- R13. A platform administrator installs the plugin as a local plugin and activates it, and activation creates the plugin's tables.
- R14. A platform administrator can create, view, edit and delete Admin clients, including the DynamoDB Default configuration, a contact email address, and delegation to a management group. When the `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` allowlist is set, only the platform administrators it names can do so, as in 7.0.0.
- R15. Every OIDC client setting 7.0.0 offers, except the LDAP ones, can be created, viewed, edited and deleted: Callbacks, scopes, access and refresh token settings, Require Active Status, Authorized User Group, Claims with Claim constraints, a per-client DynamoDB configuration, contact email addresses, the Editor group, and a Named configuration.
- R16. The three effective roles keep their 7.0.0 meaning: administrators manage everything in their CO, managers create and manage OIDC clients, and editors edit only the clients whose Editor group they belong to.
- R17. A Named configuration behaves as in 7.0.0: applying or removing one asks for confirmation, and while one is applied the client's own scopes, Claims, token and authorization settings are hidden and not enforced.
- R18. Pages follow Registry 5's standard page patterns wherever those can express the page, and use custom pages only where they cannot.
- R19. The Claims editor offers each claim source in `cfg_contract.json` that the running Registry 5 can supply, which includes Unix cluster accounts only when the Registry 5 Unix cluster work is present and DynamoProvisioner on Registry 5 writes Unix cluster account records.
- R20. The Registry 5 plugin has no LDAP configuration, no Search attributes, and no Claim migration.
- R21. A public client carries no `cfg`, no Claims and no claim-source configuration, as in 7.0.0.
- R42. Deleting an Admin client that still has OIDC clients is refused, and so is deleting a group that an Admin client or OIDC client uses as its management group, Editor group or Authorized User Group.

**Navigation**

- R22. In CILogon-built Registry 5 images, a link to the plugin appears in the same three places and for the same people as in 7.0.0: the platform menu for platform administrators, the CO configuration page, and the CO main menu.
- R23. Without the menu patch the plugin stays fully usable through its direct URL.

**Tests and parity**

- R24. A repeatable parity check compares, for a shared set of client settings, what each plugin would send to OA4MP, and it runs without network access.
- R25. The Registry 5 plugin has its own Hermetic tier suite, which includes forged-post cases for R11, and that suite and the secret scan gate every pull request to `registry-5`.
- R26. Browser-driven checks in the workbench cover every behavior that depends on who is logged in.

**Keeping up with Registry 4**

- R27. The port's baseline is release 7.0.0, and every change merged to `main` after it is recorded as ported, not applicable to Registry 5, or pending.
- R28. No change is pending when the subscriber first sees the plugin or when a Registry 5 release is tagged.

**DynamoProvisioner**

- R29. A written gap assessment of DynamoProvisioner's `registry-5` branch covers whether it loads and provisions on Registry 5.3.0, whether its records match what the QDL reads, which behavior of its `main` the branch lacks, and its test coverage.
- R30. A gap that stops claims from working end to end for a client created by the Registry 5 plugin is fixed as part of this work; every other gap is reported and left.
- R31. When a Registry 5 record shape forces a QDL change, the change is additive and deploys to a tier before any plugin that depends on it, per the deployment ordering rule in `AGENTS.md`.
- R32. A login through an OIDC client created by the Registry 5 plugin returns the configured claims, sourced from records DynamoProvisioner wrote from Registry 5.

**Documentation and deployment**

- R33. A Registry 5 edition of the user manual and operator instructions for installing, activating and configuring the plugin exist before the plugin is deployed to CILogon's development Registry 5 service.

**Import and cutover**

- R34. An operator-run import carries the plugin records of every CO in one Registry 4 deployment into the Registry 5 plugin without creating clients on the OA4MP server and without changing any client ID or secret.
- R35. Every imported client passes Sync verification in Registry 5 once the import finishes.
- R36. The import refuses a client that uses something the Registry 5 plugin does not offer, such as LDAP claim sourcing, names the client and the reason, and carries nothing while any client would be refused.
- R37. Registry 4's management of the deployment's clients is stopped before the import runs, by a means that deletes nothing on the OA4MP server, so no OIDC client is ever managed by both Registries.
- R38. Before a Registry 4 deployment is imported, the Registry 5 plugin uses only Admin clients that Registry 4 does not use.
- R39. A cutover runbook lists every operator step in order, starting from the precondition that the Registry 4 plugin is at 7.0.0 or later with every LDAP-sourced client converted, and one full rehearsal on a made-up Registry 4 deployment, with no production data, proves it.
- R40. After cutover, a login through an imported client returns its configured claims and applies its Require Active Status and Authorized User Group checks from records DynamoProvisioner wrote from Registry 5.
- R41. A DynamoDB table has one writing Registry at a time: the workbench and any Registry 5 not yet cut over provision only to tables no other Registry writes, and a cutover stops Registry 4's provisioning to a table before Registry 5 writes it.

### Key Flows

- F1. Agent checks a role-dependent behavior
  - **Trigger:** A change touches something that depends on who is logged in.
  - **Actors:** A7, A6
  - **Steps:** The agent starts the workbench; signs in through the local test login as the needed test person; drives the page in a browser; records what it saw with screenshots; repeats for each role the behavior distinguishes.
  - **Outcome:** The maintainer reads a per-role result without logging in.
  - **Covered by:** R1, R3, R5, R6, R26
- F2. CO administrator creates a client with DynamoDB claims
  - **Trigger:** A subscriber needs a new confidential OIDC client on Registry 5.
  - **Actors:** A1, A2, A8, A9
  - **Steps:** A platform administrator has set up an Admin client with a DynamoDB Default configuration; the CO administrator adds a client with Callbacks, scopes and Claims; the plugin validates, writes to OA4MP, then stores its own copy; a user logs in through the client; the QDL reads the records DynamoProvisioner wrote and releases the claims.
  - **Outcome:** The token carries the configured claims.
  - **Covered by:** R8, R9, R14, R15, R19, R32
- F3. Catch-up pass
  - **Trigger:** Changes have merged to `main` since the last pass, and a showing or a release is planned.
  - **Actors:** A6, A7
  - **Steps:** List the changes merged since the last pass; mark each as ported, not applicable, or pending; port the pending ones; run the parity check and the Hermetic tier.
  - **Outcome:** Nothing is pending.
  - **Covered by:** R24, R25, R27, R28
- F4. Import and cutover of one Registry 4 deployment
  - **Trigger:** A subscriber moves from Registry 4 to Registry 5 in production.
  - **Actors:** A5, A8
  - **Steps:** Registry 4's management of the deployment's clients and its DynamoDB provisioning are stopped; Transmogrify moves the deployment's core Registry data into an empty Registry 5 database; the operator runs the import, which names each client it must refuse and carries nothing if there is one; Sync verification passes for every imported client; DynamoProvisioner on Registry 5 is configured for the same table and reprovisions the people; a login through an imported client is checked.
  - **Outcome:** The deployment's clients are managed from Registry 5 only, with unchanged client IDs and secrets, and logins read records written from Registry 5.
  - **Covered by:** R34-R41

### Acceptance Examples

- AE1. **Covers R8, R24.** Given the same confidential client settings entered in both plugins, when each builds what it would send to OA4MP, then the two representations are identical.
- AE2. **Covers R10.** Given a client whose Callback was changed on the OA4MP server outside the Registry, when a CO administrator opens it for editing in Registry 5, then the edit is blocked as out of sync.
- AE3. **Covers R16.** Given a person who belongs only to one client's Editor group, when they sign in, then they can edit that client and cannot add a client or open another one.
- AE4. **Covers R19.** Given a Registry 5 without the Unix cluster work, when a CO administrator opens the Claims editor, then Unix cluster accounts are not offered; given a Registry 5 with it and a DynamoProvisioner that writes Unix cluster account records, then they are.
- AE5. **Covers R4.** Given an image built from the deployed branch, when it starts, then no local test login is reachable; given the running workbench, when another host on the network connects to it, then the connection is refused.
- AE6. **Covers R23.** Given a Registry 5 without the menu patch, when a CO administrator opens the plugin's URL, then every plugin page works.
- AE7. **Covers R28.** Given a fix merged to `main` after the last catch-up pass, when a Registry 5 release is about to be tagged, then the fix shows as pending and the release waits.
- AE8. **Covers R30.** Given the assessment finds that DynamoProvisioner on Registry 5 omits a record the QDL needs, then that gap is fixed here; given it finds only that the branch lacks tests, then that is reported and left.
- AE9. **Covers R36.** Given a Registry 4 deployment in which one client sources claims from LDAP, when the operator runs the import, then that client is named as refused and no client is imported.
- AE10. **Covers R34, R35.** Given an imported client, when a CO administrator opens it in Registry 5, then its client ID is the one it had in Registry 4 and it is reported in sync.
- AE11. **Covers R11, R16.** Given a person who belongs only to client A's Editor group, when they submit a hand-built post that names client B or a group the page did not offer, then the save is refused and client B is unchanged.
- AE12. **Covers R40.** Given a person removed from an imported client's Authorized User Group in Registry 5 after cutover, when they next log in through that client, then they are refused.

### Success Criteria

- A CO administrator of the requesting subscriber, on CILogon's development Registry 5 service, creates a confidential client and gets the expected claims at login using only the Registry 5 manual.
- The maintainer can ask an agent to check a behavior in the workbench and get a per-role answer with screenshots, without being present.
- A catch-up pass can be judged complete from the record of Registry 4 changes alone.

### Scope Boundaries

- LDAP claim sourcing, Search attributes and Claim migration are not ported.
- Proposing a plugin menu hook to the COmanage Registry project is not part of this work.
- Extracting a shared engine for both plugins is not part of this work.
- Fixes for DynamoProvisioner gaps that do not block claims end to end are not part of this work.
- Real production cutovers are carried out on CILogon's schedule, outside this plan.
- The Registry 4 plugin is not frozen and its behavior is not changed by this work.
- Screen-for-screen sameness with Registry 4 is not a goal.
- The 562 Registry 4 test methods are not ported one for one.
- No partial version is shown to the subscriber early.

#### Deferred to Follow-Up Work

- Unix cluster account claims wait for Unix cluster support in Registry 5, and then need a DynamoProvisioner record and a claim source (R19).
- A Live-server tier for the Registry 5 plugin.
- Offering the core menu hook of KTD10 to the COmanage Registry project.

#### Considered and not built

- Encrypting secrets at rest. The plugin follows Registry 5 core; a CILogon policy or a change in core would reopen this.
- An action that pushes a changed Default configuration to every client. 7.0.0 has none; painful credential rotations would reopen this.
- A connectivity test on the Admin client's Server page. 7.0.0 has none.
- Refusing deletion of a type that a Claim constraint names. The editor still shows the claim; constraints breaking in practice would reopen this.
- Automatic rollback of a cutover. The runbook's failure states cover it; a failed rehearsal would reopen this.
- Reading `cfg` formats older than the current one (KTD4).

### Dependencies / Assumptions

- The target is Registry 5.3.0 as found on CILogon's `cilogon-develop` branch. That CILogon's development Registry 5 service runs an image from that branch is assumed, not verified.
- Registry 5.3.0 core gives a plugin no way to add menu or dashboard links. The menu templates, the dashboard controller and the technical manual all agree on this.
- Registry 5.3.0 has counterparts for seven of the eight claim sources in `cfg_contract.json`. SSH keys come from the SshKeyAuthenticator plugin shipped with Registry 5, so that source depends on the plugin being active. Unix cluster accounts have no counterpart yet; the maintainer reports that work is underway upstream and will pull it into the local Registry checkout if it arrives.
- No group-membership role was found in Registry 5.3.0, so the manager and editor roles need custom permission logic, which Registry 5 permits.
- The archived mid-2026 plan states that Registry 5 tables do not declare permissions. Registry 5.3.0 tables do.
- DynamoProvisioner's `registry-5` branch has four commits, last dated 2026-08-06 and aimed at Registry PE 5.2. It shares no commit history with `main`, whose 14 commits all predate it, so what the branch lacks is judged by behavior, not by commits. Its record builder has SSH key, Terms and Conditions agreement, and Unix cluster account records commented out, so those claim sources produce no DynamoDB record today, and R30 already applies to the first two. The branch has no test cases.
- Transmogrify in Registry 5.3.0 moves a whole Registry 4 database at once: it has no CO selector, writes only into empty target tables, and keeps primary keys, so CO and group identifiers keep their Registry 4 values. It carries no DynamoProvisioner configuration, so that provisioning target is rebuilt in Registry 5 during a cutover.
- The Registry 5 technical manual rejects ordinary fetch tools and was read through headless Chromium. It documents no menu hook for plugins and no login without an external identity provider, and it requires Transmogrify's target database to start empty.
- The Registry checkout and the DynamoProvisioner repository are not set up for the machine account. Work there is committed locally and pushed by the maintainer.
- The only Registry image on the maintainer's machine is Registry 4.6.2, which the parity check can use for the Registry 4 side.

### Outstanding Questions

**Needs the maintainer, before the named unit**

- [U1] Does CILogon's development Registry 5 service run 5.3.0? The workbench image and the CI pin are chosen to match it.
- [U1] Should the `registry-5` line get its own working directory, so `main` stays checked out for Registry 4 work and the exporter of U6? Recommended: yes.
- [U4] Which PHP style guide and formatter apply on `registry-5`? Until this is answered, style is checked against Registry's own rules and nothing is fixed automatically.
- [U23] Will the image of CILogon's development Registry 5 service carry the menu hook of U5?
- [U23] Clients the first subscriber creates on the development Registry 5 have no described path into a production Registry 5. Is that acceptable?
- [U26] Resolved 2026-12-15 (maintainer): Registry 4's plugin has no simple way to be deactivated. Instead, the DynamoProvisioner target is disabled and then the Registry 4 deployment is shut down before Transmogrify runs. Shutdown deletes nothing on OA4MP and freezes people and groups, which also answers the stale-copy review item.
- [U26] Resolved 2026-12-15 (maintainer): removing Registry 4's copies of the Admin client secrets is a step of the runbook, after the cutover is verified.
- [U26] Resolved 2026-12-15 (maintainer): assume groups with colons exist. Transmogrify runs with `--groups-colon-replacement-dash` (maintainer chose the dash, 2026-12-15); without it Transmogrify refuses every Standard group with a colon. Group names released in claims change at cutover, and the runbook says so. The preflight runs `--groups-health` to list them.

**Deferred to Implementation**

- [U1] Whether the seed step creates people through Registry's REST API or its setup commands.
- [U11] Whether Registry 5's membership helper counts nested group members the way DynamoProvisioner writes them.
- [U14] Whether 7.0.0 lets a user delete a client that is out of sync. The port carries whatever `main` does.
- [U17] How the plugin learns that DynamoProvisioner writes Unix cluster records.
- [U25] How the import reads the Registry 4 database connection that Transmogrify is given.

### Sources / Research

- `docs/grounding/registry5-port-plugin-surface.md`: quote sheet of the 7.0.0 plugin's tables, controllers, core dependencies, views, tests and install statements.
- `docs/grounding/registry5-port-registry5-platform.md`: quote sheet of the Registry 5.3.0 plugin model, permissions, navigation, core counterparts, testing and container build.
- `AGENTS.md`: the cfg capability contract, the QDL coupling, and the deployment ordering rule that R31 cites.
- `CONCEPTS.md`: the vocabulary used here (Admin client, Named configuration, Sync verification, False drift, Hermetic tier).
- `cfg_contract.json`: the declared claim sources and `contract_version`.
- `docs/oidc-client-plugin-manual.md`: the Registry 4 user manual that the Registry 5 edition follows.
- Registry 5 technical manual: https://spaces.at.internet2.edu/spaces/COmanage/pages/190360385/COmanage+Registry+PE+Technical+Manual. Its points that bear on this plan are quoted in `docs/grounding/registry5-port-research-manual.md`.
- `docs/grounding/registry5-port-research-repo-research-registry5.md`: how Registry 5.3.0 plugins are built, with the ten findings that shaped KTD1, KTD7, KTD10, KTD11 and KTD13.
- `docs/grounding/registry5-port-research-repo-research-plugin.md`: a line-range map of `Model/Oa4mpClientOa4mpServer.php` on `main`, the write-path rules, the permission sources and the test suite, used by U7-U17.
- `docs/grounding/registry5-port-research-dynamo.md`: what DynamoProvisioner writes on each branch against what the QDL reads, used by U18 and U19.
- `docs/grounding/registry5-port-research-learnings.md`: each `docs/solutions/` learning classified as a rule to carry, a test rule, or LDAP-only.
- `docs/grounding/registry5-port-research-spec-flow.md`: fifteen flow gaps and the decision taken on each.
- Machine-local, best effort: local checkouts of Registry 5 (branch `cilogon-develop`), Registry 4 (branch `cilogon`) and DynamoProvisioner (remote branch `origin/registry-5`).
- Machine-local, best effort: the archived mid-2026 plan at `~/claude-artifacts/cakephp5-migration-2026-02/2026-02-04-feat-cakephp5-migration-plan.md`, and the browser checklist at `~/claude-artifacts/oa4mp-browser-tests/checklist-2026-11-16.md` whose account list R3 follows.
---

## Planning Contract

Product Contract preservation: changed: added R42 (deletion refusals), confirmed with the maintainer before this planning was written; R39 and the Summary now name the made-up rehearsal deployment the maintainer approved in place of "non-production copy". The other requirements are unchanged.

### Key Technical Decisions

- KTD1. **An Admin client is a Registry 5 `server`-type entry point, and every other plugin table chains under it.** (session-settled: user-approved -- chosen over plugin tables attached straight to a CO: Registry 5.3.0 neither cascades deletes nor clones plugin data that hangs off a CO.) Registry 5 then derives the CO and the delete cascade from the core Server row. Plugin tables are kept out of CO cloning, because a cloned CO would hold rows for the same OA4MP clients. The plugin does not read the Server row's own status field. Governs R13, R14.
- KTD2. **The code that builds, reads and compares what goes to OA4MP is framework-free and keeps Registry 4's array shapes as its input and output.** A thin adapter turns Registry 5 entities into those arrays. This keeps the code comparable with `Model/Oa4mpClientOa4mpServer.php` on `main` line by line during a Catch-up pass, and lets R8 be tested with no database. Implements the "parity toward OA4MP" Key Decision; governs R8-R11.
- KTD3. **The Parity check compares recorded Registry 4 output with live Registry 5 output for shared fixture settings.** A console shell on `main` runs the 7.x marshaller over fixture files inside the existing Registry 4 test container and writes the request body and `cfg` for each. Those expected files are copied to `registry-5` with the `main` commit they came from. The check covers what is sent; comparator behavior is covered by scenario tests carried from `main`. Two values cannot match between the Registries and are passed in as inputs: the client index address written into the comment, and the Named configuration address written into the `cfg` metadata. The exporter records what Registry 4 produced for them, the Parity check feeds those recorded values to the Registry 5 code, and the running plugin supplies its own addresses. Governs R24.
- KTD4. **Registry 5 reads only the current `cfg` format and a Named configuration.** The three older formats are not ported. R36 already makes the import refuse a client it cannot carry, and a client whose `cfg` on the server is in an older format is such a client.
- KTD5. **The DynamoDB Default configuration is stored on the Admin client and entered by a platform administrator, with a per-client override and the 7.0.0 refresh rule.** (session-settled: user-approved -- chosen over looking the settings up from the CO's DynamoProvisioner target: the `cfg` carries its own credentials for reading the table, and a live lookup would put every client out of sync when the provisioner changes.) The plugin carries its own AWS region list, so it does not depend on DynamoProvisioner's code. Governs R14, R15.
- KTD6. **One role resolver answers every permission question.** It ports `permissionSet()` from `Controller/Component/Oa4mpClientAuthzComponent.php` on `main`, the two separate checks in the Admin client and Named configuration controllers, and the allowlist. Every table's permission closure and the menu items of KTD10 call it, so a link and the page behind it cannot disagree. It keeps the 7.0.0 rules that a manager of any Admin client in a CO is a manager for that CO, and that a manager loses edit rights on a client that has an Editor group. Governs R16.
- KTD7. **Saves never trust posted identifiers.** Entities close `_accessible` for ids, parent keys and server-owned fields, and every write is an explicit controller action that takes row ids and parent keys from the stored record. Registry 5's standard edit accepts every posted column and its core rule blocks only moves between COs, so the standard edit action is not used for plugin records. Governs R11, R16.
- KTD8. **A write runs in this order: trim, validate locally, call OA4MP, save locally.** The server call happens outside any database transaction. When the local save fails after the server accepted, the page shows the 7.0.0 repair text and the log records the client ID without secrets. Governs R10, R11.
- KTD9. **Secrets are stored as Registry 5 core stores its own, in plain columns.** (session-settled: user-approved -- chosen over encrypting them at rest: it follows core practice and can be added later by migrating a few rows.) The Admin client secret and the AWS secret key are write-only on pages, hidden from entity JSON, and removed from logs by the redaction code ported under KTD2. The plugin declares no REST API permissions, and the Admin client entity closes every field to mass assignment, so nested data posted to core's Servers API cannot configure one.
- KTD10. **Menu links come through a general hook patched into Registry core, not through lines specific to this plugin.** (session-settled: user-approved -- chosen over hardcoding this plugin's links in core templates: the hook keeps plugin logic out of core and can be offered upstream later.) Core asks each active plugin for menu items, and the plugin answers through KTD6. Every role lands on one OIDC clients index that lists only what that role can reach. Governs R22, R23.
- KTD11. **The workbench is one container with two loopback listeners.** (session-settled: user-approved -- chosen over two separate containers or a tracked test-login file: one container avoids two setups racing on one database, and generated files keep the test login off every branch.) The image is the `mod_auth_openidc` image built from the Registry checkout. A bind-mounted virtual host file gives one listener CILogon login and the other basic authentication that sets the same login variable. The virtual host file, its password file and the environment file are generated on the maintainer's machine into a git-ignored directory. Governs R1-R4, R6.
- KTD12. **Agents drive the browser with `agent-browser`, the driver the Compound Engineering browser-test skill uses.** It is installed only with the maintainer's approval. Screenshots go to a directory outside every repository. Governs R5.
- KTD13. **Tests come in two suites.** A fast suite runs the framework-free code of KTD2, including the Parity check, with no database. An integration suite runs tables, controllers and permissions inside a Registry 5 container against a test database. The pull request gate builds the Registry 5 image from the public `cilogon/registry` repository at a pinned commit, since no public Registry 5 image exists. The gate keeps the safeguards `main` learned: a floor under the test count, a schema test, the secret scan with its defaults extended, and digest-pinned images. Governs R25.
- KTD14. **`registry-5` starts from the `7.0.0` tag and pull requests target it.** The two lines then share history, `git log 7.0.0..main` lists exactly what a Catch-up pass must consider, and `docs/solutions/` and `CONCEPTS.md` carry over. Version numbers on this line start at 8.0.0. The maintainer creates the branch on `cilogon/Oa4mpClient`.
- KTD15. **The import is a plugin console command with a dry run, run after Transmogrify.** (session-settled: user-approved -- chosen over rehearsing on a copy of production data: a made-up Registry 4 deployment on the development OA4MP proves the same steps without production credentials or personal data.) Transmogrify copies rows with raw inserts and cannot refuse, translate or verify, so plugin tables are not added to its table map. The command reads the Registry 4 database through Transmogrify's source connection, writes all plugin rows in one transaction or none, and never writes to OA4MP. Governs R34-R36, R39.
- KTD16. **Five DynamoProvisioner gaps are blocking under R30 and are fixed.** Its configuration page fails on 5.3.0 because its permissions lack the `ui` level. Its record builder reads `o` and `ou` where Registry 5 has `organization` and `department`, always writes the group owner flag as false, and has SSH key and Terms and Conditions records commented out. Unix cluster records wait for Registry 5. The provisioner's attribute maps are not migrated; the operator re-enters them with Registry 5 names when the target is rebuilt at cutover (U26). None of the fixes needs a QDL change, so R31 is not triggered.
- KTD17. **Deletion refusals are delete rules the plugin adds to core's Servers and Groups tables.** The plugin class registers a listener for the rule-building event, the way core's own `RuleBuilderEventListener` does. Registry 5.3.0 deletes an entry point only through its Server row, and its soft delete ignores a refusal raised further down the cascade, so a rule on the plugin's own tables would be discarded. The Servers rule refuses while the Admin client has OIDC clients. It also refuses any delete of a Server of this type that did not come from the plugin's own delete action, which the role resolver guards, so the allowlist of R14 holds on core's Servers page and API as well. The Groups rule refuses while a group is in use. Deleting an OIDC client deletes it on OA4MP first. Governs R14, R42.
- KTD18. **The Catch-up record is a file that a script checks against `main`.** The script lists what merged to `main` after `7.0.0` and fails when a change has no entry or is still pending. It runs at release time and reports, without gating, on every pull request. Governs R27, R28.

### High-Level Technical Design

Ownership chain. Registry 5 resolves the CO of any plugin row by walking up these links.

```mermaid
flowchart TB
  CO[CO] --> SRV[core Server row]
  SRV --> AC[Admin client: URL, identifier, secret, management group]
  AC --> DDC[DynamoDB Default configuration]
  AC --> NC[Named configuration definitions]
  AC --> OC[OIDC client]
  OC --> CB[Callbacks]
  OC --> SC[Scopes]
  OC --> EM[Contact email addresses]
  OC --> TK[Access and refresh token settings]
  OC --> AZ[Authorization settings]
  OC --> ED[Editor group]
  OC --> PDC[Per-client DynamoDB configuration]
  OC --> CL[Claims] --> CC[Claim constraints]
```

Layers inside the plugin. Arrows show who calls whom; only the two lower boxes know about OA4MP.

```mermaid
flowchart TB
  P[Pages and controller actions] --> RR[Role resolver]
  P --> AD[Adapter: entities to Registry 4 array shape]
  AD --> EN[Framework-free engine: contract, Marshalling, Unmarshalling, comparison, redaction]
  P --> HC[OA4MP client with a replaceable transport]
  HC --> EN
  P --> T[Tables and entities]
  M[Core menu hook] --> RR
```

Write path for an edit to an OIDC client.

```mermaid
sequenceDiagram
  participant U as User
  participant C as Controller action
  participant E as Engine
  participant S as OA4MP server
  participant D as Database
  U->>C: submit form
  C->>C: authorize through the role resolver, take ids from the stored record
  C->>C: trim and validate locally
  C->>S: read current client
  C->>E: compare stored copy with server copy
  alt check failed or out of sync
    C-->>U: refuse with the matching message
  else in sync
    C->>E: build request body and cfg
    C->>S: update client
    C->>D: save locally in one transaction
    C-->>U: saved, or repair text if the local save failed
  end
```

Parity check data flow.

```mermaid
flowchart TB
  F[Fixture settings files on main] --> X[Exporter shell in the Registry 4 test container]
  X --> G[Expected request body and cfg per fixture]
  F --> Y[Copy to registry-5 with the main commit recorded]
  G --> Y
  Y --> T[Registry 5 fast suite: build from the same fixtures and compare]
```

Workbench topology.

```mermaid
flowchart TB
  B1[Maintainer's browser] -->|loopback listener A, CILogon login| R[Registry 5 container]
  B2[Agent's browser] -->|loopback listener B, test login| R
  R --> DB[(Workbench database)]
  R -->|plugin mounted from the working copy| W[local/plugins]
  R -->|Admin client used by no other Registry| OA[OA4MP development tier]
  R -->|DynamoProvisioner| DT[(Development DynamoDB table)]
```

### Output Structure

Expected layout of the `registry-5` branch. Per-unit file lists are authoritative.

```text
config/plugin.json
src/Oa4mpClientPlugin.php
src/Controller/
src/Model/Table/
src/Model/Entity/
src/Lib/Oa4mp/        framework-free engine and OA4MP client
src/Lib/Authz/        role resolver
src/Lib/Enum/
src/Command/          import command
templates/
resources/locales/en_US/oa4mp_client.po
webroot/
tests/Unit/           fast suite, includes the Parity check
tests/Parity/         fixtures and expected output copied from main
tests/TestCase/       integration suite
tests/run.sh
workbench/            scripts and templates; workbench/local/ is git-ignored
bin/catch-up-check.php
bin/qdl-conformance.php   carried from main unchanged
docs/
cfg_contract.json
```

### Assumptions

- A plugin placed in `local/plugins` loads and activates on 5.3.0 with a `server`-type entry point. U1 proves this in the workbench before anything is built on it.
- A delete rule added to a core table through the rule-building event is checked before core's soft delete runs, for deletes from pages and from the REST API alike. U12 and U15 test this through core's own delete actions.
- The role resolver can test group membership with the same notion of membership that DynamoProvisioner writes to DynamoDB, including nested groups. U11 verifies this against Registry 5's membership helpers.
- The development-tier QDL is the same script as the test tier's and reads the records the fixed DynamoProvisioner writes. The production tier still runs an older script, which is the known promotion gap and outside this plan.

### Risks and Dependencies

| Risk | What it would cost | Response |
|---|---|---|
| The Server-type entry point of KTD1 does not fit, for example core's Servers pages let a CO administrator create or delete rows the allowlist should protect | Every table and page hangs off the wrong parent | U2 proves activation before anything is built on it, U12 tests the core-page path, and failure is a stop condition for the maintainer |
| Registry's `develop` branch moves while the port is built | Pages or the core hook break on a newer Registry | The workbench and CI pin one Registry commit; a bump is a deliberate change run through both suites and the browser checks |
| The parity fixtures miss a combination 7.0.0 handles | A client is sent a different `cfg` than Registry 4 would send | The fixture set is checked against the `CHANGELOG.md` inventory in U6, and each Catch-up pass adds fixtures for changed behavior |
| `main` keeps changing during a long port | The port ships behind Registry 4 without anyone noticing | The Catch-up check of U24 fails on any unrecorded or pending change |
| Registry 5 has almost no working plugin tests upstream | The integration suite takes longer to stand up than planned | U4 comes before any feature unit, and the fast suite carries the parity-critical code without a database |
| The DynamoProvisioner fixes are committed locally but not pushed or deployed | Claims cannot be proven end to end | U22 names the dependency, and the maintainer holds the push commands |
| The production tier still runs an older QDL than the development and test tiers | A production cutover would meet login gates that behave differently | Known promotion gap, outside this plan; the cutover runbook lists it as a precondition |
| Real development credentials sit in `workbench/local/` on the maintainer's machine | A credential is committed by accident | The directory is git-ignored, the secret scan gates every pull request, and both listeners are loopback-only |

### Sequencing

The foundation comes first because every later unit is verified in the workbench. The engine comes next because it has no dependency on Registry 5 and carries the highest parity risk. Data, roles and Admin client pages follow, then OIDC client pages, then Claims, which also need the DynamoProvisioner fixes for their end-to-end proof. Navigation, manuals and the Catch-up record close the port. The import and cutover come last and wait on the maintainer's choice of how Registry 4 is stopped. The questions marked U1 and U4 under Outstanding Questions are answered before those units start.

---

## Implementation Units

File paths are relative to the repository each pull request group names. Unless a group says otherwise, the repository is `cilogon/Oa4mpClient` and the branch is `registry-5`. Paths that begin with `main:` are read from the `main` branch as the source to port from.

| Unit | Title | Key files | Depends on |
|---|---|---|---|
| U1 | Local workbench | `workbench/` | none |
| U2 | Plugin skeleton that loads and activates | `config/plugin.json`, `src/Oa4mpClientPlugin.php` | U1 |
| U3 | Agent browser sessions | `workbench/bin/browser-session` | U1 |
| U4 | Test harness and pull request gate | `tests/run.sh`, `.github/workflows/hermetic-tests.yml` | U2 |
| U5 | Plugin menu hook in Registry core | `app/src/Controller/DashboardsController.php` | U4 |
| U6 | Parity fixtures and Registry 4 exporter | `Test/Parity/`, `Console/Command/Oa4mpParityShell.php` | none |
| U7 | Engine: contract, Marshalling, redaction | `src/Lib/Oa4mp/Marshaller.php` | U4, U6 |
| U8 | Engine: Unmarshalling and comparison | `src/Lib/Oa4mp/Comparator.php` | U7 |
| U9 | OA4MP client with a replaceable transport | `src/Lib/Oa4mp/ServerClient.php` | U7 |
| U10 | Schema, tables, entities and adapter | `config/plugin.json`, `src/Model/` | U4, U7 |
| U11 | Role resolver | `src/Lib/Authz/RoleResolver.php` | U10 |
| U12 | Admin client pages | `src/Controller/Oa4mpAdminClientsController.php` | U9, U11 |
| U13 | Named configuration definitions | `src/Controller/Oa4mpNamedConfigsController.php` | U12 |
| U14 | OIDC client pages and write path | `src/Controller/Oa4mpOidcClientsController.php` | U8, U9, U12 |
| U15 | OIDC client tabs | `src/Controller/Oa4mpAuthorizationsController.php` | U14 |
| U16 | Named configuration on a client | `templates/Oa4mpOidcClients/named_config.php` | U13, U15 |
| U17 | Claims editor and per-client DynamoDB configuration | `src/Controller/Oa4mpClaimsController.php` | U15 |
| U18 | DynamoProvisioner gap assessment | `docs/dynamoprovisioner-registry5-gap-assessment.md` | U1 |
| U19 | DynamoProvisioner blocking fixes | `src/Model/Table/DynamoProvisionersTable.php` | U18 |
| U20 | Menu items and landing page | `src/Oa4mpClientPlugin.php` | U5, U14 |
| U21 | Browser role checks | `docs/browser-checks-registry5.md` | U3, U17, U20 |
| U22 | End-to-end claims proof | `docs/end-to-end-claims-proof.md` | U17, U19 |
| U23 | Manuals and operator instructions | `docs/oidc-client-plugin-manual-registry5.md` | U20 |
| U24 | Catch-up record and check | `docs/catch-up.md`, `bin/catch-up-check.php` | U7 |
| U25 | Import command | `src/Command/ImportCommand.php` | U17 |
| U26 | Cutover runbook and rehearsal | `docs/runbooks/registry5-cutover.md` | U19, U25 |

### PR1: Foundation

Waits on: nothing. The maintainer creates `registry-5` on `cilogon/Oa4mpClient` from the `7.0.0` tag first (KTD14).

### U1. Local workbench

- **Goal:** One command brings up a Registry 5.3.0 service on the maintainer's machine with both logins, a database, and seeded test people.
- **Requirements:** R1, R2, R3, R4, R6, R7; KTD11.
- **Dependencies:** none.
- **Files:** `workbench/README.md`, `workbench/compose.yaml`, `workbench/bin/build-image`, `workbench/bin/make-local-config`, `workbench/bin/up`, `workbench/bin/reset`, `workbench/bin/seed`, `workbench/bin/smoke`, `.gitignore`.
- **Approach:**
  1. `build-image` builds the base and `mod_auth_openidc` images from the Registry checkout whose path the maintainer supplies.
  2. `make-local-config` writes the virtual host file, the test-login password file and the environment file into `workbench/local/`, which is git-ignored.
  3. The compose file publishes both listeners on the loopback interface only and mounts the working copy at the Registry's `local/plugins/Oa4mpClient`.
  4. `seed` creates one CO, three groups, and one person for each case R3 lists that has a Registry record, with login identifiers that match the test-login usernames. The no-record case is a test-login username with no person behind it.
  5. `reset` drops the workbench database and runs Registry's setup again.
- **Execution note:** This is configuration and packaging. Prove it with the smoke script, not unit tests.
- **Patterns to follow:** `Test/docker/docker-compose.yml` and `Test/run.sh` on `main` for compose layout and digest-pinned database images; the Registry checkout's `container/registry/base/comanage_utils.sh` for the environment variables and for the rule that an existing virtual host file is not overwritten.
- **Test scenarios:**
  - Covers AE5. With an image started without `workbench/local/` mounted, the login address offers no basic-authentication login.
  - Covers AE5. Both published ports are bound to the loopback address and to no other.
  - The seeded platform administrator signs in through the test login and reaches the dashboard.
  - A test-login user with no Registry record gets Registry's no-record page, not an error trace.
  - `reset` followed by `seed` twice leaves exactly one of each seeded person.
  - With no CILogon client configured, `smoke` reports the CILogon listener as not configured and still passes the rest.
- **Verification:** The maintainer signs in through CILogon on one listener and an agent signs in as each seeded person on the other.

### U2. Plugin skeleton that loads and activates

- **Goal:** `registry-5` holds a Registry 5 plugin that a platform administrator can activate and that offers an Admin client as a Server type.
- **Requirements:** R13; KTD1, KTD14.
- **Dependencies:** U1.
- **Files:** `config/plugin.json`, `src/Oa4mpClientPlugin.php`, `src/Model/Table/Oa4mpAdminClientsTable.php`, `src/Model/Entity/Oa4mpAdminClient.php`, `src/Controller/Oa4mpAdminClientsController.php`, `templates/Oa4mpAdminClients/fields.inc`, `resources/locales/en_US/oa4mp_client.po`, `composer.json`, `README.md`, `AGENTS.md`, `CHANGELOG.md`.
- **Approach:**
  1. Remove the CakePHP 2 tree: `Config/`, `Console/`, `Controller/`, `Lib/`, `Locale/`, `Model/`, `View/`, `Test/`, `webroot/`, and `.github/workflows/live-server-tests.yml`.
  2. Keep `cfg_contract.json`, the `cfg_*` documents, `bin/qdl-conformance.php`, `CONCEPTS.md` and `docs/`.
  3. Declare one `server` entry point whose table has only its key and its link to the core Server row. U10 owns the schema from then on.
  4. Rewrite `AGENTS.md` and `README.md` for this line: Registry 5 conventions, pull requests based on `registry-5`, tests through `tests/run.sh`.
- **Patterns to follow:** `app/plugins/CoreServer` in the Registry checkout for a `server` entry point; `app/plugins/TermsAgreer/src/TermsAgreerPlugin.php` for the plugin class and routes.
- **Test scenarios:** Test expectation: none -- scaffolding; U4 adds the activation test.
- **Verification:** In the workbench the plugin appears as available, activation creates its table, and adding a Server of the plugin's type in the seeded CO opens the Admin client page.

### U3. Agent browser sessions

- **Goal:** An agent can open a browser already signed in as a named test person, act on pages, and save screenshots outside the repository.
- **Requirements:** R5; F1; KTD12.
- **Dependencies:** U1.
- **Files:** `workbench/bin/browser-session`, `workbench/README.md`.
- **Approach:** The script signs in on the test-login listener as the named person and sets the screenshot directory to a path outside every repository. Installing `agent-browser` needs the maintainer's approval at the time.
- **Test scenarios:** Test expectation: none -- tooling around an external driver.
- **Verification:** One session per seeded person captures the landing page, and `git status` shows nothing new in the repository afterwards.

### U4. Test harness and pull request gate

- **Goal:** `tests/run.sh` runs both suites locally and in CI, and a pull request to `registry-5` cannot merge with a failing or shrunken suite.
- **Requirements:** R25; KTD13.
- **Dependencies:** U2.
- **Files:** `phpunit.xml.dist`, `tests/bootstrap.php`, `tests/run.sh`, `tests/docker/compose.yaml`, `tests/README.md`, `tests/TestCase/ActivationTest.php`, `tests/TestCase/Schema/PluginSchemaTest.php`, `.github/workflows/hermetic-tests.yml`, `.gitleaks.toml`, `.github/pull_request_template.md`.
- **Approach:**
  1. The bootstrap names the Registry root explicitly, because the root search in core plugin bootstraps fails for a plugin under `local/plugins`.
  2. The integration suite gets its own test database in the compose file.
  3. CI checks out `cilogon/registry` at a pinned commit and builds the base image, since pull requests from the machine account's fork receive no secrets.
  4. The runner enforces a floor under the number of tests run and prints an anchored success line.
- **Patterns to follow:** `Test/run.sh` and `.github/workflows/hermetic-tests.yml` on `main`; `docs/solutions/test-failures/oa4mp-test-runner-silent-pass-count-gate.md`; `docs/solutions/integration-issues/oa4mp-gitleaks-secret-scan-usedefault-trap-2026-08-22.md`; `docs/solutions/integration-issues/oa4mp-schema-duplicate-tables-2026-10-20.md`.
- **Test scenarios:**
  - The plugin activates on an empty database and every table in `config/plugin.json` exists afterwards.
  - The schema test fails when a foreign key column has no named index.
  - The schema test fails when a table is declared twice or referenced before it is declared.
  - A run that discovers fewer tests than the floor fails, shown once by lowering the discovered count on purpose.
  - The fast suite passes with networking disabled.
  - The secret scan flags a planted test credential.
- **Verification:** A pull request from the machine account's fork shows the suite and the secret scan as checks, and both pass.

### U18. DynamoProvisioner gap assessment

- **Goal:** A written assessment says what DynamoProvisioner's `registry-5` branch does on Registry 5.3.0 and which gaps block claims.
- **Requirements:** R29, R30; KTD16; AE8.
- **Dependencies:** U1.
- **Files:** `docs/dynamoprovisioner-registry5-gap-assessment.md`.
- **Approach:** Load the branch in the workbench and record, for each claim source and each login gate, what record is written and what the QDL reads. Start from `docs/grounding/registry5-port-research-dynamo.md` and mark each item as observed in the workbench or as read from code only. Include what reaches DynamoDB when a person is hard-deleted, since the branch handles only one of Registry 5's two deletion signals.
- **Test scenarios:** Test expectation: none -- a document.
- **Verification:** Every gap is classified as blocking or not, with the evidence for the classification.

### PR2: Plugin menu hook in Registry core

Waits on: PR1, needed before U5's test can run, because the test uses the Registry 5 test container U4 builds. Target repository: `cilogon/registry`, branch `cilogon-develop`. It is a separate change because it lives in a different repository, where the work is committed locally and the maintainer pushes.

### U5. Plugin menu hook in Registry core

- **Goal:** Registry core shows menu items that active plugins contribute, in the platform menu, the CO configuration page and the CO main menu.
- **Requirements:** R22; KTD10.
- **Dependencies:** U4.
- **Files:** `app/src/Controller/Component/RegistryAuthComponent.php`, `app/src/Controller/DashboardsController.php`, `app/templates/element/menuMain.php`, `app/templates/element/menuPanel.php`, `app/templates/Dashboards/configuration.php`, `app/tests/TestCase/Controller/PluginMenuItemsTest.php`, `app/tests/bootstrap.php`, `app/phpunit.xml.dist`.
- **Approach:**
  1. One collector asks each active plugin's plugin class for items in the three placements, each with its link, label, icon and a yes-or-no answer for the current person and CO.
  2. The templates stop hardcoding an empty plugin name on links and use the item's own.
  3. The main menu renders for a person who is not an administrator when at least one plugin item is visible to them.
  4. Core's own test tree is the stock skeleton and cannot run as it stands, so the hook test runs inside U4's container against its test database, with the smallest bootstrap and configuration change that makes that possible.
- **Patterns to follow:** the `$configMenuItems` and `$platformMenuItems` arrays in `app/src/Controller/DashboardsController.php`; `getMenuPermissions` in `app/src/Controller/Component/RegistryAuthComponent.php`.
- **Test scenarios:**
  - With no plugin contributing items, the three menus render exactly as before the patch.
  - An item visible only to administrators does not appear for an ordinary member.
  - An item visible to a non-administrator makes the main menu render with that one item.
  - Items of an inactive plugin never appear.
  - A contributed link carries its plugin name and resolves to the plugin's controller.
- **Verification:** A workbench image built from the patched checkout shows a contributed test item in each placement.

### PR3: Parity fixtures and Registry 4 exporter

Waits on: nothing. Branch `main`. It is a separate pull request because it changes the Registry 4 line, which has its own base branch and gate.

### U6. Parity fixtures and Registry 4 exporter

- **Goal:** `main` can turn fixture settings into the exact request body and `cfg` the 7.x plugin would send, with no network.
- **Requirements:** R8, R24; KTD3.
- **Dependencies:** none.
- **Files:** `Test/Parity/fixtures/`, `Test/Parity/expected/`, `Test/Parity/README.md`, `Console/Command/Oa4mpParityShell.php`, `Test/Case/Parity/ParityExporterTest.php`, `Test/run.sh`.
- **Approach:**
  1. Fixtures are JSON files in the array shape `oa4mpMarshallContent` and `oa4mpMarshallCfgQdl` already take.
  2. The fixture set covers: a minimal confidential client; a public client; refresh tokens on and off; one claim per DynamoDB claim source with and without constraints; Require Active Status and Authorized User Group with and without redirect URLs; the no-record redirect; a per-client DynamoDB configuration and the Default; a Named configuration; a JWT access token; the reserved key claim.
  3. No fixture uses LDAP.
  4. Expected output is committed on `main`, so a later change to Marshalling on `main` shows up as a changed expected file.
- **Patterns to follow:** `Console/Command/Oa4mpTestShell.php` for a shell run inside the test container; `Test/Case/Model/ClaimCfgDriftTest.php` for building client data.
- **Test scenarios:**
  - Each fixture exports the same bytes on two consecutive runs.
  - The exported output of every fixture equals its committed expected file.
  - The public client fixture exports no `cfg`.
  - A fixture with an unknown key fails the export instead of being ignored.
  - The exporter makes no HTTP request.
- **Verification:** `Test/run.sh` passes on `main` with the new tests counted above the floor.

### PR4: Engine

Waits on: PR1 (merge order only), PR3 (merge order only; the expected files are regenerated from merged `main` before this group merges). It is separate because the maintainer reviews every pull request (`AGENTS.md`, shipping flow) and the whole port is too large to review well at once.

### U7. Engine: contract, Marshalling, redaction

- **Goal:** Framework-free code produces, for any fixture, the same request body and `cfg` as Registry 4.
- **Requirements:** R8, R9, R21, R24; KTD2, KTD3; AE1.
- **Dependencies:** U4, U6.
- **Files:** `src/Lib/Oa4mp/CfgContract.php`, `src/Lib/Oa4mp/Marshaller.php`, `src/Lib/Oa4mp/ClientState.php`, `src/Lib/Oa4mp/Redactor.php`, `src/Lib/Enum/ScopeEnum.php`, `bin/parity-sync.php`, `tests/Parity/fixtures/`, `tests/Parity/expected/`, `tests/Parity/SOURCE`, `tests/Unit/Oa4mp/MarshallerParityTest.php`, `tests/Unit/Oa4mp/CfgContractTest.php`, `tests/Unit/Oa4mp/RedactorTest.php`.
- **Approach:**
  1. Port these method groups from `main:Model/Oa4mpClientOa4mpServer.php`: contract loading and checks, the declared-row builder, redaction, the client-state predicates, `oa4mpMarshallCfgQdl`, and `oa4mpMarshallContent`.
  2. Keep key order and the comment signature text byte for byte, because the comparator checks that text. Take the two Registry addresses of KTD3 as inputs instead of asking a router for them.
  3. `bin/parity-sync.php` copies fixtures and expected files from a named `main` commit and records that commit in `tests/Parity/SOURCE`.
- **Patterns to follow:** `docs/solutions/logic-errors/oa4mp-comparator-marshaller-asymmetry-2026-08-22.md`; `docs/solutions/integration-issues/oa4mp-public-client-cfg-rejected-2026-08-03.md`; `docs/solutions/integration-issues/oa4mp-group-gate-string-group-id-never-matches.md`.
- **Test scenarios:**
  - Covers AE1. For every fixture, the request body and `cfg` equal the expected files.
  - The parity test fails when `tests/Parity/SOURCE` is missing or the fixture and expected file names do not match one to one.
  - A public client produces no `cfg`.
  - Every `cfg` carries the `contract_version` found in `cfg_contract.json`.
  - A field the contract does not declare is withheld, and the log names the field without its value.
  - The Authorized User Group identifier is emitted as a number.
  - An empty "any type" constraint is emitted as the explicit `all` value.
  - A constraint missing its field or its value is dropped.
  - The redactor removes every secret-bearing name from a JSON log line.
- **Verification:** The fast suite passes with no database and no network.

### U8. Engine: Unmarshalling and comparison

- **Goal:** Sync verification gives the same three answers as 7.0.0: in sync, out of sync, or check failed.
- **Requirements:** R10, R11; KTD2, KTD4; AE2.
- **Dependencies:** U7.
- **Files:** `src/Lib/Oa4mp/Unmarshaller.php`, `src/Lib/Oa4mp/Comparator.php`, `src/Lib/Oa4mp/Verdict.php`, `tests/Unit/Oa4mp/UnmarshallerTest.php`, `tests/Unit/Oa4mp/ComparatorTest.php`, `tests/Unit/Oa4mp/RoundTripTest.php`, `tests/Unit/Oa4mp/data/`.
- **Approach:**
  1. Port `oa4mpUnMarshallContent`, `oa4mpUnMarshallCfgQdlv3`, `normalizeClaimForComparison`, `isClientDataSynchronized`, `decodeServerResponse`, `verdictFromComparison` and `compareToServerObject` from `main:Model/Oa4mpClientOa4mpServer.php`.
  2. The comparator and the marshaller share one function that decides whether a value counts as present.
  3. A `cfg` in an older format yields "check failed" and names the format.
- **Patterns to follow:** `docs/solutions/logic-errors/oa4mp-unmarshall-claim-comparator-drift-2026-05-05.md`; `docs/solutions/logic-errors/oa4mp-verdict-conflates-failed-check-with-mismatch-2026-08-24.md`; `docs/solutions/test-failures/oa4mp-sync-check-needs-the-saved-client-shape.md`; `docs/solutions/logic-errors/oa4mp-verify-response-encoding-discarded-2026-08-24.md`.
- **Test scenarios:**
  - For every parity fixture, the marshalled output read back and compared with the saved client shape is in sync.
  - Covers AE2. A Callback changed on the server side is reported out of sync and the differing field is named.
  - An exception inside the comparison yields "check failed", never "out of sync".
  - A server response with a field the plugin does not know keeps that field in the extras value.
  - A group identifier that is text on one side and a number on the other compares equal.
  - A response declared as ISO-8859-1 is decoded before comparison.
  - A `cfg` in an older format yields "check failed" with the format named.
  - A client with authentication method "none" and only the `openid` scope is read as public.
- **Verification:** The fast suite passes, and each new test was seen to fail once against a deliberately broken comparator.

### U9. OA4MP client with a replaceable transport

- **Goal:** One class makes every call to OA4MP, and tests can replace its transport so no test reaches the network.
- **Requirements:** R9, R11; KTD8, KTD9.
- **Dependencies:** U7.
- **Files:** `src/Lib/Oa4mp/ServerClient.php`, `src/Lib/Oa4mp/Transport.php`, `src/Lib/Oa4mp/CakeHttpTransport.php`, `tests/Unit/Oa4mp/FakeTransport.php`, `tests/Unit/Oa4mp/ServerClientTest.php`.
- **Approach:** Port `oa4mpNewClient`, `oa4mpEditClient`, `oa4mpDeleteClient`, `oa4mpVerifyClient` and the request builders from `main:Model/Oa4mpClientOa4mpServer.php`. Keep their rules for which calls carry `api_version=latest` and which status codes count as success.
- **Patterns to follow:** `createHttpClient` in the Registry checkout's `app/plugins/CoreServer/src/Model/Table/HttpServersTable.php` for building a CakePHP HTTP client.
- **Test scenarios:**
  - Create, read, update and delete each build the method, address, query and headers 7.0.0 builds.
  - A create answered with 200 or 201 returns the client ID and secret.
  - An update answered with anything but 200 is a failure.
  - A delete answered with anything but 204 is a failure.
  - A 401, a 500 and a timeout each return an error result, and the captured log contains no secret.
  - Under the test environment, constructing the real transport raises an error.
- **Verification:** The fast suite passes with networking disabled.

### PR5: Data model, roles and Admin client

Waits on: PR4 (merge order only). It is separate for the same review-size reason as PR4.

### U10. Schema, tables, entities and adapter

- **Goal:** Every record the plugin stores has a table, validation and a path into the engine's array shape.
- **Requirements:** R13, R15, R20; KTD1, KTD2, KTD7, KTD9.
- **Dependencies:** U4, U7.
- **Files:** `config/plugin.json`, `src/Model/Table/`, `src/Model/Entity/`, `src/Lib/Oa4mp/EntityAdapter.php`, `src/Lib/Enum/AwsRegionEnum.php`, `tests/TestCase/Model/Table/`, `tests/Unit/Oa4mp/EntityAdapterTest.php`, `tests/TestCase/Schema/PluginSchemaTest.php`.
- **Approach:**
  1. Create one table for each box in the ownership chain of the High-Level Technical Design, with names that start with `oa4mp_`.
  2. Give every foreign key a named index and a matching association, as Registry 5's schema manager and rules require.
  3. Carry the 7.0.0 validation rules from the models on `main`.
  4. Close `_accessible` and mark secrets hidden as KTD7 and KTD9 say.
  5. Find out how Registry's clone command selects the tables under a Server row, and keep every plugin table out of it (KTD1).
- **Patterns to follow:** `app/plugins/CoreServer/src/Model/Table/MatchServerAttributesTable.php` in the Registry checkout for a table three links below a CO; `main:Config/Schema/schema.xml` for columns; `docs/solutions/logic-errors/oa4mp-admin-client-hasone-duplicate-insert-2026-06-30.md`.
- **Test scenarios:**
  - Entities built from each parity fixture adapt to arrays equal to the fixture's input.
  - A refresh token lifetime over one year fails validation.
  - A duplicate Callback on one client fails validation.
  - A home URL with leading and trailing spaces is stored trimmed.
  - Patching an entity with a posted `id` or parent key leaves both unchanged.
  - An entity rendered as JSON contains no secret field.
  - The CO of a Claim constraint resolves to the CO of its Admin client's Server row.
  - No table for LDAP configuration or Search attributes exists.
  - Cloning a CO that has an Admin client copies no plugin row into the new CO.
- **Verification:** Activation on an empty database creates every table, and the schema test passes.

### U11. Role resolver

- **Goal:** One class says what a given person may do to a given plugin record.
- **Requirements:** R14, R16; KTD6; AE3.
- **Dependencies:** U10.
- **Files:** `src/Lib/Authz/RoleResolver.php`, `tests/TestCase/Authz/RoleResolverTest.php`.
- **Approach:** Port the three permission sources KTD6 names into one table of action against role. Read the allowlist from `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` with strict comparison.
- **Patterns to follow:** the permission closure in the Registry checkout's `app/src/Model/Table/PetitionsTable.php`; `docs/solutions/security-issues/oa4mp-admin-flag-session-check-loose-in-array-2026-11-16.md`.
- **Test scenarios:**
  - For each person R3 lists and each action, the answer equals the 7.0.0 answer, written as one table-driven test.
  - Covers AE3. A person in only one client's Editor group may edit that client and may not add a client or open another.
  - A manager of one Admin client may manage clients under another Admin client in the same CO.
  - A manager loses edit rights on a client that has an Editor group they are not in.
  - With the allowlist set, a platform administrator who is not on it is refused every Admin client action.
  - With the allowlist unset, any platform administrator is allowed.
  - A username that only loosely equals an allowlist entry is refused.
  - A person who is not active is refused everything.
  - A membership that ended yesterday confers nothing.
- **Verification:** The integration suite passes with the seeded people and the no-record login as fixtures.

### U12. Admin client pages

- **Goal:** An allowed platform administrator can set up an Admin client, its DynamoDB Default configuration and its delegation.
- **Requirements:** R14, R16, R18, R42; KTD1, KTD5, KTD9, KTD17.
- **Dependencies:** U9, U11.
- **Files:** `src/Controller/Oa4mpAdminClientsController.php`, `src/Model/Table/Oa4mpAdminClientsTable.php`, `src/Controller/Oa4mpDynamoConfigsController.php`, `templates/Oa4mpAdminClients/fields.inc`, `templates/Oa4mpAdminClients/columns.inc`, `templates/Oa4mpAdminClients/delegate.php`, `resources/locales/en_US/oa4mp_client.po`, `tests/TestCase/Controller/Oa4mpAdminClientsControllerTest.php`.
- **Approach:**
  1. Port the pages from `main:Controller/Oa4mpClientCoAdminClientsController.php` and `main:View/Oa4mpClientCoAdminClients/fields.inc`, without the LDAP parts.
  2. An Admin client with no server address or credentials counts as not configured and is never offered when a client is added.
  3. A platform-wide index lists Admin clients across COs for the platform menu link.
- **Patterns to follow:** `app/plugins/CoreServer/templates/HttpServers/fields.inc` in the Registry checkout for an entry-point form with tabs.
- **Test scenarios:**
  - An allowed platform administrator creates an Admin client with a Default configuration, and the response body does not echo either secret.
  - Saving the form with the secret left blank keeps the stored secret.
  - A CO administrator who is not a platform administrator cannot view or edit the Admin client's settings.
  - That CO administrator can open the delegate page and set the management group, as in 7.0.0.
  - A Server row of this type created through core's Servers page by a person the allowlist excludes stays not configured.
  - Deleting an Admin client that has OIDC clients through the plugin's delete action is refused and the message gives the count.
  - Deleting an Admin client with no clients through the plugin's delete action removes it, its Server row and its Default configuration.
  - A CO administrator who deletes the Server row on core's Servers page is refused, with and without OIDC clients, and the Server row, the Admin client and the clients all remain.
  - A delete of the Server row through core's REST API is refused the same way.
  - A Server of this type added through core's REST API with a nested Admin client object stays not configured.
  - Editing the core Server row's description or status changes nothing about what the Admin client can do.
  - A hand-built post that names a different Server row leaves the link unchanged.
- **Verification:** In the workbench, the seeded platform administrator sets up an Admin client against the development OA4MP and the page reports it as configured.

### U13. Named configuration definitions

- **Goal:** An allowed platform administrator can create, edit and delete the Named configurations an Admin client offers.
- **Requirements:** R15, R17.
- **Dependencies:** U12.
- **Files:** `src/Controller/Oa4mpNamedConfigsController.php`, `src/Model/Table/Oa4mpNamedConfigsTable.php`, `templates/Oa4mpNamedConfigs/fields.inc`, `templates/Oa4mpNamedConfigs/columns.inc`, `tests/TestCase/Controller/Oa4mpNamedConfigsControllerTest.php`.
- **Approach:** Port from `main:Controller/Oa4mpClientCoNamedConfigsController.php`. Definitions belong to an Admin client, because Registry 5 gives plugin data no way to belong to a CO directly (KTD1).
- **Test scenarios:**
  - A definition with valid JSON and a scope list is saved.
  - A definition with invalid JSON is rejected with a message and nothing is saved.
  - A person the allowlist excludes is refused.
  - Deleting a definition that a client uses fails and leaves that client's reference intact, as the foreign key does on `main`.
- **Verification:** The integration suite passes.

### PR6: OIDC clients

Waits on: PR5 (merge order only). It is separate for the same review-size reason as PR4.

### U14. OIDC client pages and write path

- **Goal:** Administrators, managers and editors can list, add, edit and delete OIDC clients, with every write following KTD8.
- **Requirements:** R10, R11, R15, R16, R18, R21; KTD7, KTD8, KTD10; AE2, AE11; F2.
- **Dependencies:** U8, U9, U12.
- **Files:** `src/Controller/Oa4mpOidcClientsController.php`, `src/Model/Table/Oa4mpOidcClientsTable.php`, `src/Controller/Oa4mpCallbacksController.php`, `templates/Oa4mpOidcClients/index.php`, `templates/Oa4mpOidcClients/add.php`, `templates/Oa4mpOidcClients/edit.php`, `templates/element/oa4mpClientTabs.php`, `webroot/js/oa4mp-client.js`, `resources/locales/en_US/oa4mp_client.po`, `tests/TestCase/Controller/Oa4mpOidcClientsControllerTest.php`, `tests/TestCase/Controller/WritePathTest.php`.
- **Approach:**
  1. Port add, edit and delete from `main:Controller/Oa4mpClientCoOidcClientsController.php` and Callbacks from `main:Controller/Oa4mpClientCoCallbacksController.php`.
  2. The index is the single landing page of KTD10 and lists only what the role resolver allows.
  3. A new client gets the 7.0.0 defaults, including Require Active Status on for a confidential client.
  4. The client secret is shown once, on the page that follows creation.
  5. Inline scripts carry Registry 5's script nonce, and the copy button uses a script served from the plugin.
- **Patterns to follow:** `docs/solutions/logic-errors/oa4mp-url-whitespace-server-first-write-drift-2026-11-02.md`; `docs/solutions/security-issues/oa4mp-oidc-edit-saved-posted-identifiers-2026-11-04.md`; `docs/solutions/logic-errors/oa4mp-require-active-status-shown-ticked-when-unsaved.md`; `templates/ProvisioningTargets/status.php` in the Registry checkout for a custom action page.
- **Test scenarios:**
  - An add with a refresh token lifetime over one year shows an error, keeps what was typed, and the fake transport records no call.
  - The corrected add makes exactly one create call and stores one client.
  - Covers AE2. Editing a client whose server copy differs is refused as out of sync.
  - When the read from OA4MP fails, the edit is refused with the "check failed" message, not the out-of-sync one.
  - When OA4MP accepts and the local save fails, the page shows the repair text and the log holds the client ID and no secret.
  - Covers AE11. A hand-built post that names another client's id is refused and that client is unchanged.
  - A public client is created with no `cfg` in the create call.
  - A new confidential client has Require Active Status stored as on.
  - Delete calls OA4MP first and removes the row only after a 204.
  - When OA4MP refuses the delete, the row stays.
  - The index shows every client to an administrator, every client in the CO to a manager, only their clients to an editor, and none to an ordinary member.
  - An ordinary member who opens a client's edit address is refused.
- **Verification:** In the workbench a CO administrator creates, edits and deletes a confidential client on the development OA4MP.

### U15. OIDC client tabs

- **Goal:** Scopes, token settings, authorization settings and the Editor group are editable on their tabs under the same write rules as the client itself.
- **Requirements:** R11, R15, R16, R21, R42; KTD7, KTD8, KTD17.
- **Dependencies:** U14.
- **Files:** `src/Controller/Oa4mpScopesController.php`, `src/Controller/Oa4mpAccessTokensController.php`, `src/Controller/Oa4mpRefreshTokensController.php`, `src/Controller/Oa4mpAuthorizationsController.php`, `src/Controller/Oa4mpAccessControlsController.php`, `templates/Oa4mpScopes/edit.php`, `templates/Oa4mpAccessTokens/edit.php`, `templates/Oa4mpRefreshTokens/edit.php`, `templates/Oa4mpAuthorizations/edit.php`, `templates/Oa4mpAccessControls/edit.php`, `tests/TestCase/Controller/Oa4mpClientTabsTest.php`, `tests/TestCase/Model/GroupInUseTest.php`.
- **Approach:**
  1. Port each tab from its controller on `main`.
  2. Apply KTD7 to every tab. On `main` the token and authorization tabs still save posted hidden ids, so this is where the port is stricter than its source.
  3. A posted group must be one the page offered for that CO.
  4. Add the delete rule on core Groups that KTD17 describes.
- **Test scenarios:**
  - Changing scopes updates OA4MP and then the stored rows.
  - Turning Require Active Status off and on, with a redirect URL, changes the `cfg` as the parity fixtures expect.
  - A posted Authorized User Group from another CO is refused.
  - After an Editor group is set, a member of it can edit the client and a manager outside it cannot.
  - Deleting a group used as management group, Editor group or Authorized User Group through core's Groups page is refused, the group is not marked deleted, and the message names where it is used.
  - A hand-built post to the access token tab that names another client is refused.
  - The JWT access token setting appears in the `cfg`.
  - For a public client the authorization and token tabs are absent, and their addresses are refused.
- **Verification:** The integration suite passes and the tab bar matches the role in the workbench.

### U16. Named configuration on a client

- **Goal:** Applying or removing a Named configuration on a client behaves as R17 says.
- **Requirements:** R17, R21; KTD7.
- **Dependencies:** U13, U15.
- **Files:** `src/Controller/Oa4mpOidcClientsController.php`, `templates/Oa4mpOidcClients/named_config.php`, `templates/Oa4mpOidcClients/named_config_confirm.php`, `tests/TestCase/Controller/NamedConfigApplyTest.php`.
- **Approach:** Port from `main:Controller/Oa4mpClientNamedConfigActions.php`. While a Named configuration is applied, the hidden tabs refuse requests on the server side as well.
- **Patterns to follow:** `docs/solutions/logic-errors/oa4mp-named-config-claims-inert-2026-08-22.md`; `docs/solutions/ui-bugs/oa4mp-info-topbox-needs-core-markup-2026-11-16.md` for the warning layout, re-derived for Registry 5 markup.
- **Test scenarios:**
  - Applying shows a confirmation that lists what will be deleted.
  - After confirming, the client's own scopes, Claims, authorization settings, token settings and DynamoDB configuration are gone, and the `cfg` sent equals the parity fixture for a Named configuration.
  - While one is applied, a direct request to the Claims or Scopes tab is refused.
  - Removing shows a confirmation and then resets the client to new-client defaults.
  - Cancelling either confirmation changes nothing.
  - A public client is not offered a Named configuration.
- **Verification:** The integration suite passes.

### PR7: Claims

Waits on: PR6 (merge order only). It is separate for the same review-size reason as PR4.

### U17. Claims editor and per-client DynamoDB configuration

- **Goal:** A user can map Registry values to claims with constraints, and can give one client its own DynamoDB configuration.
- **Requirements:** R15, R19; KTD5, KTD8; AE4.
- **Dependencies:** U15.
- **Files:** `src/Controller/Oa4mpClaimsController.php`, `src/Model/Table/Oa4mpClaimsTable.php`, `src/Model/Table/Oa4mpClaimConstraintsTable.php`, `src/Lib/Oa4mp/ClaimSources.php`, `src/Controller/Oa4mpDynamoConfigsController.php`, `templates/Oa4mpClaims/index.php`, `templates/Oa4mpClaims/edit.php`, `webroot/js/oa4mp-claims.js`, `tests/TestCase/Controller/Oa4mpClaimsControllerTest.php`, `tests/Unit/Oa4mp/ClaimSourcesTest.php`.
- **Approach:**
  1. Port the DynamoDB path of `main:Controller/Oa4mpClientClaimsController.php` and `main:View/Oa4mpClientClaims/fields.inc`.
  2. Validate before the server call. On `main` the Claims tab writes to the server first, so the port is stricter here too.
  3. `ClaimSources` decides which sources R19 allows from which plugins are active in the running Registry.
  4. Constraint choices come from the CO's own types for identifiers, email addresses, names and SSH keys.
  5. A stored claim whose source has become unavailable stays listed and can be deleted.
- **Patterns to follow:** `docs/solutions/logic-errors/oa4mp-per-client-dynamo-config-snapshot-never-refreshed-2026-09-18.md`; `docs/solutions/logic-errors/oa4mp-toclaim-dynamo-config-duplicate-insert-2026-09-18.md`; `docs/solutions/logic-errors/oa4mp-qdl-key-claim-overwritten-across-phases-2026-11-11.md`.
- **Test scenarios:**
  - Adding one claim for each available source produces the mapping the parity fixtures expect.
  - Covers AE4. With no Unix cluster support, Unix cluster accounts are not offered.
  - Covers AE4. With both conditions of R19 reported as met, Unix cluster accounts are offered.
  - With the SSH key plugin inactive, SSH keys are not offered.
  - A claim whose constraint lacks a value fails validation and the fake transport records no call.
  - The reserved key claim name is refused as an output claim name.
  - A per-client DynamoDB configuration replaces the Default in the `cfg`, and removing it restores the Default.
  - A stored claim whose source is no longer available is still listed and can be deleted.
  - With no Default configuration on the Admin client, the editor says so and offers no claim.
  - A hand-built post that names a claim of another client is refused.
- **Verification:** In the workbench a CO administrator adds an email claim with a type constraint and the next edit reports the client in sync.

### PR8: DynamoProvisioner blocking fixes

Waits on: PR1, needed before U19 can start, because U19 follows the assessment of U18 and is verified in the workbench. Target repository: `cilogon/DynamoProvisioner`, a branch from `registry-5`. It is separate because it lives in a different repository, where the work is committed locally and the maintainer pushes.

### U19. DynamoProvisioner blocking fixes

- **Goal:** On Registry 5.3.0, DynamoProvisioner can be configured and writes the records the QDL needs for every claim source R19 offers.
- **Requirements:** R12, R30; KTD16.
- **Dependencies:** U18.
- **Files:** `src/Model/Table/DynamoProvisionersTable.php`, `src/Model/Table/DynamoProvisionerAttrMapsTable.php`, `src/Model/Table/DynamoProvisionerKeysTable.php`, `phpunit.xml.dist`, `tests/bootstrap.php`, `tests/TestCase/RecordBuilderTest.php`.
- **Approach:** Make the five fixes KTD16 lists. Take the expected attribute names and shapes from the Registry 4 code on that repository's `main`, so the deployed QDL keeps reading the same record.
- **Test scenarios:**
  - A person whose role has an organization and a department gets both written under the names the QDL reads.
  - A person who owns a group gets the owner flag set for that group and not for others.
  - A person with an SSH key gets the SSH key attribute.
  - A person with a Terms and Conditions agreement gets the agreement attribute with its description and status.
  - A person with none of these gets none of those attributes, as on `main`.
  - No Unix cluster attribute is written.
- **Verification:** In the workbench a CO administrator opens the provisioner's configuration page, saves it, and a reprovisioned person's item in the development table shows the fixed attributes.

### PR9: Navigation, proof, manuals and Catch-up

Waits on: PR7 (merge order only). U20 and U22 are verified in a workbench whose image includes PR2 and whose DynamoProvisioner includes PR8. It is separate for the same review-size reason as PR4.

### U20. Menu items and landing page

- **Goal:** The people 7.0.0 shows a link to see one in Registry 5, and the plugin works by address when the core hook is absent.
- **Requirements:** R22, R23; KTD6, KTD10; AE6.
- **Dependencies:** U5, U14.
- **Files:** `src/Oa4mpClientPlugin.php`, `src/Lib/Authz/RoleResolver.php`, `tests/TestCase/MenuItemsTest.php`.
- **Approach:** The plugin class returns its three items and asks the role resolver who may see each. The audience rule comes from `docs/solutions/ui-bugs/oa4mp-main-menu-link-admins-by-coincidence-2026-11-16.md`.
- **Test scenarios:**
  - For each person R3 lists, the visibility of each of the three items equals the 7.0.0 audience.
  - A platform administrator viewing a CO they do not belong to sees the main-menu item.
  - An ordinary member and a person who is not active see no item.
  - Covers AE6. With the hook absent from core, the landing address works for each role.
- **Verification:** In a workbench image with PR2, each seeded person sees or does not see the link as the test table says.

### U21. Browser role checks

- **Goal:** Every behavior that depends on who is logged in has been seen working in a real browser for each role.
- **Requirements:** R26; F1.
- **Dependencies:** U3, U17, U20.
- **Files:** `docs/browser-checks-registry5.md`.
- **Approach:** Write the scenario list from the November 2026 browser checklist, dropping LDAP items and re-deriving page details for Registry 5. Run each scenario through `agent-browser` as the role it names.
- **Test scenarios:** Test expectation: none -- this unit is itself the browser verification.
- **Verification:** The document records, for each scenario and role, the commit it was run against and the outcome. Screenshots stay outside the repository.

### U22. End-to-end claims proof

- **Goal:** A real login through a client created in Registry 5 returns the configured claims and honors both login gates.
- **Requirements:** R12, R32; F2.
- **Dependencies:** U17, U19.
- **Files:** `docs/end-to-end-claims-proof.md`.
- **Approach:** Create a client on the development OA4MP, provision people to the development table with the fixed DynamoProvisioner, and log in through the client. The maintainer performs the login, since it needs a real identity.
- **Test scenarios:** Test expectation: none -- a live verification that needs the maintainer's credentials.
- **Verification:** The document records one claim per available source returned as configured, a person who is not active refused under Require Active Status, and a non-member refused under an Authorized User Group.

### U23. Manuals and operator instructions

- **Goal:** A subscriber's administrator and a CILogon operator can each do their job from a document.
- **Requirements:** R23, R33, R41.
- **Dependencies:** U20.
- **Files:** `docs/oidc-client-plugin-manual-registry5.md`, `docs/operator-install-registry5.md`, `README.md`.
- **Approach:** Write the Registry 5 edition from `docs/oidc-client-plugin-manual.md`. The operator document covers installation under `local/plugins`, activation, the two environment variables, Admin client setup, the rule that a DynamoDB table has one writing Registry, the core menu hook, the landing address for people who see no menu, and a warning that deleting a CO removes the plugin's records without deleting its clients on OA4MP, so the clients are deleted first.
- **Test scenarios:** Test expectation: none -- documents.
- **Verification:** After a workbench reset, following only the operator document ends with a working Admin client.

### U24. Catch-up record and check

- **Goal:** Anyone can tell from one file whether the Registry 5 plugin is level with `main`, and a script fails when it is not.
- **Requirements:** R27, R28; KTD18; AE7; F3.
- **Dependencies:** U7.
- **Files:** `docs/catch-up.md`, `bin/catch-up-check.php`, `tests/Unit/CatchUpCheckTest.php`, `docs/release-checklist-registry5.md`, `.github/workflows/hermetic-tests.yml`.
- **Approach:** The record has one row per change merged to `main` after `7.0.0`, with a status and either the `registry-5` pull request or the reason it does not apply. The first pass runs here and includes regenerating the parity files from the tip of `main`.
- **Test scenarios:**
  - Covers AE7. A merge on `main` with no row makes the check fail and name the merge.
  - A row marked pending makes the check fail.
  - A record where every row is ported or not applicable passes.
  - A row with an unknown status makes the check fail.
  - A change to `cfg_contract.json` on `main` is named separately in the output.
- **Verification:** The check passes at the tip of `registry-5` after the first pass.

### PR10: Import and cutover

Waits on: PR9 (merge order only). U26 also waits on the maintainer's choice of how Registry 4 is stopped (Outstanding Questions). It is separate for the same review-size reason as PR4.

### U25. Import command

- **Goal:** An operator can carry a Registry 4 deployment's plugin records into Registry 5, or learn exactly why not, without changing anything on OA4MP.
- **Requirements:** R34, R35, R36; KTD4, KTD15; AE9, AE10.
- **Dependencies:** U17.
- **Files:** `src/Command/ImportCommand.php`, `src/Lib/Import/Registry4Reader.php`, `src/Lib/Import/Translator.php`, `src/Lib/Import/Refusals.php`, `tests/TestCase/Command/ImportCommandTest.php`, `tests/TestCase/Command/data/registry4-plugin.sql`.
- **Approach:**
  1. The command runs as a dry run unless told otherwise and prints what it would import and every refusal.
  2. Refusal reasons, all evaluated before any row is written: LDAP claim sourcing; a `cfg` on the server in an older format; a claim source Registry 5 cannot supply; a group or type the record points at that Registry 5 does not have; a client that is out of sync with OA4MP or whose check failed.
  3. Rows keep their CO and group identifiers, which Transmogrify preserves.
  4. A verify step reads each imported client from OA4MP and runs Sync verification.
- **Patterns to follow:** `app/availableplugins/Transmogrify/src/Command/TransmogrifyCommand.php` in the Registry checkout for reading the Registry 4 source connection.
- **Test scenarios:**
  - With only supported clients, the dry run lists them all, the real run stores them all, and the counts match.
  - Covers AE9. With one LDAP-sourced client, that client is named as refused and no row is stored.
  - Covers AE10. An imported client keeps its OA4MP client ID and verifies in sync against the fake transport.
  - A second run after a successful import refuses instead of storing duplicates.
  - A client that points at a group missing from Registry 5 is refused and the group is named.
  - A client whose copy on OA4MP differs from its Registry 4 record is named as refused and no row is stored.
  - Admin client secrets and AWS keys are stored after import and appear nowhere in the command's output.
  - A failure partway through leaves no plugin row behind.
  - The fake transport records only read calls.
- **Verification:** The integration suite passes against the Registry 4 sample data.

### U26. Cutover runbook and rehearsal

- **Goal:** An operator has an ordered procedure for moving one Registry 4 deployment, and it has been run once from start to finish.
- **Requirements:** R37, R38, R39, R40, R41; KTD15; AE12; F4.
- **Dependencies:** U19, U25.
- **Files:** `docs/runbooks/registry5-cutover.md`, `docs/runbooks/registry5-cutover-rehearsal.md`.
- **Approach:**
  1. A preflight runs while Registry 4 is still in service: Transmogrify into a scratch Registry 5 database, run the import's dry run there, and start the cutover only when it reports no refusal.
  2. The runbook then follows F4 and adds, for each step, what state both Registries and OA4MP are in if it fails and what the operator does next.
  3. It tells the operator to rebuild the DynamoProvisioner target and its attribute maps by hand, since Transmogrify carries no configuration for it.
  4. After Registry 5 has reprovisioned, a step compares the table's items with the keys Registry 5 saved and stops the cutover while any item remains that Registry 5 did not write.
  5. The rehearsal source is a Registry 4 deployment made in the Registry 4 test container, whose 7.0.0 plugin creates real clients on the development OA4MP and whose DynamoProvisioner provisions its people to the rehearsal table first.
  6. That deployment includes an LDAP-sourced client, a Named configuration, an Editor group, a group with a colon in its name, and a client that has drifted.
- **Patterns to follow:** `docs/runbooks/oa4mp-extras-pre-deploy-snapshot.md` for runbook form.
- **Test scenarios:** Test expectation: none -- a procedure, proven by the rehearsal.
- **Verification:** The rehearsal record shows the preflight refusing while the LDAP-sourced client or the drifted client existed and passing after both were fixed in Registry 4, every imported client in sync with its original client ID, no item left in the table that Registry 5 did not write, and a person removed from an Authorized User Group in Registry 5 refused at the next login. The rehearsal's clients are removed from the development OA4MP afterwards.

---

## Verification Contract

| Where | Command or check | Proves |
|---|---|---|
| `registry-5` | `tests/run.sh` | Both suites pass in a Registry 5 container; the test count is at or above the floor |
| `registry-5` | `tests/run.sh --unit` | The fast suite, including the Parity check, passes with no database or network |
| `registry-5` | `php -l` on each changed PHP file | No syntax errors |
| `registry-5` | `php bin/catch-up-check.php` | Nothing merged to `main` after `7.0.0` is unrecorded or pending |
| `registry-5` | `workbench/bin/smoke` | The workbench is up, both listeners are loopback-only, the test login works |
| `registry-5` | `php bin/qdl-conformance.php --tier us-east-2-dev --config-repo <checkout>` | The contract the port emits is one the development tier's QDL implements |
| `main` | `Test/run.sh` | The Registry 4 suite, including the exporter tests, passes |
| `cilogon/registry` | the hook test under `app/tests/TestCase/Controller/` | Menus are unchanged without contributing plugins and correct with them |
| `cilogon/DynamoProvisioner` | the record builder tests | The fixed records have the shape the QDL reads |
| Workbench | the scenarios in `docs/browser-checks-registry5.md` | Role-dependent behavior, per R26 |
| Workbench and development tier | the run recorded in `docs/end-to-end-claims-proof.md` | R32 |

Every regression test added during this work is run once against the behavior it guards being broken, and seen to fail, before it is relied on. PHP style is checked against the Registry checkout's `app/phpcs.xml` without automatic fixing, pending the maintainer's choice of formatter (Outstanding Questions).

---

## Definition of Done

- Every requirement R1-R42 is met, or is listed under Deferred to Follow-Up Work with the maintainer's agreement.
- Each unit's test scenarios exist as tests and pass, and its Verification line has been observed.
- Each pull request group on `cilogon/Oa4mpClient` (PR1, PR3 to PR7, PR9, PR10) has an upstream pull request with passing checks. A pull request showing no checks does not count as passing.
- PR2 and PR8 exist as local commits for `cilogon/registry` and `cilogon/DynamoProvisioner`, their tests pass, and the maintainer has the exact commands to push them.
- `docs/catch-up.md` shows nothing pending at the commit proposed for the first 8.x tag.
- `docs/end-to-end-claims-proof.md` and `docs/runbooks/registry5-cutover-rehearsal.md` each record a completed run.
- No secret, credential or personal data appears in any commit, pull request text, screenshot kept in a repository, or log excerpt in a document.
- Code from approaches that were tried and abandoned is removed from every branch before its pull request is called ready.
- `AGENTS.md`, `README.md`, `CONCEPTS.md` and `CHANGELOG.md` on `registry-5` describe the Registry 5 plugin as built.

---

## Deferred / Open Questions

These entries are review items left for the author. They do not block implementation.

### From 2026-11-20 review

- **A person or group changed in Registry 4 during a cutover can arrive stale in Registry 5** — U26 (cutover runbook and rehearsal) (P1, adversarial-codex, confidence 75)

  A person removed from a group in Registry 4 after the migration tool has read that group arrives in Registry 5 still a member, so imported clients apply the wrong login gate. The cutover stops client management and DynamoDB provisioning, but nothing stops changes to the people and groups being copied.

  Change: add a runbook step that closes Registry 4 to changes before the migration tool starts and keeps it closed until Registry 5 has provisioned and been verified.

### From 2026-11-20 implementation

- **Core hard delete bypasses the Admin client delete rule** -- U12, U23 (accepted for now by the maintainer, 2026-11-20)

  Registry 5.3.0 StandardController::delete() skips every rule when a posted form carries hard-delete=1, for any model, although core added the flag for Person records. A CO administrator who hand-builds that request on /servers/delete/<id> removes an Admin client and its OIDC client records while the clients stay live on OA4MP. The maintainer chose to accept this for now rather than patch core or add a plugin-side delete callback.

  Change: name the gap in the operator instructions (U23), and revisit with a core change (honor hard-delete only for People) when the menu-hook patch is next touched.
