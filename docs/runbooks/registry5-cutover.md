# Cutover of one Registry 4 deployment to Registry 5

This runbook moves one COmanage Registry 4 deployment, with the Oa4mpClient
plugin and DynamoProvisioner, to Registry 5. The unit of cutover is the whole
deployment: Transmogrify copies an entire Registry 4 database at once and has
no way to pick one CO.

**Status: not yet rehearsed** (cilogon/Oa4mpClient#102). Steps marked *(rehearsal confirms)* rest on
reading Registry's source, not on a run. The rehearsal record,
`docs/runbooks/registry5-cutover-rehearsal.md`, will replace each mark with
what the run showed.

All host names, identifiers, table names and keys below are placeholders.

## What the cutover does, in short

1. While Registry 4 is still in service, a **preflight** copies its database
   into a scratch Registry 5 and runs the plugin import as a dry run. The
   cutover starts only when the dry run refuses nothing.
2. Registry 4's DynamoDB provisioning is disabled, and **Registry 4 is shut
   down**. From then on nothing changes clients, people or groups in
   Registry 4.
3. Transmogrify copies the core records into the Registry 5 database, and the
   plugin import copies the OIDC clients. Each client keeps its OA4MP client
   ID and secret; nothing is created or changed on OA4MP.
4. DynamoProvisioner in Registry 5 is set up for the same DynamoDB table and
   reprovisions everyone. A check then confirms that every item in the table
   was written by Registry 5.
5. Logins through imported clients are checked.
6. Only then are the Admin client secrets removed from the Registry 4
   database. That step is the point of no return.

Until step 6, the way back is to start Registry 4 again (see
[If a step fails](#if-a-step-fails)).

## Decisions this runbook follows

- Registry 4's plugin cannot simply be deactivated, so Registry 4 is stopped
  by disabling its DynamoProvisioner target and then shutting the deployment
  down before Transmogrify runs. Shutting down deletes nothing on OA4MP, and
  it also freezes people and groups, so nothing can change in Registry 4
  while Transmogrify copies them.
- Removing Registry 4's copies of the Admin client secrets is part of the
  cutover, after the cutover is verified.
- Groups with a colon in their name are assumed to exist. Registry 5 does not
  allow a colon in a Standard group name, so Transmogrify always runs with
  `--groups-colon-replacement-dash`, which replaces each colon with a dash.
  **The group names released in claims change at cutover**: a claim that
  released `example:admins` releases `example-admins` afterwards.
  Authorized User Group checks are not affected, because they compare the
  group's id, which Transmogrify keeps.

## Before you start

You need:

- **Registry 4:** the Oa4mpClient plugin at 7.0.0 or later, and no client
  that sources claims from LDAP. The import refuses LDAP-sourced clients, and
  any refusal stops the cutover.
- **Registry 5:** a deployment of 5.3.0 or later built from CILogon's
  `cilogon-develop` branch, set up as in
  [the operator instructions](../operator-install-registry5.md), sections 1-3,
  with these plugins installed and active **before Transmogrify runs**:
  Oa4mpClient, DynamoProvisioner (`registry-5` branch), and any plugin whose
  records the deployment uses, such as SshKeyAuthenticator. Transmogrify maps
  Registry 4's provisioning target to DynamoProvisioner only when that plugin
  is present.
- **The same platform administrators:** set
  `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` on Registry 5 to the value Registry 4
  uses, and `COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT` if Registry 4 sets it.
- **Transmogrify's connection to the Registry 4 database:** the
  `COMANAGE_REGISTRY_TRANSMOGRIFY` and `COMANAGE_REGISTRY_TRANSMOGRIFY_DATABASE*`
  variables in the Registry 5 container. The plugin import reads Registry 4
  through the same connection.
- **A scratch Registry 5** for the preflight: the same image and plugins,
  with its own empty database, and the Transmogrify connection pointed at a
  copy of the Registry 4 database.
- **Admin clients no other Registry uses.** The Registry 5 deployment must
  not already hold any of the deployment's Admin clients. The import refuses
  a duplicate in the same CO, but an Admin client used by some other
  Registry 5 (a test deployment, for example) is not visible to it.
- **An inventory**, written before the preflight, of every CO with its Admin
  clients, the number of OIDC clients under each, and the DynamoDB table and
  provisioning target each CO uses. The dry run's counts are checked against
  it.
- **A maintenance window** announced to the subscribers. Client management
  and changes to people and groups stop at the shutdown in step 7 and resume
  on Registry 5 after step 17.
- **A test login** for each Admin client: a person in Registry 4 who can log
  in through one of its clients, whose expected claims you know.

## Phase 1: Preflight, while Registry 4 is in service

The preflight writes nothing to Registry 4, OA4MP or DynamoDB. Its import
dry run reads each client from OA4MP. Run nothing in the scratch Registry
except the commands below; do not use its web interface, and do not run its
jobs.

1. **Copy the Registry 4 database** into a database the scratch Registry's
   Transmogrify connection points at, for example with `pg_dump` and
   `pg_restore`.

2. **List the groups whose names will change.** In the scratch Registry
   container:

   ```bash
   cd /srv/comanage-registry/app
   ./bin/cake transmogrify --groups-health
   ```

   Keep the list. Every group on it with a colon in its name is renamed at
   cutover. Tell the subscribers whose clients release these groups in
   claims, before the maintenance window, what each name will become. A
   group named exactly `CO` is never migrated; rename it in Registry 4.

3. **Check that the scratch target database is empty**, then transmogrify
   into it:

   ```bash
   ./bin/cake transmogrify --info-schema --info-ping
   ./bin/cake transmogrify --groups-colon-replacement-dash
   ```

   Add `--plugin-bootstrap` if the deployment uses SSH keys or other plugin
   records *(rehearsal confirms)*.

4. **Run the plugin import as a dry run:**

   ```bash
   ./bin/cake oa4mp_client import
   ```

   It lists each Admin client and its OIDC clients, the records Registry 5
   does not keep (a Named configuration client's own settings, a public
   client's claims, an LDAP Default configuration), and every refusal.
   Compare the counts with the inventory.

5. **Fix each refusal in Registry 4 or on OA4MP**, then repeat steps 1-4
   from a fresh copy. Common refusals:

   | Refusal | Fix |
   |---|---|
   | uses LDAP claim sourcing | Convert the client to DynamoDB claims in Registry 4. |
   | out of sync with OA4MP | Open the client in Registry 4 and save it, or correct it on OA4MP. |
   | a group is not a group of CO N in Registry 5 | The group was not migrated. Check the `--groups-health` list. |
   | lists the Callback URL more than once | Remove the repeat in Registry 4. |
   | claim has the name the DynamoDB claims script keeps for the key claim | Rename the claim in Registry 4. |
   | claim takes its value from a source Registry 5 does not offer | Change or remove the claim. |

   The preflight passes when the dry run ends with
   `Dry run: would import <N> Admin client(s) and <M> OIDC client(s).` and
   the counts match the inventory.

6. **Discard the scratch Registry and its databases.** The copy holds the
   deployment's secrets.

## Phase 2: Stop Registry 4

Start the maintenance window. Run these steps soon after a passing
preflight; a client changed in Registry 4 after the preflight can be refused
in step 10.

7. **Disable Registry 4's DynamoDB provisioning.** In each CO, open
   **Provisioning Targets**, edit the DynamoProvisioner target, set its
   status to **Disabled** and save. Write down each target's previous status
   for the rollback.

8. **Shut down Registry 4.** Stop its web front end and job runners. Keep its
   database running: Transmogrify and the import read it. Check that the
   Registry 4 address no longer serves the Registry.

   From now on no OIDC client is managed from Registry 4, no person or group
   changes, and nothing writes to the DynamoDB tables.

9. **Back up the Registry 4 database** (`pg_dump`) and record where the
   backup is. It is the rollback copy and holds the deployment's secrets;
   store it accordingly.

## Phase 3: Copy the records into Registry 5

In the Registry 5 container:

10. **Transmogrify** into the Registry 5 database, with the same options as
    the preflight:

    ```bash
    cd /srv/comanage-registry/app
    ./bin/cake transmogrify --info-schema --info-ping
    ./bin/cake transmogrify --groups-colon-replacement-dash
    ```

11. **Run the import dry run** and compare it with the preflight:

    ```bash
    ./bin/cake oa4mp_client import
    ```

    It must refuse nothing, and its counts must match the preflight. If it
    refuses anything, stop and roll back.

12. **Import:**

    ```bash
    ./bin/cake oa4mp_client import --execute
    ```

    The import writes every plugin record in one transaction, then reads
    each client back from the database and from OA4MP and runs Sync
    verification. It commits only when every client is in sync. Expected
    final line:

    ```
    Imported <N> Admin client(s) and <M> OIDC client(s); every imported client is in sync with OA4MP.
    ```

    Any other ending means nothing was imported. Stop and roll back.

## Phase 4: DynamoDB provisioning from Registry 5

Transmogrify copies Registry 4's provisioning target, with the Disabled
status set in step 7, but not its DynamoProvisioner settings or attribute
maps. Do these steps for each CO.

13. **Set up the DynamoProvisioner target.** Open the copied target in
    **Provisioning Targets** and enter its DynamoProvisioner settings, using
    the same region, table, partition key, sort key and key templates as in
    Registry 4. If the copied target cannot be configured, delete it and
    create a new DynamoProvisioner target *(rehearsal confirms which)*.
    Re-enter the attribute maps by hand with Registry 5's attribute names:
    `organization` and `department` replace `o` and `ou`.

14. **Set the target's status** to the status recorded in step 7. Registry 5
    calls Registry 4's **Automatic** status **Immediate**.

15. **Reprovision everyone.** On the target's page choose **Reprovision**,
    which queues provisioning jobs for People and Groups, then run the
    queued jobs *(rehearsal confirms the command)*:

    ```bash
    ./bin/cake job --co_id <CO ID> --run
    ```

    Repeat until no job for the target is left queued.

16. **Check that Registry 5 wrote every item in the table.** List the
    table's keys:

    ```bash
    aws dynamodb scan --region <region> --table-name <table> \
      --projection-expression '#pk, #sk' \
      --expression-attribute-names '{"#pk": "<partition key name>", "#sk": "<sort key name>"}' \
      --output json | jq -r '.Items[] | [.["<partition key name>"].S, (.["<sort key name>"].S // "")] | @tsv' \
      | sort > table-keys.tsv
    ```

    Leave out the sort key parts if the table has no sort key. Then list the
    keys Registry 5 saved for the target, from the Registry 5 database (the
    last two conditions skip the change history and deleted keys):

    ```bash
    psql "<Registry 5 database URL>" -At -F $'\t' -c "
      SELECT k.partition_key, COALESCE(k.sort_key, '')
        FROM dynamo_provisioner_keys k
        JOIN dynamo_provisioners d ON d.id = k.dynamo_provisioner_id
       WHERE d.provisioning_target_id = <target id>
         AND k.dynamo_provisioner_key_id IS NULL
         AND k.deleted IS NOT TRUE;" | sort > saved-keys.tsv
    ```

    Compare the two lists:

    ```bash
    comm -23 table-keys.tsv saved-keys.tsv
    ```

    **The output must be empty.** A line means an item Registry 4 wrote and
    Registry 5 did not, most often for a person Transmogrify did not copy.
    Logins would still read that item, so stop and find out why before going
    on. Delete such an item only once you know the person should have no
    access.

## Phase 5: Verify

17. **Log in through an imported client** of each Admin client with the test
    login. Check that the claims match what Registry 4 released, apart from
    group names renamed in step 2, and that Require Active Status and any
    Authorized User Group check still decide as before.

    End the maintenance window. People manage clients, people and groups in
    Registry 5 from here on.

## Phase 6: Remove the secrets from Registry 4

Do this only after step 17 passes. After it, going back to Registry 4 means
entering every Admin client secret again.

18. **Remove the Admin client secrets** from the Registry 4 database:

    ```sql
    UPDATE cm_oa4mp_client_co_admin_clients SET secret = NULL;
    ```

    Check that no secret is left:

    ```sql
    SELECT COUNT(*) FROM cm_oa4mp_client_co_admin_clients WHERE secret IS NOT NULL;
    ```

    Expected: `0`.

19. **Deal with the copies.** The backup from step 9, and any older backup
    of the Registry 4 database, still hold the secrets. Delete them or keep
    them under the same protection as Registry 5's own secrets, as the
    deployment's retention rules require.

The Registry 4 database also holds the AWS keys of its plugin DynamoDB
settings (`cm_oa4mp_client_dynamo_configs`) and of its DynamoProvisioner
target. Registry 5 now holds copies of them too. Whether to clear those in
Registry 4 as well is the operator's call; this runbook does not require it.

Leave Registry 4 shut down. Retiring its database is outside this runbook.

## If a step fails

| Failed at | State | What to do |
|---|---|---|
| Preflight (1-6) | Registry 4 in service and unchanged. | Fix the refusals in Registry 4 and run the preflight again. |
| 7-9 | Registry 4 stopped or partly stopped; nothing else changed. | Restore each target's status from step 7 and start Registry 4. |
| 10-12 | Registry 4 stopped; the Registry 5 database is partly or fully filled; OA4MP and DynamoDB unchanged. | Start Registry 4 and restore its target statuses. Empty the Registry 5 database before trying again; Transmogrify writes only into empty tables. |
| 13-16 | Registry 5 holds the clients; Registry 5 may have written to DynamoDB. | Disable the Registry 5 target first, so only one Registry writes the table. Then either fix the problem and continue, or start Registry 4, restore its target statuses and reprovision from Registry 4. |
| 17 | Registry 5 holds the clients and writes DynamoDB. | As for 13-16. Clients created or changed in Registry 5 meanwhile are not in Registry 4; check the OIDC client lists before handing back. |
| 18-19 | Registry 4 has no Admin client secrets. | No rollback to Registry 4 without entering the secrets again. Fix forward in Registry 5. |

At no point may both Registries be running with their DynamoDB targets
enabled for the same table, or both be used to manage the same clients.

## Record of the cutover

Keep a record like this one with the deployment's operational records, not
in this repository:

```
deployment:                <name>
operator:                  <name>
preflight passed:          YYYY-MM-DD HH:MM (timezone), <N> Admin clients, <M> OIDC clients
groups renamed:            <count>, subscribers told on YYYY-MM-DD
Registry 4 stopped:        YYYY-MM-DD HH:MM
backup at:                 <location>
import:                    <final line of step 12>
DynamoDB key check:        empty for every target (step 16)
logins checked:            <client per Admin client>
secrets removed:           YYYY-MM-DD HH:MM
```
