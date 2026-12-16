---
title: Registry 5 provisions only where code asks, and deletes arrive in two shapes
date: 2026-12-15
category: integration-issues
module: DynamoProvisioner on Registry 5 (person delete provisioning), as used by Oa4mpClient claims
problem_type: integration_issue
component: rails_model
related_components:
  - service_object
symptoms:
  - "Soft-deleting a person in Registry 5 fails in DynamoProvisioner with TypeError: deleteUserItem(): Argument #2 ($key) must be of type array, DynamoProvisioner\\Model\\Entity\\DynamoProvisionerKey given"
  - The deleted person's DynamoDB item stays in the table, so the claims QDL can still read it at login
  - Before the fix, a hard-deleted (expunged) person's item would be written again instead of removed (read from the code; a hard delete could not be run in the workbench)
  - A person whose computed key changed (for example a new oidcsub) keeps an old item under the previous key
root_cause: wrong_api
resolution_type: code_fix
severity: high
tags:
  - registry-5
  - provisioning
  - dynamoprovisioner
  - request-provisioning
  - soft-delete
  - hard-delete
  - expunged
  - eligibility
  - transmogrify
---

# Registry 5 provisions only where code asks, and deletes arrive in two shapes

## Problem

DynamoProvisioner's Registry 5 port assumed Registry 4's shapes for delete
provisioning: saved keys as arrays, and a delete always signalled as
`Deleted`. On Registry 5 neither holds, so deleting a person either crashed
(soft delete) or, by the code, would rewrite the person's DynamoDB item (hard
delete). Logins through OIDC clients that read that table could then keep
getting claims, and pass Require Active Status and Authorized User Group
checks, for a person Registry no longer has.

## Symptoms

- Soft delete from the person's page: Registry shows the delete as done, and
  the provisioning log has the `TypeError` above. The item stays in DynamoDB.
- Hard delete: by the code before the fix, no error, but the item is put
  again rather than deleted. This was not observed: hard-deleting a seeded
  person in the workbench fails earlier, on core's `group_members` foreign
  key.
- Key change: the new item is written and the old one is not removed, because
  the same delete call fails on the same entity.

## What Didn't Work

- **Reading the code instead of running a delete.** The gap assessment
  (`docs/dynamoprovisioner-registry5-gap-assessment.md`, item N6) concluded
  "Soft deletes are handled" from reading the source. A hard delete could not
  be exercised in the workbench then, and a soft delete was never run against
  a real table. The first real soft delete, during the end-to-end claims proof
  (`docs/end-to-end-claims-proof.md`, cilogon/Oa4mpClient#101), hit the
  `TypeError`.
- **Treating `Expunged` as "nothing left to do".** It looks natural to skip a
  hard-deleted person, because the rows are going away. But Registry 5
  provisions a hard delete *before* removing the rows, so this is the only
  moment the saved keys can still be found. Skipping it, or re-putting the
  item, leaves an orphan item that nothing will ever delete.

## Solution

Fixed in cilogon/DynamoProvisioner#2 (merged), in
`src/Model/Table/DynamoProvisionersTable.php`:

- `deleteUserItem()` takes `EntityInterface|array $key`. The saved keys come
  from an ORM `find()` on `DynamoProvisionerKeys`, so on Registry 5 each one is
  a `DynamoProvisionerKey` entity, not an array. Both callers (the delete branch
  and the "key no longer computed" branch) pass those entities.
- The decision to delete treats both delete shapes the same:

  ```php
  // before: only a soft delete removed the item
  $deletePerson = ($eligibility == ProvisioningEligibilityEnum::Deleted);

  // after
  $deletePerson = in_array(
    $eligibility,
    [ProvisioningEligibilityEnum::Deleted, ProvisioningEligibilityEnum::Expunged],
    true
  );
  ```

`tests/TestCase/DeleteItemTest.php` in DynamoProvisioner covers a deleted
person, an expunged person, and a changed key, with an `Aws\MockHandler` that
records the DynamoDB commands. In the red check run for the fix, with the
source change reverted, all three failed: two with the same `TypeError`, one
because no delete was sent.

## Why This Works

How Registry 5 provisions, read from CILogon's `cilogon-develop` branch (the
line that has the hard-delete flag added in 5.3.0):

- **Nothing provisions on save by itself.** Provisioning happens only where
  code calls `requestProvisioning()` (defined in
  `app/src/Lib/Traits/ProvisionableTrait.php`). `StandardController` calls it
  after add, edit and delete, and some table workflows call it explicitly
  (group membership changes in `GroupMembersTable`, authenticators, petitions,
  pipelines). There is no `afterSave` hook that provisions, so a plain table
  save from a `bin/cake` command provisions nothing. Transmogrify writes its
  rows straight into the database and, per this port's reading of it, requests
  no provisioning either.
- **A soft delete provisions after the delete.** In
  `StandardController::delete()`, without the hard-delete flag, the record is
  deleted and committed first, then `requestProvisioning()` runs with
  `ProvisioningContextEnum::Automatic`. The person arrives with eligibility
  `ProvisioningEligibilityEnum::Deleted` (`'D'`).
- **A hard delete provisions before the delete.** With the hard-delete flag,
  `StandardController::delete()` calls `requestProvisioning()` with
  `ProvisioningContextEnum::Expunge` *before* `deleteOrFail()`, because the
  rows will be gone afterwards (the code comment cites AR-GMR-5 and CO-2999).
  `ProvisionableTrait::requestProvisioning()` then overrides the eligibility to
  `ProvisioningEligibilityEnum::Expunged` (`'X'`).

So a provisioner must delete on both `Deleted` and `Expunged`, and must work
with whatever the ORM returns for its own rows, which on Registry 5 is
entities.

Not fixed by this: the other half of gap-assessment item N6. DynamoProvisioner
declares no relation from People to its key table for hard deletes, so an
expunge may still fail on that table's foreign key once core's own
`group_members` failure is out of the way.

## Prevention

- Exercise every delete shape against a real or mocked backend: soft delete,
  hard delete, and a key change. A delete path that only code reading has
  checked is unproven; this one looked correct and crashed on first use.
- When porting a Registry 4 provisioner, assume Registry 5 returns entities
  from `find()` and type parameters `EntityInterface|array` where Registry 4
  passed arrays.
- In a `bin/cake` command or migration that changes people or groups, call
  `requestProvisioning()` yourself if the change must reach a provisioning
  target. The U22 helper command did this to provision a soft-deleted person
  again and remove its leftover item.
- In a cutover, Transmogrify provisions nothing, so the runbook reprovisions
  every person from Registry 5 and then checks the table for items Registry 5
  did not write (`docs/runbooks/registry5-cutover.md`, steps 15-16,
  cilogon/Oa4mpClient#102, merge pending as of 2026-12-15).

## Related Issues

- cilogon/DynamoProvisioner#2 (merged): the fix and `DeleteItemTest`.
- cilogon/Oa4mpClient#101 (merged): the end-to-end claims proof where the
  defect was found.
- `docs/dynamoprovisioner-registry5-gap-assessment.md`, item N6: its reading
  that soft deletes were handled was disproved, as the item now notes; its
  key-table foreign-key half is still open.
- `docs/solutions/integration-issues/oa4mp-group-gate-string-group-id-never-matches.md`:
  another case of what DynamoProvisioner writes deciding what logins see.
