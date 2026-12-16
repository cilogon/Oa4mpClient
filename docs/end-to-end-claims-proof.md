# End-to-end claims proof, Registry 5 edition

A real login through an OIDC client created in Registry 5 returns the claims
configured for it and honors both login gates. This is unit U22 of the
Registry 5 port plan (requirements R12 and R32). The plugin's own tests run
against a fake OA4MP; this record covers the parts only a live run can show:
OA4MP accepting the cfg the plugin writes, DynamoProvisioner writing the
record the claims script reads, and the claims script applying the gates
(cilogon/Oa4mpClient#101).

## Run

| | |
|---|---|
| Date | 2026-12-14 |
| Plugin commit | `1036633` (`registry-5` after cilogon/Oa4mpClient#98), with the Scopes tab change of cilogon/Oa4mpClient#100 (template only) |
| Registry core | 5.3.0, stock workbench image `oa4mp-workbench-registry:67f56edcc52d` (no core menu hook) |
| DynamoProvisioner | `7f31c45`, the Registry 5 fixes of cilogon/DynamoProvisioner#2 (merged 2026-12-15 as `71a3283`, after the delete fix below) |
| OA4MP | the CILogon development tier, `https://dev.cilogon.org`, through an Admin client used by no other Registry |
| Claims QDL | `COmanageRegistry/default/dynamodb_claims.qdl` as deployed on the development tier that day |
| DynamoDB | a table in `us-east-2` created for this proof, keyed on `PartitionKey` |
| Relying party | a hand-run authorization code flow with PKCE; the ID token and userinfo response were read after each login |

The person who logged in was the maintainer, with an identity kept for
testing OIDC clients and separate from the identity that holds platform
administration. No subject, client identifier, key or secret appears in this
record.

## Setup

All of it was done in the workbench's Workbench CO through the plugin's and
Registry's own pages, except the test person (see below).

1. **Admin client.** A Server with the `Oa4mpClient.Oa4mpAdminClients`
   plugin, pointed at the development tier's client management endpoint,
   with the Claims QDL path above.
2. **DynamoDB Default.** On that Admin client: region `us-east-2`, the
   proof's table, a read-only AWS key, partition key `PartitionKey`, template
   `identifier#oidcsub#%%CLAIM_VALUE%%`, partition key claim `sub`.
3. **Provisioning target.** DynamoProvisioner in Immediate mode, with a
   read-write AWS key and partition key template
   `identifier#oidcsub#(I/oidcsub)`, so the key it writes is the key the
   claims script builds from `sub`.
4. **OIDC client.** A confidential client under that Admin client with the
   scopes `openid`, `email`, `profile` and `org.cilogon.userinfo`. The plugin
   created it on OA4MP; a new client has Require Active Status on, as in
   7.0.0.
5. **Test person.** "U22 Tester", made by a throwaway console command that
   saves the records with Registry's tables and then calls
   `PeopleTable::requestProvisioning`, the call Registry's pages make after a
   change. Its `oidcsub` identifier is the maintainer's test subject on the
   development tier. It has an official name, a verified official email
   address, an `eppn` identifier, an active member role with a title,
   membership of `Workbench Authorized Users`, an agreement to the CO's
   Terms and Conditions, and an SSH key under an SSH Key Authenticator.
   Every value is made up (`example.org`); none is the maintainer's.
6. **Claims.** One claim per claim source the workbench offers, added on the
   client's Claims tab. Each save was written to OA4MP before it was stored,
   and the tab opened afterwards, so the stored client matched OA4MP's.

The Unix cluster account source is not offered: Registry 5.3.0 has no Unix
cluster accounts and DynamoProvisioner does not write them.

## Results

### One claim per source

Both the ID token and the userinfo response carried every configured claim,
with the value configured:

| Claim | Source and settings | Returned |
|---|---|---|
| `u22_email` | EmailAddress, `mail`; type official, verified; first | `u22-tester@example.org` |
| `u22_groups` | CoGroupMember, `member`; not owner; all, JSON array | `["CO:members:all", "CO:members:active", "Workbench Authorized Users"]` |
| `u22_eppn` | Identifier, `identifier`; type eppn; first | `u22-tester@example.org` |
| `u22_name` | Name, all; type official, primary; first | `U22 Tester` |
| `u22_title` | CoPersonRole, `title`; active roles; first | `Claims Tester` |
| `u22_ssh_keys` | SshKey, all; every type; all, JSON array | the test key, as `type key comment` |
| `u22_tandc` | CoTAndCAgreement, all; all, JSON array | one agreement: description, `Active` status, and the agreement time stored in Registry |

The SSH key returned was the one added to the test person, and the agreement
time matched the stored agreement.

### Require Active Status

| Person | Outcome |
|---|---|
| No Registry record yet (before the test person existed) | refused: `access_denied`, "User does not have the required Active status" |
| Test person suspended; DynamoProvisioner rewrote the item with status Suspended (it deletes an item only for a deleted person) | refused: `access_denied`, "User does not have the required Active status" |
| Test person active | logged in, claims released |

### Authorized User Group

With `Workbench Authorized Users` set as the client's Authorized User Group
and Require Active Status still on:

| Person | Outcome |
|---|---|
| Active, not a member of the group | refused: `access_denied`, "User does not have the required group membership" |
| Active, member again | logged in, the seven claims released as above |

No redirect URLs were set, so each refusal reached the client as a standard
protocol error, as the Authorization tab describes.

## Findings along the way

- The Scopes tab showed a list box that looked like a text box instead of
  7.0.0's checkboxes; fixed by cilogon/Oa4mpClient#100.
- The workbench could only send the maintainer login to production CILogon;
  `WORKBENCH_CILOGON_ISSUER` was added by cilogon/Oa4mpClient#99.
- Deleting the test person afterwards failed in DynamoProvisioner `7f31c45`
  with a `TypeError`, leaving the item in the table; a hard delete would
  have written the item again. Both are fixed by `74bc2ac` on
  cilogon/DynamoProvisioner#2, which then deleted the leftover item.
- The Home URL field refuses `https://localhost:8443/`: CakePHP's `url` rule
  wants a top-level domain or an IP address. Release 7.0.0 used the same
  rule, so this is not a regression; `https://127.0.0.1:8443/` was used.

## Running it again

The workbench README covers the CILogon login for the maintainer. The rest
needs, on the development tier, an Admin client no other Registry uses and a
DynamoDB table with a read-only and a read-write key. Keep every secret out
of this repository, and take no screenshot of an Admin client or DynamoDB
configuration page. When done, delete the OIDC client from its page (which
deletes it on OA4MP) and the test person (which deletes its DynamoDB item
with DynamoProvisioner `74bc2ac` or later).
