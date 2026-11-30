# OIDC Client Plugin - End-User Manual (Registry 5)

This manual explains how to use the CILogon OA4MP OIDC Client plugin for
COmanage Registry 5 to create and manage OIDC clients registered with an
OA4MP OpenID Provider.

It is written for the people who use the plugin's web interface:

- **CO administrators**, who can do everything the plugin offers for the
  clients of their CO.
- **Delegated group members** (managers), whom an administrator has
  authorized to create and manage OIDC clients.
- **Per-client editors**, whom an administrator or manager has authorized to
  edit a single OIDC client.

You do not need to be an OpenID Connect expert to use this manual. Chapter 1
explains the concepts you need; later chapters walk through each task.

Setting up the plugin itself -- installing it, creating Admin clients, and
connecting them to DynamoDB -- is a CILogon operator's job and is described in
[the operator instructions](operator-install-registry5.md).

> **As of:** this manual describes the plugin's interface on COmanage Registry
> 5 (Registry PE), 2026. The edition for Registry 4.x has its own manual,
> `docs/oidc-client-plugin-manual.md`. The interface changes over time; if a
> screen does not match what you see, treat the running interface as
> authoritative and let the plugin maintainers know the manual has drifted.

## Contents

1. [Concepts](#1-concepts)
2. [Finding the plugin](#2-finding-the-plugin)
3. [Access control and delegation](#3-access-control-and-delegation)
4. [Managing clients](#4-managing-clients)
5. [Configuring scopes, callbacks, claims, and named configurations](#5-configuring-scopes-callbacks-claims-and-named-configurations)
6. [Tokens, authorization, and DynamoDB settings](#6-tokens-authorization-and-dynamodb-settings)

---

## 1. Concepts

This chapter defines the terms used throughout the manual. The plugin's
authoritative glossary is `CONCEPTS.md` at the root of the plugin's source
repository; the definitions here are a reader-friendly subset.

### OpenID Connect in one paragraph

OpenID Connect (OIDC) lets an application (a "client") ask an OpenID Provider
(here, an OA4MP server) to authenticate a user and return identity information
about them. The identity information is delivered as **claims** (for example,
a user's email address or group memberships) inside a token. This plugin is
where you register and configure those clients and decide which claims each
one receives.

### OIDC client

An **OIDC client** is a relying-party application registered with the OA4MP
server and managed through this plugin. Each OIDC client exists in two places
at once -- a record in the Registry and a representation on the OA4MP server
-- and the plugin keeps the two in step. Every OIDC client belongs to exactly
one Admin client.

### Admin client

An **Admin client** is a privileged OA4MP client whose credentials the plugin
uses to create and edit OIDC clients on the server. A CILogon operator sets it
up once for your CO. On the plugin's pages it appears as the **OAuth2 Server
and Issuer**, shown by its name, and on the add page as *name - issuer*. An
Admin client also holds the DynamoDB settings that its OIDC clients read
claims with, and the named configurations available to them.

### Public and confidential clients

When you create an OIDC client you choose whether it is **public** or
**confidential**:

- A **confidential client** can keep a secret. It authenticates to the OA4MP
  server with a client secret and can be configured to release custom claims.
- A **public client** cannot keep a secret (for example, a single-page app or
  a native mobile app). It uses no client secret and releases only the
  standard `sub` claim -- an opaque, stable identifier for the user. The
  OA4MP server accepts no custom configuration for a public client, so the
  plugin does not offer the Claims, Access Token, Authorization, or DynamoDB
  Configuration tabs for it, and it cannot use a named configuration.

### Claim

A **claim** is a piece of identity information the OA4MP server releases in a
token -- for example email, groups, or an identifier. In this plugin a claim
is configured per OIDC client as a mapping from a Registry value to an output
claim name. A claim can carry **constraints**, which restrict which values
qualify.

On Registry 5, claim values are read from a DynamoDB table that CILogon keeps
filled from the Registry. A change in the Registry reaches a login once it has
been written to that table.

### Scope

A **scope** is a named group of claims that a client may request at
authentication time (for example `openid`, `email`, or `profile`). Each OIDC
client is configured with the scopes it is allowed to request.

### Named configuration

A **named configuration** is a complete server configuration, prepared by a
CILogon operator for an Admin client, that an OIDC client can use in place of
its own scopes, claims, access token, and authorization settings. Most clients
never need one. Chapter 5 explains what changes when you apply one.

### The sync model

Because every OIDC client lives both in the Registry and on the OA4MP server,
the plugin checks that its stored copy of a client matches the server's copy
before it shows a client's settings for editing and before it applies an
edit. If the two have drifted apart -- for example, because the client was
changed on the server directly -- the plugin reports the client **out of
sync** and blocks the edit so your change cannot silently overwrite the
server's. Chapter 4 explains what to do when this happens.

---

## 2. Finding the plugin

The plugin's main page is the **OIDC Clients** list of your CO. How you reach
it depends on how CILogon's Registry is set up.

**When the Registry shows the plugin's menu links,** you find:

- **OIDC Clients** in the CO's main menu, if you are a platform administrator,
  an administrator of a CO that has an Admin client, a manager, or an editor
  of at least one client.
- **OIDC Clients** on the CO's **Configuration** page, if you are a platform
  or CO administrator.

**When it does not,** open the list by its address. Replace the host with
your Registry's and `<CO ID>` with your CO's number:

    https://registry.example.org/registry/oa4mp-client/oa4mp-oidc-clients?co_id=<CO ID>

Your CO's number is the `co_id` value in the address of any page of your CO
in the Registry, for example its dashboard. Bookmark the list once you have
it. Your CILogon contact can also give you the address.

Either way, the same permissions apply: a link appears only to the people the
page lets in, and opening the address without permission is refused.

---

## 3. Access control and delegation

This chapter explains who can do what in the plugin and how an administrator
grants others the ability to create and manage clients. Read it before
delegating anything.

### The three roles

The plugin recognizes three effective roles:

- **CO or platform administrator.** Can create, edit, delete, and manage every
  OIDC client in the CO. A CO administrator can also configure delegation. So
  can a platform administrator, unless the operator has set
  `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` and left them off that list. The
  plugin uses the Registry's own answer to who is an administrator.
- **Manager.** A member of a CO group that has been designated as an Admin
  client's *delegated management group*. A member of the management group of
  any Admin client in the CO is a manager for the whole CO. Managers can
  create new OIDC clients and manage the clients that do not have their own
  Editor group.
- **Editor.** A member of a CO group that has been designated as a specific
  OIDC client's *Editor group*. An editor can edit and manage that one
  client, but cannot create new clients.

Registry 5 has no group-membership role of its own, so the plugin works out
managers and editors itself:

- A person counts only while their person record in the CO is active (status
  Active or Grace Period).
- A group membership counts only while it is valid, including memberships
  through nested groups, and only within its validity dates.

### Who can do what

The table below summarizes each role's capabilities. Administrators have
every capability, except that the operator's allowlist can keep a platform
administrator from configuring delegation.

| Capability | CO / platform admin | Manager (delegated management group) | Editor (per-client Editor group) |
|---|---|---|---|
| Add a new OIDC client | Yes | Yes | No |
| Configure delegation | Yes (a platform admin only when the operator's allowlist, if set, names them) | No | No |
| Edit / delete / manage a client | Yes | Yes, unless the client has an Editor group | Yes, only when the client has an Editor group and they are in it |
| View the client list | Yes (every client) | Yes (the clients they manage) | Yes (the clients they can edit) |

Two subtleties are worth calling out:

- When an OIDC client has an **Editor group**, management of that client
  passes to its editors: a manager who is not in that group can no longer
  edit it. This lets an administrator hand a single client to a team without
  giving them the other clients.
- A **manager** manages every client that has *no* Editor group. Assign an
  Editor group to a client to narrow who can manage that particular client.

### Configuring delegated management (administrators)

Delegated management is set per Admin client, on the **Delegate Management**
page. Only an administrator can use it.

The page has no link on the OIDC Clients list. Open it by its address, where
`<Admin client ID>` is the number of your CO's Admin client (your CILogon
contact gives it to you; it is not the same as the CO's number):

    https://registry.example.org/registry/oa4mp-client/oa4mp-admin-clients/delegate/<Admin client ID>

1. In the **Delegated Management Group** dropdown, choose the CO group whose
   members should be able to create and manage OIDC clients. The field
   description reads "Group members allowed to manage OIDC clients for this
   OAuth2 Server and Issuer". The dropdown lists the CO's active groups.
2. To remove delegation, choose "-- Select Group (or leave for no delegation)
   --".
3. Select **Save**.

Members of the group you select become **managers**. Because this setting
lives on the Admin client -- not on individual OIDC clients -- a group you
chose keeps granting client creation until you change it here. If your CO has
more than one Admin client, each has its own Delegate Management page.

### Configuring per-client editors (administrators and managers)

To let a group edit one specific OIDC client without giving them the others,
set that client's Editor group.

1. From the **OIDC Clients** list, open the client.
2. Open the **Editors** tab.
3. In the **Editor Group** dropdown, choose the CO group whose members may
   edit this client. The field description reads "Group whose members may
   edit this OIDC client configuration. Default is CO admins and delegated
   client managers". An administrator can choose any active group of the CO;
   a manager or editor can choose only an active group they belong to.
4. Select **Save**.

Once a client has an Editor group, its editors gain edit and manage rights on
it, and managers who are not in that group lose those rights for that client.
To remove the Editor group, choose "-- Select Group (or leave for no group)
--" and select **Save**.

The Editor group is not part of what the OA4MP server holds, but saving it
still checks the client against the server first, so it is refused while the
client is out of sync.

### A current limitation: editors cannot add clients

An editor can edit and manage the client they are assigned to, but **cannot
create new OIDC clients**. Creating clients requires being a manager -- a
member of a delegated management group. Today, the only way to let someone
add clients is to add them to a delegated management group, which also makes
them a manager of every client that has no Editor group.

If you are an editor and need to add a client, ask an administrator to either
create the client for you (and assign you as its editor) or add you to a
delegated management group.

### Groups in use cannot be deleted

While a group is a delegated management group, an Editor group, or an
Authorized User Group (Chapter 6), the Registry refuses to delete it and names
each use: "This group cannot be deleted while it is in use: ...". Choose a
different group in each place it is used first.

---

## 4. Managing clients

This chapter covers the day-to-day work of creating, editing, and deleting
OIDC clients.

### Viewing OIDC clients

The **OIDC Clients** list is the plugin's main page. It lists the clients of
the CO that you may open. Each row shows:

- **Name** -- the client's display name; links to the client.
- **Client ID** -- the client's identifier on the OA4MP server.
- **OAuth2 Server and Issuer** -- the name of the Admin client it belongs to.
- **Public Client** -- **Public** or **Confidential**.

The list carries the actions you have permission to use: **Add a New OIDC
Client** at the top, and actions such as **Edit** and **Delete** for each
client.

### Creating an OIDC client

1. From the **OIDC Clients** list, select **Add a New OIDC Client**.
2. Fill in the form:
   - **OAuth2 Server and Issuer** -- the Admin client, shown as *name -
     issuer*. Only Admin clients that are fully set up are offered. It
     *cannot be changed after the client is created*, so choose carefully.
   - **Name** -- required; displayed to end users on the Identity Provider
     selection page.
   - **Home URL** -- required; used as the hyperlink for the client's name on
     the Identity Provider selection page.
   - **Contact Email Address** -- required; used for operational notices
     about the client. It starts filled in with an email address from your
     own record in the CO, when you have one.
   - **Public Client** -- leave unchecked for a confidential client (the
     common case). Check it only for a public client, which has no client
     secret and may use only the `openid` scope. **This choice cannot be
     changed after the client is created.**
   - **Refresh Token Lifetime** -- optional; the lifetime of refresh tokens
     in seconds, at most 31536000 (one year). Leave it blank for no refresh
     tokens. You can change it later on the Refresh Token tab.
3. Select **Save**.

If no Admin client is set up for your CO yet, the plugin says "No OAuth2
server is configured for this CO yet, so no OIDC client can be added". Ask
your CILogon contact.

The plugin creates the client on the OA4MP server and shows the **New OIDC
Client** page:

- The **Client ID**, with a **Copy** button.
- For a **confidential** client, the **Client Secret**, with a **Copy**
  button and a warning: "You MUST permanently record the client secret before
  continuing. The CILogon servers do not store the client secret, and it is
  not shown again." Record it now -- it cannot be retrieved later.
- For a **public** client, a note that it has no client secret.

Select **Continue** to open the new client. A new client starts with:

- the `openid` scope only;
- for a confidential client, **Require Active Status** on (Chapter 6);
- a copy of its Admin client's DynamoDB settings, which it reads claims with;
- no callbacks and no claims.

Next, choose its scopes on the **Scopes** tab and add its callback URLs
(Chapter 5).

If the server refuses to create the client, the plugin says "OAuth2 server is
unwilling to create new OIDC client. Please check your settings." and shows
the form again.

### The client's tabs

Opening a client shows its settings and a row of tabs. The first tab holds
the client's own settings; the others are:

| Tab | What it holds | Shown for |
|---|---|---|
| **Scopes** | The scopes the client may request | Every client without a named configuration |
| **Callbacks** | The client's callback URLs | Every client |
| **Claims** | The custom claims the client releases | Confidential clients without a named configuration |
| **Refresh Token** | The refresh token lifetime | Every client |
| **Access Token** | Whether access tokens are JWTs | Confidential clients without a named configuration |
| **Authorization** | Who may log in to the client | Confidential clients without a named configuration |
| **DynamoDB Configuration** | Where the client's claims are read from | Confidential clients without a named configuration |
| **Editors** | The client's Editor group | Every client |

A confidential client also has a **Named Configuration** action at the top of
its page (Chapter 5).

### Editing an OIDC client

Open the client from the list. The first tab shows:

- **Name**, **Home URL**, and **Contact Email Address**, which you can change.
- **Client ID**, which cannot be changed.
- **Public Client**, which cannot be changed -- a client's type is fixed at
  creation.

Select **Save** to apply your changes. The plugin sends them to the OA4MP
server first and saves them in the Registry only after the server accepts
them.

### Deleting an OIDC client

Select the client's **Delete** action and confirm. The plugin deletes the
client from the OA4MP server first and then removes it from the Registry. If
the server refuses, the client stays and the plugin says "Unable to delete
OIDC client".

Deleting works even when a client is out of sync.

### When a client is "out of sync"

Before it shows a client's settings for editing, and again before it applies
an edit, the plugin checks that its stored copy of the client still matches
the OA4MP server's copy (see "The sync model" in Chapter 1). If the client
was changed directly on the server -- outside the Registry -- the two no
longer match, and the plugin returns you to the OIDC Clients list with:

> This client has been modified outside of the Registry. Please email
> help@cilogon.org for assistance.

This is a safety stop, not data loss: your change was not applied and the
server's copy is untouched. Contact CILogon support to reconcile the two
copies before editing the client again.

If the plugin cannot reach the server to check, it says "The Registry could
not verify this client with the OAuth2 server. Please try again, and email
help@cilogon.org if the problem persists."

Rarely, the server accepts a change but the Registry then fails to save it.
The plugin says so on the page, explains which copy holds what, and blocks
further changes to that client until the two agree. Follow the message, or
contact CILogon support.

---

## 5. Configuring scopes, callbacks, claims, and named configurations

### Scopes

Scopes are the groups of claims a client is allowed to request. Open the
**Scopes** tab. The **Scopes** list offers:

- **openid** -- always included.
- **profile**, **email**, **org.cilogon.userinfo** -- select the ones this
  client may request.

Select **Save**. If the client has no callback yet, the plugin takes you
straight to adding one.

A client that already had the older `edu.uiuc.ncsa.myproxy.getcert` scope
keeps it; the page does not offer it and saving does not remove it.

**Public clients** may use only the `openid` scope. Their Scopes tab says
"Public clients may only use the openid scope" and has no Save button.

### Callbacks

The **Callbacks** tab lists the client's callback (redirect) URLs. Select
**Add a New Callback** to add one, or a URL in the list to edit it, and use
the **Delete** action to remove one. Each callback is a single **URL**; the
form notes that "The OIDC protocol redirect_uri parameter must exactly match
the callback URL". Add one callback per URL the client will redirect to.

The plugin refuses:

- a URL the client already has;
- wildcards;
- an unsupported scheme;
- a private-use URI scheme without a valid domain;
- any URN other than the deprecated OAuth 2.0 "out of band" one.

### Claims

The **Claims** tab lists the custom claims a client releases, by **Name** and
**Source**. Each name links to the claim's editor.

To add a claim, select **Add a New Claim**, then fill in the form:

1. **Name** -- required; the name of the claim as it will be asserted in the
   token. If you enter the name of a standard claim (such as `email` or
   `name`), the form warns "Be aware this name overrides a standard claim".
   One name is reserved for each client, `cilogon_` followed by the DynamoDB
   key claim (usually `cilogon_sub`); the form says so if you enter it.
2. **Source** -- required; the Registry value the claim comes from:

   | Source | Field choices | Constraints |
   |---|---|---|
   | Email Address | Email address | **Type** (an email type of your CO, or "Use all types"); **Verified** (only verified addresses) |
   | Groups | Group memberships | **Ownership** (include ownership information as a JSON map) |
   | Identifier | Identifier | **Type** (an identifier type of your CO, or "Use all types") |
   | Name | Use all fields, Given, Middle, Family | **Type** (a name type of your CO, or "Use all types"); **Primary** (only the primary name) |
   | Role | Use all fields, Affiliation, COU, Title, O, OU | **Active Status** (only active roles) |
   | SSH Key | Use all fields, Key, Comment, Key Type | **Type** (an SSH key type, or "Use all types") |
   | Terms & Conditions | Use all fields | none |

   **SSH Key** is offered only when the Registry's SshKeyAuthenticator plugin
   is active.

3. **Field** -- which part of the source value to use.
4. Depending on the source, the form also shows:
   - **Selector** -- "First value found" or "All values found";
   - **Multiple Value Format** -- "JSON Array" or "Delimited String";
   - **String Delimiter Character** -- for a delimited string;
   - **Format** -- "JSON string" or "JSON number" (Identifier claims only).

   Some sources fix one of these; for example, a Groups claim always uses all
   values found.

Select **Save**.

A claim whose source this Registry no longer offers stays in the list, marked
"(not available in this Registry)". You can delete it, but not save it again
with that source.

The Claims tab is not shown for a public client or while a named
configuration is applied. If the client has no DynamoDB settings to read
claims with, the tab says so and offers no claim; ask your CILogon contact.

### Named configurations

A **named configuration** is a server configuration that a CILogon operator
prepares for an Admin client. A confidential client can use one in place of
its own scopes, claims, access token, and authorization settings. Most
clients never need one.

To choose one, open the client and select **Named Configuration** at the top
of its page. The page lists **No Named Configuration** and each named
configuration of the client's Admin client, with its description. If there
are none, it says "No Named Configurations Available". Choose one and select
**Save**. Nothing changes until you select **Confirm** on the next page;
**Cancel** leaves the client as it was.

**Applying a named configuration** asks you to confirm "Apply Named
Configuration ..." and lists what will be deleted:

- the client's own scopes, claims, authorization settings, access token
  setting, and DynamoDB settings are **deleted**;
- the client's Require Active Status and Authorized User Group stop being
  enforced -- if they are still needed, the named configuration's own script
  must enforce them;
- a client that gets JWT access tokens stops getting them unless the named
  configuration provides them.

While it is applied, the Scopes, Claims, Access Token, Authorization, and
DynamoDB Configuration tabs are not shown, and their pages refuse the client.

**Removing a named configuration** (choosing **No Named Configuration**)
asks you to confirm "Remove Named Configuration ...". The client then starts
over the way a newly created client does: the `openid` scope only, Require
Active Status on, and no JWT access tokens. Review its tabs afterwards and set
them up again.

A public client has no Named Configuration action.

When an operator changes a named configuration, clients that use it are not
updated until each is saved again. Your CILogon contact will tell you if that
is needed.

---

## 6. Tokens, authorization, and DynamoDB settings

### Refresh Token

The **Refresh Token** tab sets the **Token Lifetime** -- the lifetime of
refresh tokens in seconds, at most 31536000 (one year). Zero issues no
refresh tokens. Enter a value and select **Save**. The tab applies to public
clients too.

### Access Token

The **Access Token** tab has one setting, **JWT Format** -- whether access
tokens for this client are issued in JWT format. Check or clear it and select
**Save**. The tab is not shown for a public client.

### Authorization

The **Authorization** tab controls *who may use* the client -- as distinct
from the **Editors** tab (Chapter 3), which controls who may *edit its
configuration*. The tab is not shown for a public client. It has these
settings:

- **Authorized User Group** -- a CO group whose members may access this
  client. Leave it at "-- Select Group (or leave for no group) --" to place no
  group restriction on use. The dropdown lists the CO's active groups.
- **Group authorization Redirect URL** -- where to send users who are not
  members of that group. If blank, the client receives a standard protocol
  error message. It is cleared when you save with no group chosen.
- **Require Active Status** -- when checked, a user's record must have active
  status to access the client. A new confidential client is created with it
  checked.
- **Active Status Redirect URL** -- where to send users who do not have
  active status. If blank, the client receives a standard protocol error
  message. It is cleared when you save with Require Active Status off.
- **No Record Redirect URL** -- used only when an Authorized User Group is set
  or Require Active Status is checked. It is where to send users the Registry
  holds no record for. That includes more people than those who never
  enrolled: people who are invited or whose enrollment is pending, confirmed,
  or unconfirmed; people whose petition was denied or declined; people marked
  duplicate or deleted; and members who log in with an identity not linked to
  their CO person record. Choose a page that suits all of them, such as one
  explaining how to get access. If blank, these users get the other redirects
  or a standard protocol error message.

When a user is refused, the checks run in this order:

1. A user with no record goes to the No Record Redirect URL, if one is set.
2. A user who is not active is refused next. They go to the Active Status
   Redirect URL. If that is blank and the user is also outside the authorized
   group, they go to the Group authorization Redirect URL instead. With
   neither, the client receives a standard protocol error message.
3. An active user outside the authorized group goes to the Group
   authorization Redirect URL, or the client receives a standard protocol
   error message.

Select **Save** to apply the authorization policy.

These checks use the records CILogon keeps in DynamoDB, so a change to a
person's status or group memberships takes effect once it has been written
there.

### DynamoDB Configuration

The **DynamoDB Configuration** tab says where the client's claims are read
from. Most clients never need to change it.

- Normally the tab says the client "reads its claims with its OA4MP Admin
  Client's DynamoDB Default Configuration, which is not shown here".
- Saving the form gives the client **its own** DynamoDB settings instead:
  **DynamoDB Table Region**, **DynamoDB Table Name**, **AWS Access Key ID**,
  **AWS Secret Access Key**, **Partition Key Attribute Name**, **Partition Key
  Value Template**, **Authenticated User Search Claim**, and optionally **Sort
  Key Attribute Name** and **Sort Key Value Template**. The stored secret key
  is never shown; leave it blank to keep it.
- A client with its own settings has a **Use the Default Configuration**
  action, which deletes its own settings after you confirm.

Change these settings only when CILogon asks you to. The tab is not shown for
a public client or while a named configuration is applied.
