# Concepts

Shared domain vocabulary for this project — entities, named processes, and status concepts with project-specific meaning. Seeded with core domain vocabulary, then accretes as ce-compound and ce-compound-refresh process learnings; direct edits are fine. Glossary only, not a spec or catch-all.

## Clients

### OIDC client
A relying-party application registered with the OA4MP authorization server and managed through this plugin. Each OIDC client exists in two places at once — a row in the plugin's database and a representation on the OA4MP server — and the plugin keeps the two in step. Every OIDC client is owned by exactly one Admin client.

### Admin client
A privileged OA4MP client whose credentials the plugin uses to create and edit OIDC clients on the server. An Admin client also holds the Default configurations (LDAP and DynamoDB) that its OIDC clients inherit, and the set of Named configurations and scopes available to them.

### Public client
An OIDC client that authenticates with no client secret. A public client releases
only the standard subject claim: it may carry no cfg, no configurable Claims, and
no claim-source configuration, because the authorization server rejects a custom
configuration on one. Its opposite, a **confidential client**, holds a secret and
may carry all of these.

### Callback
A redirect URI registered on an OIDC client, to which the authorization server
returns the user after authentication. An OIDC client carries a list of them.
*Avoid:* callback URL (use Callback for the registered entry).

### Require Active Status
An OIDC client authorization setting under which the OA4MP server refuses a user whose CO Person record is not active. It is in force only when saved: a client with no saved setting does not require Active Status, whatever a form might suggest. New confidential OIDC clients are created with it on; public clients cannot carry it, because OA4MP accepts no custom configuration on them; clients created before that default keep whatever setting they had.

### Authorized User Group
An OIDC client authorization setting naming one CO Group whose members alone may complete login; the OA4MP server refuses anyone the Registry does not record as a member of that group. Like Require Active Status it can carry a redirect URL for refused users, and it applies only to confidential clients.

When both settings are on, active status is checked first, so a user who is neither active nor a member is refused as not active. The group is matched by its identifier, which must compare equal whether the client's cfg and the Registry's membership record express it as text or as a number.

## Configuration

### cfg
The OA4MP server's JSON configuration object for an OIDC client, describing how identity tokens and claims are produced — which QDL script to load, the phases at which it runs, and the arguments passed to it. The plugin marshals its own data model into a cfg when sending a client to the server, and compares the server's cfg against a freshly marshalled one to detect drift. A cfg is permitted only on confidential clients; OA4MP rejects a custom configuration on a public client, so the plugin must not marshal one for a public OIDC client.

### cfg format
One of the several shapes a cfg may take, distinguished by how it nests the QDL
script and its arguments. Several coexist in the wild — a current shape and
older ones kept working for clients registered under them — so the plugin
detects the format by trying each in turn and using the first that yields a
result. A cfg is never rejected for being in an older format; failing to
recognize one is a bug, not a policy.

### QDL
The scripting language the OA4MP server executes to compute identity-token claims. A client's cfg names a QDL script to load, the execution phases at which it runs (e.g. post-auth, post-token), and the arguments passed to it, including the claim source connection settings.

### Named configuration
A reusable, stored cfg that an OIDC client can reference by id instead of carrying its own inline configuration. When a client uses a Named configuration, the plugin emits that stored JSON rather than building the cfg from the client's own associations. A Named configuration replaces the client's own scopes, Claims, authorization settings (Require Active Status and Authorized User Group) and access token settings: applying one, after a confirmation, deletes them along with the client's own LDAP and DynamoDB configurations, and while it is applied the Scopes, Claims, Access Tokens and Authorization tabs are hidden and the client's own gates are not enforced. Removing it, also after a confirmation, resets the client to new-client defaults rather than reviving anything. Public clients cannot use one.

### Default configuration
A claim-source configuration (LDAP or DynamoDB connection settings) attached to an Admin client and inherited by the OIDC clients it manages. A per-client configuration overrides it; when a client has no per-client row, the Default configuration applies.
*Avoid:* DefaultDynamoConfig, DefaultLdapConfig (these are the model names, not the concept).

### Marshalling
Building the authorization server's representation of an OIDC client from the
plugin's own data model, to be sent when creating or editing the client. All
outbound traffic passes through a single marshalling step, which makes it the
place to enforce any rule the server imposes on what a client of a given type
may carry.

### Unmarshalling
The inverse of Marshalling: translating the server's stored representation of a
client back into the plugin's data model shape, so the two can be compared. It
is read-only — unmarshalling never writes — and must produce the same shape
Marshalling produces, or Sync verification reports False drift.

## Claims

### Claim
A piece of identity information the OA4MP server releases in a token (for example email, groups, or ORCID), configured per OIDC client as a mapping from a Registry value to an output claim name. A Claim carries zero or more Claim constraints.

### DynamoDB record
The copy of one CO Person (identifiers, names, email addresses, roles, group memberships and status) that a provisioner keeps in the CO's DynamoDB table, and that the OA4MP server reads at login to build **Claims** and to decide **Require Active Status** and **Authorized User Group**.

Logins see the record, not the Registry. A record left behind after its person is deleted keeps releasing Claims and passing both checks, so every kind of person delete must remove it, and only one Registry may write a given table at a time.

### Search attribute
The deprecated predecessor of a Claim — an LDAP search-attribute definition that the plugin migrates into a Claim when the client's edit page loads, recording a back-pointer from the search attribute to the Claim it produced so the migration is not repeated.

### Claim constraint
A condition attached to a Claim that restricts when or how its value is emitted (for example a type filter or a value pattern). Both its field and its value must be present; a constraint missing either is dropped rather than sent to the server.

Where a claim source offers an explicit "any type" choice, that choice is stored
as an empty value but must be sent to the server as an explicit "all" literal.
Both the writer and the comparator must apply that normalization identically, or
the claim fails validation on write and reports False drift on compare.

### Orphan claim
A Claim row left with no Search attribute pointing at it, produced when Claim migration persisted the Claim but failed before writing the back-pointer. It surfaces as a plugin-versus-server claim-count mismatch during Sync verification.

On a later migration pass, a Search attribute that would produce a Claim identical
to an existing orphan adopts that orphan and writes the missing back-pointer
instead of inserting a duplicate. Adoption requires an exact match on the identity
fields and the full constraint set, and is refused when more than one orphan
matches; anything left unadopted needs operator cleanup.

### Claim migration
The one-way conversion of a deprecated Search attribute into a Claim, run when a
client's edit page loads. The Claim and its back-pointer must be written
together: if the Claim persists and the back-pointer does not, migration repeats
on the next page load and leaves an Orphan claim behind each time.

### Wired-but-stale claim
A Claim that is correctly pointed at by its Search attribute — so migration will
never revisit it — but whose persisted constraint shape no longer matches what
the current code would build for it. Distinct from an Orphan claim, which is
unreferenced: this one is properly wired and therefore invisible to the
migration path, and only surfaces as Drift or as a claim the server never
receives.

### Effective filter
A Claim constraint value computed from live configuration rather than copied from
a fixed setting — for example, a value restricted to the set of identifier types
a CO actually offers. An empty effective filter means the claim is suppressed
entirely rather than emitted with an empty constraint, so the plugin deliberately
expects one fewer claim than a naive count would predict.

## Synchronization

### Sync verification
The check that the plugin's stored representation of an OIDC client matches the OA4MP server's current representation before an edit is applied. On a mismatch the client is reported "out of sync" and the edit is blocked, so that changes made to the client outside the plugin are not silently overwritten. Reliable verification requires that the value the plugin sends (Marshalling) and the value it compares against are derived the same way.

Because the writing path and the comparing path are separate code, any rule that
shapes a value must be applied identically by both. Where the two must agree,
sharing one implementation is preferred to maintaining mirrored copies, since
mirrored copies drift silently and the failure surfaces only as False drift.

The plugin side of the comparison is the client as stored, not data on its way
to being stored. A setting kept in its own stored record, such as the client's
authorization settings, is counted as present on the plugin side only when
that record exists, so a client that has not been saved yet -- such as one in
the middle of being created -- reads as having none of them, and comparing it
reports False drift.

### Drift
A real difference between the plugin's stored representation of an OIDC client
and the server's. **False drift** is the failure mode where the two sides agree
in substance but the comparison reports a difference anyway, because the values
were derived differently. False drift is worse than it looks: it blocks edits on
correct data, and it trains operators to distrust the check.

### Server-only client
An OIDC client that exists on the OA4MP server but has no record in the Registry, left behind when the server created the client and the Registry then failed to save it. It is never compared by Sync verification, so it blocks nothing, but it cannot be seen, edited, or deleted from the plugin, and its client ID and any secret were never shown to anyone.

## Workflow and verification

### Landing record
The durable identifier for where a change actually merged: the pull request on
the canonical repository, cited qualified by repository because a bare number
is ambiguous across forks. Anything that records where a change landed -- a
learning, a plan, a commit message -- cites that one. Until the merge happens
there is no landing record; name the branch and say the merge is pending
instead.

### Fork pull request
Before the machine account, a pull request opened against the developer's own
fork, used to read a change and confirm its checks. Each one was closed
unmerged and is never the Landing record; its counterpart on the canonical
repository, the **upstream pull request**, carries a different number. Work
now goes from the machine account's fork straight to one upstream pull
request, so no new fork pull requests are opened.

### Hermetic tier
The automated test tier that runs with no credentials and no network access to
any real server, standing up its own database and a stubbed authorization
server. It gates every pull request, so it must stay runnable by anyone.

### Live-server tier
The separate, non-gating test tier that exercises a real authorization server
with a dedicated test credential. It cannot run in the Hermetic tier's
conditions and is not run casually. Its credential is available only on the
canonical repository's main branch, so a live-server test runs for the first
time after the change adding it has merged, unless a developer runs the tier
locally first.

### Test discovery
The step that decides which automated tests exist, before any of them runs:
scanning the test tree for case files and enumerating each case's test methods.
Everything the runner reports afterwards — its exit status, its all-passed
sentinel, its counts — describes only what discovery handed it, and none of it
can speak to what discovery missed.

Discovery fails by subtraction. A case file or a test method that stops matching
what the scan looks for is not reported as missing; it is simply absent, so the
run that follows is smaller and no error is raised anywhere. The only signal
that scales with what discovery found, rather than with how the run ended, is
the count of tests actually run — which is why a floor under that count is the
check that catches a shrinking suite. A suite that silently loses tests and
still reports green is a **Silent pass**.

### Silent pass
A check that reports success while verifying nothing, or far less than it
appears to — a green gate guarding an empty rule set, a scan whose configuration
disarmed it, a test asserting on data it never loaded, a suite that ran a
fraction of its tests and reported the fraction as a pass. Distinct from an
ordinary false negative in that the check is not merely wrong but structurally
incapable of failing, so it reports success forever. Any gate whose disarmed
state is indistinguishable from its passing state needs a test asserting the
gate itself is armed.

A single test is a check too, so it has its own disarmed states: data that
exercises no branch, a fixture built by the same machinery the test is meant to
survive, an assertion loose enough to admit the defect. Whether the check is a
merge gate or one test method, its passing output is the same either way, so
neither a green run nor the check's own text establishes that it could ever
fail.

Guarding the empty case does not guard the partial case. A check that refuses to
report success when it verified *nothing* still reports success when it verified
half, because zero is the one shortfall most tools notice for free and every
other shortfall is shaped exactly like success. Closing the empty case is
therefore evidence that the partial case is still open, not that it is shut.

### Verified red
The discipline of confirming a new regression test fails against the pre-fix
behavior before shipping it. A test that has never been observed to fail is a
Silent pass waiting to happen.

A gate is subject to the same discipline, in both directions: show it goes red
when the thing it watches is broken, and show that the gate it replaces or
supplements would have stayed green on that same input. Without the second half
the new gate has not been shown to add anything.

The proof and a careful reading catch different failures, so neither substitutes
for the other. Executing the test against the broken behavior is the only thing
that exposes a test whose data or setup means it could not fail — its assertions
read as correct, because they are. Reading the assertions is the only thing that
exposes a test that would pass a wrong implementation nobody has written yet,
because the proof only ever runs against the one wrong implementation that
actually existed. A structural check that locks a shape across many call sites
depends on the second kind of scrutiny more than on the first.

## Registry 5 port

### Workbench
The local COmanage Registry 5 service used to build and check the Registry 5
edition of the plugin: an image built from CILogon's Registry branch, its own
database, the plugin loaded from the working copy, and a browser an agent can
drive. It has two logins, CILogon for the maintainer and a local test login
for agents; the test login exists only in the Workbench's local configuration.

### Parity check
The comparison that defines what "ported" means: for a shared set of client
settings, what the Registry 5 plugin would send to the OA4MP server must equal
what the Registry 4 plugin sends. Parity is judged toward the server, not on
screen, so pages may differ between the two plugins while the check passes.

### Catch-up pass
The periodic step that brings the Registry 5 plugin level with the Registry 4
plugin, which keeps changing. Each change merged to the Registry 4 line since
the last pass is recorded as ported, not applicable to Registry 5, or pending.
A pass is complete when nothing is pending.
