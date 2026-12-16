# Oa4mpClient on Registry 5 - Operator Instructions

These instructions are for a CILogon operator who installs the Oa4mpClient
plugin in a COmanage Registry 5 deployment, sets up an Admin client for a CO,
and keeps the deployment safe to run. The people who then create and manage
OIDC clients use
[the Registry 5 user manual](oidc-client-plugin-manual-registry5.md).

To move an existing Registry 4 deployment, with its clients, to Registry 5,
follow [the cutover runbook](runbooks/registry5-cutover.md) instead of
setting up Admin clients by hand.

All host names, identifiers and keys below are placeholders. Replace
`registry.example.org` with the deployment's host, and `<CO ID>` and
`<Admin client ID>` with the numbers shown in the Registry's own addresses.

## Contents

1. [Before you start](#1-before-you-start)
2. [Install and activate the plugin](#2-install-and-activate-the-plugin)
3. [Environment variables](#3-environment-variables)
4. [Set up an Admin client](#4-set-up-an-admin-client)
5. [How people reach the plugin](#5-how-people-reach-the-plugin)
6. [Rules that keep OA4MP and DynamoDB safe](#6-rules-that-keep-oa4mp-and-dynamodb-safe)

---

## 1. Before you start

You need:

- A COmanage Registry 5 deployment, version 5.3.0 or later, built from
  CILogon's `cilogon-develop` branch of the Registry
  (https://github.com/cilogon/registry). The commit the plugin is developed
  and tested against is in `workbench/registry.pin`.
- Platform administrator access to that Registry, and shell access to its
  container.
- For each Admin client: the OA4MP server URL, the issuer, and an Admin
  client ID and secret issued by the OA4MP server. Use an Admin client that
  no other Registry uses (see section 6).
- For each Admin client: read access to the DynamoDB table that holds the
  CO's records -- region, table name, and an AWS access key ID and secret
  access key.
- The DynamoProvisioner plugin, `registry-5` branch, writing that CO's
  people and groups to the same table. Claims, Require Active Status and
  Authorized User Groups all read what DynamoProvisioner writes.

## 2. Install and activate the plugin

1. Put the plugin in the Registry's `local/plugins/Oa4mpClient` directory.
   In the standard Registry container that is
   `/srv/comanage-registry/local/plugins/Oa4mpClient`. The directory name
   must be `Oa4mpClient`.

2. Activate it as a platform administrator, either from the Registry's
   **Plugins** page (in the COmanage CO's configuration) or from a shell in
   the Registry container:

   ```bash
   cd /srv/comanage-registry/app
   ./bin/cake plugin --action activate --plugin Oa4mpClient
   ```

   The command prints a line confirming the action. Activation creates the
   plugin's tables; running it again on an active plugin changes nothing.

3. Set the environment variables in section 3 and restart the Registry
   container so it picks them up.

Deactivating the plugin later hides its pages but keeps its tables and
records, and deletes nothing on the OA4MP server.

## 3. Environment variables

The plugin reads two environment variables. Set them in the Registry
container's environment, for example in the env file the container is started
with, and restart the container after changing them.

| Variable | Meaning | When unset or empty |
|---|---|---|
| `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` | A comma-separated list of the login identifiers of the platform administrators who may configure Admin clients, delegate them, and manage named configurations. | Every platform administrator may. |
| `COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT` | The claims QDL path offered on the Admin client page while none is stored, and used for an Admin client that has no path stored. | No default is offered. |

Example values:

```bash
COMANAGE_REGISTRY_OA4MP_ADMIN_USERS=https://idp.example.org/users/0000001,admin1@example.org
COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT=COmanageRegistry/default/dynamodb_claims.qdl
```

Notes on the allowlist:

- Each entry must equal a login identifier exactly, as the Registry sees it
  at login. Entries are not trimmed and case is not folded, so do not put
  spaces after the commas.
- It applies only to platform administrators. CO administrators may always
  delegate their own CO's Admin clients (section 4, step 6), and the OIDC
  client pages are not affected by it.
- A platform administrator who is not on the list does not see the **OA4MP
  Admin Clients** link and is refused on the Admin client pages, including
  the page the Registry opens right after a Server of the Admin client type
  is added. Set the list before you create Admin clients, and create them as
  someone on it.

## 4. Set up an Admin client

An Admin client is a Server of type `Oa4mpClient.Oa4mpAdminClients` in a CO.
Do these steps as a platform administrator on the allowlist.

1. **Create the Server.** Open the CO, then its **Configuration** page, then
   **Servers**, or go to

       https://registry.example.org/registry/servers?co_id=<CO ID>

   Select **Add a New Server** and set:

   - **Description** -- the Admin client's name. People see it as the
     **OAuth2 Server and Issuer** of their clients, and on the add page as
     *description - issuer*, so choose something they will recognize.
   - **Status** -- Active.
   - **Plugin** -- `Oa4mpClient.Oa4mpAdminClients`.

   Select **Save**. The Registry creates the Admin client and opens its
   settings on the **Configure Plugin** tab. The address of that page,
   `.../oa4mp-client/oa4mp-admin-clients/edit/<Admin client ID>`, gives the
   Admin client ID you need in step 6. It is not the Server's ID.

2. **Enter the Admin client's settings** on the **Configure Plugin** tab.
   Every field is required:

   | Field | What to enter |
   |---|---|
   | **Contact Email Address** | An address for operational notices about clients, for example `oidc-ops@example.org`. |
   | **Server URL** | The OA4MP client management endpoint, for example `https://oa4mp.example.org/oauth2/oidc-cm`. |
   | **Issuer** | The OAuth2 issuer, for example `https://oa4mp.example.org`. |
   | **Admin ID** | The Admin client ID issued by the OA4MP server. |
   | **Secret** | The Admin client secret. It is never shown again; leave it blank on later edits to keep it. |
   | **Claims QDL Path** | The QDL script OA4MP runs to resolve claims, for example `COmanageRegistry/default/dynamodb_claims.qdl`. Pre-filled from `COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT` when that is set. |

   Select **Save**. The page then says "This OA4MP Admin Client is
   configured and is offered when an OIDC client is added". Until the Server
   URL, Admin ID and Secret are all set it says it is not configured, and it
   is not offered on the OIDC client add page.

3. **Add the DynamoDB Default Configuration.** Open the **DynamoDB Default
   Configurations** tab and select **Add a New DynamoDB Default
   Configuration**. Set:

   | Field | What to enter |
   |---|---|
   | **DynamoDB Table Region** | The table's AWS region, chosen from the list. |
   | **DynamoDB Table Name** | The table DynamoProvisioner writes the CO's records to. |
   | **AWS Access Key ID** | A key with read access to that table. |
   | **AWS Secret Access Key** | Its secret. Never shown again; leave blank on later edits to keep it. |
   | **Partition Key Attribute Name** | Offered as `PartitionKey`. |
   | **Partition Key Value Template** | Offered as `identifier#oidcsub#%%CLAIM_VALUE%%`. |
   | **Partition Key Claim** | Offered as `sub`. |
   | **Sort Key Attribute Name** | Optional. |
   | **Sort Key Value Template** | Optional. |

   The offered values match what DynamoProvisioner writes by default; change
   them only if the table is laid out differently. Select **Save**.

   Add the Default Configuration before anyone adds an OIDC client. Every new
   client starts with a copy of it, and the Claims tab offers no claim to a
   client that has none. A later change to the Default, such as a rotated AWS
   key, reaches a client that still uses it the next time someone saves that
   client's own settings (its first tab).

4. **Named configurations (optional).** The **Named Configurations** tab
   lists the Admin client's named configurations. Select **Add a New Named
   Configuration** to add one, with a **Configuration Name**, a
   **Description**, the full OA4MP `cfg` JSON in **Configuration** (see
   `cfg_format.md`), the **Scopes** it requires, and any **Additional
   Scopes**, one per line. Editing a named configuration does not update the
   clients that use it; each must be saved again. A named configuration in
   use by a client cannot be deleted.

5. **Check the Admin client** on the **OA4MP Admin Clients** list
   (section 5): its row shows the CO, Server URL, Issuer, and **Configured:
   Yes**.

6. **Delegate management (optional).** To let a group of the CO create and
   manage OIDC clients, select **Delegate Management** at the top of the
   Admin client's page, choose the group in **Delegated Management Group**,
   and select **Save**. CO administrators may do this themselves at

       https://registry.example.org/registry/oa4mp-client/oa4mp-admin-clients/delegate/<Admin client ID>

   That page has no menu link, so give this address to the CO's
   administrators.

To test the setup, a CO administrator adds a confidential client from the
OIDC Clients list and gets a Client ID and secret back.

**Deleting an Admin client.** Use **Delete** on the Admin client's own page.
It is refused while the Admin client still has OIDC clients ("This OA4MP
Admin Client still manages ... OIDC clients. Delete them first"), so delete
its clients from the OIDC Clients list first; that deletes them on OA4MP too.
The Registry's Servers page refuses to delete an Admin client's Server ("An
OA4MP Admin Client is deleted from its own page, not from the Servers page").

**Cloning a CO.** The Registry's CO cloning never copies an Admin client: the
clone of its Server is refused, so no plugin record reaches the new CO. Set
up a new Admin client in the new CO instead.

## 5. How people reach the plugin

### With the core menu hook

CILogon's Registry core can carry a local commit on `cilogon-develop` that
adds an optional plugin menu hook: core asks each active plugin, through an
optional `registryMenuItems()` method on its plugin class, for menu links and
for whether the current person may see each one. Stock Registry 5.3.0 has no
such hook. Whether a given deployment's image carries it depends on how the
image was built; check the image's Registry commit.

With the hook, the plugin offers:

| Link | Where | Who sees it |
|---|---|---|
| **OIDC Clients** | The CO's main menu | Platform administrators in every CO; CO administrators of a CO that has an Admin client; managers; editors of at least one client |
| **OIDC Clients** | The CO's **Configuration** page | Platform and CO administrators |
| **OA4MP Admin Clients** | The **Platform-Wide Configuration** panel of the COmanage CO's configuration | Platform administrators allowed by `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` |

A link appears only to people its page lets in.

### Without the menu hook

Without the hook the plugin's pages work the same, but no menu shows a link
to them. People reach them by address:

- **OIDC Clients** of a CO, the page every role lands on:

      https://registry.example.org/registry/oa4mp-client/oa4mp-oidc-clients?co_id=<CO ID>

- **OA4MP Admin Clients**, across every CO, for allowed platform
  administrators:

      https://registry.example.org/registry/oa4mp-client/oa4mp-admin-clients

  An Admin client's settings can also be reached from the CO's **Servers**
  page: open the Server and its **Configure Plugin** tab.

Give each CO's administrators the OIDC Clients address for their CO, and
the Delegate Management address from section 4 in either case.

## 6. Rules that keep OA4MP and DynamoDB safe

### One writing Registry per DynamoDB table

A DynamoDB table has exactly one Registry writing to it at a time. Two
Registries writing the same table overwrite each other's records, and logins
through every client that reads the table then get wrong claims and wrong
Require Active Status and Authorized User Group decisions. Point the Admin
client's DynamoDB Default Configuration only at a table that
DynamoProvisioner in this Registry writes.

In the same way, use an Admin client that no other Registry uses, so no OIDC
client is managed from two places.

### Delete a CO's clients before deleting the CO

Deleting a CO removes the plugin's records for that CO -- its Admin clients,
OIDC clients and everything below them -- **without deleting the clients on
the OA4MP server**. Those clients would keep working on OA4MP with no
Registry record left to manage or delete them.

Before you delete a CO, delete each of its OIDC clients from its OIDC Clients
list, which deletes them on OA4MP first, and then delete its Admin clients
from their own pages.

### Do not hard-delete Admin client Servers or groups

Registry core's delete action accepts a hard-delete flag, and a delete sent
with it skips the delete rules for any record type, not only for people. The
plugin's protections are such rules:

- A request to `/servers/delete/<id>` with the hard-delete flag removes an
  Admin client and all its OIDC client records without deleting the clients
  on OA4MP, even while it still manages clients.
- A request to `/groups/delete/<id>` with the hard-delete flag removes a
  group that is still a delegated management group, an Editor group, or an
  Authorized User Group.

This is a known gap and is accepted for now. Never use hard delete on a
Server of type `Oa4mpClient.Oa4mpAdminClients` or on a group the plugin
uses. Delete clients and Admin clients from the plugin's own pages, and
change a group's uses before deleting it; the ordinary delete then refuses
when something is still in use.
