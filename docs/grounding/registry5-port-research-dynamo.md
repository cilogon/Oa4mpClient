# DynamoProvisioner: Registry 4 (origin/main) vs Registry 5 (origin/registry-5) vs dynamodb_claims.qdl

Shorthand. R4 = DYN:origin/main:Model/CoDynamoProvisionerTarget.php (call it T4), also Model/CoDynamoProvisionerKey.php (K4), Model/CoDynamoProvisionerAttrMap.php (A4), Config/Schema/schema.xml.
R5 = DYN:origin/registry-5:src/Model/Table/DynamoProvisionersTable.php (T5), DynamoProvisionerKeysTable.php (K5), DynamoProvisionerAttrMapsTable.php (A5), config/plugin.json.
QDL = cilogon-service-config-us:origin/us-east-2-dev:roles/oa4mp-server/files/qdl/COmanageRegistry/default/dynamodb_claims.qdl (1129 lines).
RC = Registry 5 core checkout, branch cilogon-develop, app/ (no secrets quoted anywhere below).

## 0. Headline
- R5 branch is a real, mostly faithful port. Core claim attributes (cm_status, cm_memberships, cm_emailAddresses, cm_roles, cm_identifiers, cm_names) keep names and DynamoDB types. Status strings still come out as "Active".
- The three blocks it comments out say the feature "does not exist in v5 core". That is stale for 5.3.0: SshKeyAuthenticator plugin and core TAndCAgreements both exist (section 2). Unix cluster accounts really have no plugin.
- Certain gaps (code shows it): cm_owner always false; cm_o and cm_ou never written; SSH key and T&C blocks off; UnixClusterAccount off; permissions array shape breaks the config UI on 5.3.0; no hasManyPlugins for People (5.3.0 hook).
- The QDL needs no change for any certain gap. Every fix is in DynamoProvisioner, except Unix accounts, which also need a Registry 5 source.

## 1. Registry 4 item shape (T4)
Written by marshallUserItem (T4:196-440) with putItem (T4:499-515); typed as DynamoDB wire format.

Keys (T4:199-211): item[partition_key name].S = key value; item[sort_key name].S if sort_key configured. Always type S. Names come from the target config columns partition_key and sort_key. Values come from K4 getComputedKeysByCoPerson (K4:78-167): the template columns partition_key_template / sort_key_template contain tokens `(I/<identifier type name>)`; each CoExtendedType with attribute `Identifier.type` is substituted by the person's Identifier of that type. More than one matching identifier gives more than one key; multiple keys are an error unless duplicate_item is true (T4:654).

Attributes:
| Attribute | DynamoDB type | Source (R4) | Ref |
|---|---|---|---|
| cm_status | S | CoPerson.status via StatusEnum::$to_api | T4:215-217 |
| cm_memberships | L of M, always written, empty list allowed | CoGroupMember | T4:219-243 |
|  .cm_group_id | N (sent as string) | CoGroup.id (numeric CO Group id, not an identifier) | T4:226 |
|  .cm_name | S | CoGroup.name | T4:228 |
|  .cm_owner | BOOL | CoGroupMember.owner | T4:230 |
|  .cm_valid_from / cm_valid_through | S if set | CoGroupMember dates | T4:232-238 |
| cm_emailAddresses | L of M, only if non-empty | EmailAddress: cm_address S (mail), cm_type S (type), cm_verified BOOL | T4:245-259 |
| cm_roles | L of M, only if non-empty | CoPersonRole: cm_affiliation S, cm_status S ($to_api), cm_title, cm_o (role.o), cm_ou (role.ou), cm_valid_from/through, cm_cou (Cou.name), all S, optional if empty | T4:261-298 |
| cm_identifiers | L of M, only if non-empty | Identifier: cm_identifier S, cm_type S, cm_login BOOL, cm_status S ($to_api) | T4:300-315 |
| cm_names | L of M, always written | Name: cm_honorific, cm_given, cm_middle, cm_family, cm_suffix (S, optional), cm_type S, cm_primary_name BOOL | T4:317-349 |
| cm_sshkeys | SS (string set) | SshKey: "type skey comment" joined with spaces | T4:351-359 |
| cm_unix_cluster_accounts | L of M | UnixClusterAccount: cm_description (UnixCluster.Cluster.description), cm_status, cm_username, cm_uid N, cm_gecos, cm_login_shell, cm_home_directory | T4:361-389 |
| cm_tandc_agreements | L of M | CoTAndCAgreement: cm_description (CoTermsAndConditions.description), cm_status (T&C status), cm_agreement_time N (strtotime epoch) | T4:391-416 |
| extra attributes | S each | table co_dynamo_provisioner_attr_maps: attribute name, attribute_template with `(I/type)` tokens, attribute_constraint (a model name from CoTAndCAgreement, CoPersonRole, SshKey, Url, UnixClusterAccount, or an Identifier type that must be present) | T4:418-437, A4:80-163 |

When items are written or deleted (T4:453-486 provision, T4:592-788 syncPerson):
- Handled ops (write): AuthenticatorUpdated, CoPersonAdded, CoPersonEnteredGracePeriod, CoPersonExpired, CoPersonPetitionProvisioned, CoPersonPipelineProvisioned, CoPersonReprovisionRequested, CoPersonUnexpired, CoPersonUpdated. CoPersonDeleted deletes. Everything else returns true without doing anything (T4:456-474). Only CoPerson is provisioned; groups are never written as their own items (status() says so, T4:535).
- Not written for a person with no saved key and status Confirmed, Deleted, Denied, Duplicate, Invited, Pending, PendingApproval, PendingConfirmation, PendingVetting or Declined (T4:609-631). With a saved key and one of those statuses the item and key are deleted.
- Key row bookkeeping: table co_dynamo_provisioner_keys (co_dynamo_provisioner_target_id, co_person_id, partition_key, sort_key). A change in computed key deletes the old item and key (T4:749-785). A failure to compute a key (missing identifier) while a key is saved deletes the item (T4:638-650).
- Every write is a full putItem replace of the item (T4:714-716).
- Not a per-field upsert: any attribute the plugin does not write is dropped on next provision.

## 2. Registry 5 item shape (T5) and side by side

Entry point: provision(ProvisioningTarget $provisioningTarget, string $className, object $data, string $eligibility): array (T5:526-531), writes People only (T5:537-543). Config entity comes from $provisioningTarget->dynamo_provisioner (T5:546). Delete when eligibility == ProvisioningEligibilityEnum::Deleted (T5:556). Ineligible and Expunged ('N','X') are NOT treated as delete; they write the item. See mismatch M9.

Keys: same templating, but types come from Types table, attribute `Identifiers.type`, `value` field (K5:88-95, 115-116), identifier type read as `$identifier->type->value` (K5:139). Key row columns: dynamo_provisioner_id, person_id, partition_key, sort_key. Sort key only written/deleted when non-empty (T5:244, 200). R4 wrote sort key whenever a sort key name was configured, even if value null.

Provisioning data that Registry 5.3.0 hands in (RC src/Model/Table/PeopleTable.php:640-690 marshalProvisioningData): Person with PrimaryName, Addresses, EmailAddresses+Types, GroupMembers+Groups, Identifiers+Types, Names+Types, PersonRoles+Cous+Types(affiliation_type), TAndCAgreements, Urls, plus authenticator data (e.g. ssh keys) and cluster plugin data.
- Eligible (isActive): invalid person_roles and group_members removed (isValid), suspended identifiers removed (PeopleTable.php:850-880). R4 sent everything with its status.
- Ineligible: person_roles emptied, group_members reduced to the All Members group, suspended identifiers dropped (PeopleTable.php:815-840). The item is then still written (T5 only deletes on Deleted).
- Deleted or Archived: group_members, email_addresses etc. emptied (PeopleTable.php:760-775); T5 deletes.

Side by side:
| Attribute | R4 | R5 | Difference |
|---|---|---|---|
| keys | S, template, `(I/type)` ext type names | same, Types.value | none, but type names must survive migration (possible) |
| cm_status | `StatusEnum::$to_api[status]` ("Active" etc.) | getEnumConstName(StatusEnum, status) = constant name, e.g. A->"Active", PS->"PendingActivation", GP->"GracePeriod" (T5:163-177, 248-251); omitted if status empty | "Active" same. Other values differ from R4 spelling: R4 has Confirmed, Pending Approval, etc.; R5 enum has Active, Archived, Duplicate, Expired, GracePeriod, Locked, Pending, PendingActivation, Suspended (RC src/Lib/Enum/StatusEnum.php:31-40). QDL only compares "Active" |
| cm_memberships | always written, even empty | only if non-empty (T5:281) | QDL guards with has_key; fine |
| cm_group_id | N from CoGroup.id | N from group_member.group_id (T5:259-261); only if non-empty | value is a Registry 5 group id. Preserved by Transmogrify? not checked: possible (ids in cfg authorization_group_id must match) |
| cm_name | S CoGroup.name | S group->name | same |
| cm_owner | BOOL from CoGroupMember.owner | BOOL `$m->owner ?? false` (T5:267) | broken: R5 group_members has no owner column (RC config/schema/schema.json group_members columns: id, group_id, person_id, valid_from, valid_through, group_nesting_id). Owners are members of the Group's owners group (groups.owners_group_id). cm_owner is always false. Certain |
| cm_valid_from/through | S as stored | S `->toDateTimeString()` | format "Y-m-d H:i:s", same as R4 |
| cm_emailAddresses | cm_address, cm_type (string), cm_verified | `$e->mail`, `$e->type->value`, `verified` (T5:288-300) | ok; each optional field skipped if empty. cm_type values depend on R5 Types values |
| cm_roles.cm_affiliation | role.affiliation (string) | `affiliation_type->value` (T5:313) | ok |
| cm_roles.cm_o, cm_ou | role.o, role.ou | `$r->o`, `$r->ou` (T5:322-327) | broken: R5 person_roles columns are `organization` and `department` (schema.json person_roles). Never written. Certain |
| cm_roles.cm_cou, title, valid_* | as R4 | `cou->name`, title, valid_* | ok |
| cm_roles.cm_status | $to_api | const name | "Active" same |
| cm_identifiers | cm_identifier, cm_type, cm_login, cm_status | same via `type->value` | R5 only supplies Active identifiers, so cm_status always "Active" (SuspendableStatusEnum A->"Active", T5:360). No suspended ones. R4 sent all |
| cm_names | cm_* name parts, cm_type, cm_primary_name | same via `type->value` | written only if non-empty (R4 always) |
| cm_sshkeys | SS | commented out T5:405-420 | stated reason: "SshKeys functionality (SshKey in v4) does not exist in v5 core yet". Stale: RC app/plugins/SshKeyAuthenticator exists, table SshKeys (columns ssh_key_authenticator_id, person_id, skey, comment, type; plugin.json), marshalProvisioningData returns SshKey entities (SshKeyAuthenticatorsTable.php:149-165). The provisioning property name would be `ssh_keys` (derived by PeopleTable authenticator code from authenticatorEntityName, AuthenticatorsTable.php:137-142), which is what the commented code expects. SshKey.type values are SshKeyTypeEnum strings 'ssh-rsa' etc., same as R4's type field. Certain gap, easy fix |
| cm_unix_cluster_accounts | L | commented out T5:422-460 | reason: "UnixClusterAccount ... does not exist in v5 core yet". True for 5.3.0: no Unix cluster plugin in RC app/plugins (list: CoreApi, CoreAssigner, CoreEnroller, CoreJob, CoreNormalizer, CoreServer, EnvSource, LdapConnector, OrcidSource, SshKeyAuthenticator, TermsAgreer). LdapConnector plugin.json has a TODO "after the Unix Cluster Plugin is implemented". Cluster plugin data would arrive as entity-named properties via PeopleTable cluster loop (PeopleTable.php:990-1015), but no source exists |
| cm_tandc_agreements | cm_description, cm_status, cm_agreement_time | commented out T5:462-488 | reason: "T&C functionality (CoTAndCAgreement in v4) does not exist in v5 core yet". Stale: core has TAndCAgreementsTable (since 5.2.0) and PeopleTable contains `TAndCAgreements` (PeopleTable.php:~690). The commented code reads property `terms_and_conditions_agreements` and `terms_and_conditions->description/status`; Registry 5 gives `t_and_c_agreements` with columns id, terms_and_conditions_id, person_id, agreement_time, identifier, and does NOT contain TermsAndConditions (core comment says so deliberately). So even uncommenting, the property name is wrong and description/status need a separate lookup of terms_and_conditions (description, status, url columns). Certain gap |
| attr maps | models CoTAndCAgreement, CoPersonRole, SshKey, Url, UnixClusterAccount, or identifier type | constraint models only `PersonRoles`, `Urls` (A5:93-96), checked as `$person->$constraint`; SSH and Unix dropped | a stored R4 constraint value like CoPersonRole would now be read as an Identifier type name and fail (constraint never met, attribute silently not written). Certain for migrated configs |
| delete | on CoPersonDeleted op, or status in the no-provision list | on eligibility Deleted, status in [Archived, Duplicate, Pending, PendingActivation] with no saved key skips write, with saved key deletes (T5:733-747) | R5 never calls with Ineligible-delete; see M9 |

Provisioning result: R5 returns array(status, comment, identifier=null) (T5:561-581). R4 returned bool.

## 3. What dynamodb_claims.qdl reads (dev; test is identical to dev)
Item fetched with dynamo#get(key) (QDL:178), partition key only, key = replace(partition_key_template, '%%CLAIM_VALUE%%', claims.<partition_key_claim_name>) (QDL:171-173). No sort key is sent. It then closes the connection. dynamo_module_config is passed unopened.

Gates (QDL:183-378, the AUTH block):
- No-record: `found := size(item.) > 0`. A missing item with any gate configured goes to no_record_redirect_url if set, else falls through to the gates (QDL:240-274).
- Require Active: read key `cm_status` only if present, compared with the literal string 'Active' (QDL:317). Absence or any other value means not Active.
- Authorized User Group: reads `cm_memberships`, each element's `cm_group_id`, compared as strings with `to_string(config_params.'authorization_group_id')` (QDL:283-299). Number vs string safe. No name or other field is read for the gate. Membership validity dates are not checked.
- Order: no-record, Active (redirect: active url, else group url if also outside group), group.

Claim handlers, keyed by source_model (cfg_contract.json source_model_values: EmailAddress, CoGroupMember, Identifier, Name, CoPersonRole, SshKey, CoTAndCAgreement, UnixClusterAccount; constraint_field_values: type, verified, owner, primary, status):
- EmailAddress (QDL:455-539): item.cm_emailAddresses; per element cm_type (regex match against 'type' constraint), cm_verified (BOOL; default constraint verified=true), cm_address (value). Needs cm_verified present as a BOOL or the filter drops it: R5 always writes it (T5:297).
- CoGroupMember (541-596): item.cm_memberships; cm_name (value), cm_owner (when constraint owner=true: emits {owner, name} pairs). cm_group_id not read here.
- Identifier (598-680): item.cm_identifiers; cm_type (regex), cm_identifier (value). No cm_status read, no cm_login.
- Name (682-783): item.cm_names; cm_type, cm_primary_name (default constraint primary=true), cm_given/cm_middle/cm_family/cm_honorific/cm_suffix selected by source_model_claim_value_field ("all" joins given, middle, family).
- CoPersonRole (785-871): item.cm_roles; cm_status (regex 'Active' when a status constraint exists), fields cm_affiliation, cm_cou, cm_title, cm_o, cm_ou ('all' renames cm_ keys without prefix, including cm_status).
- SshKey (873-980): item.cm_sshkeys as strings "type skey [comment]", tokenized on spaces; first token matched against type constraint.
- CoTAndCAgreement (982-1017): item.cm_tandc_agreements; cm_agreement_time, cm_description, cm_status renamed to timestamp, description, status. Always a JSON array.
- UnixClusterAccount (1019-): item.cm_unix_cluster_accounts; cm_description, cm_gecos, cm_home_directory, cm_login_shell, cm_status, cm_uid (the handler special-cases 'uid'), cm_username.
All handlers return silently when the item has no such attribute (has_key guards), so an absent attribute yields no claim, not an error.

Tier differences:
- us-east-2-test: identical to dev (git diff dev..test empty for this file).
- us-east-2-prod: 918 lines, an older script (git diff stat 43+/254- vs dev). Differences that matter (prod QDL:100-184): no no_record_redirect_url and no key-copy block, so a user with no item fails with an unguarded read at `item.'cm_status'` (prod:164) and the group gate compares `s.'cm_group_id' == required_group_id` without to_string (prod:124), the string-vs-number bug dev fixes. Prod partition key read at prod:75-83 from `claims.partition_key_claim_name`. This is already the known promotion gap; it is independent of R5 but means R5 item shape cannot be proven against prod behavior.
- Dev script header (QDL:1-52) contains example credential fields; not copied.

## 4. Mismatches where a Registry 5 item gives a wrong or missing claim or gate result
Fix location: P = DynamoProvisioner; Q = QDL change; B = both/other.

Certain (code shows it):
| # | Mismatch | Effect | Fix |
|---|---|---|---|
| M1 | cm_owner always false (no `owner` on R5 group_members; owners live in owners_group_id group) | CoGroupMember claims with constraint owner=true report owner:false for everybody. Group gate unaffected | P: for each membership, compare the group's owners_group_id membership of this person (load Groups.owners_group or query GroupMembers); no QDL change |
| M2 | cm_o, cm_ou never written (R5 columns organization, department) | CoPersonRole claims for fields o, ou and "all" lose those keys | P: read `organization`, `department`. No QDL change |
| M3 | SSH keys block commented out; SshKeyAuthenticator exists in 5.3.0 | SshKey claims empty for everyone | P: uncomment, use `ssh_keys`; check property exists (needs live run to confirm; code path inferred). No QDL change |
| M4 | T&C block commented out and its property/fields wrong | CoTAndCAgreement claims empty | P: read `t_and_c_agreements`, load terms_and_conditions for description and status (status column exists), agreement_time DateTime to epoch. No QDL change |
| M5 | Unix cluster account block off, no Registry 5 source | UnixClusterAccount claims empty | no fix possible until Registry 5 ships a Unix cluster plugin (matches the planned decision) |
| M6 | AttrMap constraint values for SshKey, CoTAndCAgreement, UnixClusterAccount are not in A5:93-96 | migrated attr maps with those constraints are treated as Identifier type names and silently dropped (never met) | P |
| M7 | Plugin Table permissions array is flat (`entity`, `table` at top level, T5:106-116) but RC reads `$p[$context]` with context 'ui' (RegistryAuthComponent.php:792-798) and LdapConnector/TAndCAgreements wrap under 'ui' | on 5.3.0 the target config pages fail (undefined index 'ui', array return type). Not a claims mismatch but blocks configuring the provisioner | P: wrap in 'ui' (and optionally 'api-ms') |
| M8 | no hasManyPlugins declaration for People, new in 5.3.0 (TableMetaTrait.php:524, used by LdapProvisioners, LdapProvisionersTable.php:95-113) | dynamo_provisioner_keys.person_id has a foreign key to people; hard delete / expunge of a Person has no declared cascade (RC prepareHardDelete requires no foreign keys pointing at the person). Probable failure or orphans on expunge. Mark possible until run | P |
| M9 | Ineligible eligibility is not a delete | A person who is not Active (Suspended, Expired, Locked etc.) keeps an item, with cm_status e.g. "Suspended", empty roles, only All Members group, memberships thin. Gate result is correct (not Active, outside group) | none needed; behavior note. Only Deleted/Archived delete. Expunged ('X') also does not delete in T5:556: possible stale item on hard delete |

Possible (needs live run or data comparison):
| # | Mismatch | Effect | Fix |
|---|---|---|---|
| P1 | cm_group_id and authorization_group_id: R5 group ids vs the id stored in OA4MP cfg | a client's Authorized User Group would refuse everybody if ids changed in the Transmogrify import | B: cutover must map ids (not a QDL change) |
| P2 | Identifier type names and email/name type values (`Types.value` after Transmogrify) | `(I/type)` key templates fail to substitute, claim type constraints (QDL regex on cm_type) match nothing | B |
| P3 | cm_status for non-Active values differs in spelling; QDL only checks "Active" so only matters for any client claim with status other than the Active constraint | none for gates | none |
| P4 | Eligible data removes invalid roles/memberships and suspended identifiers | claims that expected expired roles or all identifiers lose them (R4 returned them with status) | accept, or P: n/a (core filters first) |
| P5 | Saved keys not carried over from R4 (key table renamed and re-keyed on person_id) | first reprovision writes a fresh item over the old one (same key, fine). If a person's computed key changed, old item stays orphaned in DynamoDB | P/B: reprovision all after import; reconcile table |
| P6 | R5 `status()` reads ProvisioningHistoryRecords; 5.3.0 `Identifier.provisioning_target_id` exists (RC schema identifiers) | none for claims | none |
| P7 | R5 sort key written only if non-empty | table with sort key whose template resolves empty would lose the sort attribute; then putItem fails in DynamoDB | P, rare |

## 5. Registry 5 plugin API fit (5.3.0)
Compared with RC app/plugins/LdapConnector (src/Model/Table/LdapProvisionersTable.php, config/plugin.json):
- Signatures match exactly: provision(ProvisioningTarget, string $className, object $data, string $eligibility): array (Ldap:399-404, T5:526-531); status(ProvisioningTarget $cfg, ?int $groupId, ?int $personId): array (Ldap:913-917; T5:625-629, adds defaults, compatible). Return keys status, comment, identifier / timestamp match. Core calls `$this->$pluginModel->provision($t, $provisionedModel, $data, $celigibility)` (RC src/Model/Table/ProvisioningTargetsTable.php:294).
- ProvisionerTrait, setProvisionableModels(['People']) used (T5:54, 118). isProvisionableModel gates Groups out, correct.
- plugin.json: `types.provisioning_target: ["DynamoProvisioners"]` and `schema.tables` in the same format as LdapConnector (config/plugin.json). Config entity comes from the plugin relation `dynamo_provisioner`, as the core `contain($this->getPluginRelations())` expects (ProvisioningTargetsTable.php:~197).
- The 5.3.0 differences that matter: (a) permissions must be under 'ui' (M7); (b) hasManyPlugins for People (M8); (c) `parent::initialize($config)` is called in LdapProvisioners and not in T5; unknown effect, possible; (d) LdapProvisioners declares setAllowLookupPrimaryLink, setRedirectGoal, generateDisplayField, setViewContains/setEditContains/setIndexContains (5.3.0 additions). T5 sets only setEditContains. Missing ones likely only affect UI display. (e) LdapProvisioners has a `localAfterSave`; T5 does not.
- Plugin class DynamoProvisionerPlugin extends BasePlugin; routes registered with `$builder->fallbacks()`. No obvious load blocker. Loading versus 5.3.0 is not proven without running it: possible.
- vendor: T5 `require_once LOCAL . "plugins" . DS . "DynamoProvisioner" . DS . "vendor" . DS . "autoload.php"` (T5:41); vendor directory is committed on the branch (AWS SDK only, per commit 91ed1d9). README says v2.0.0 targets 5.2.0+.

## 6. Configuration and secrets
- R4 (Config/Schema/schema.xml): table co_dynamo_provisioner_targets: id, co_provisioning_target_id (unique), aws_region (C64), aws_access_key_id (C64), aws_secret_access_key (C64), table_name, partition_key, partition_key_template, sort_key, sort_key_template, duplicate_item (L), created, modified. AWS key and secret stored as plain columns, used directly by createClient (T4:130-143). Child tables co_dynamo_provisioner_keys (co_person_id) and co_dynamo_provisioner_attr_maps (attribute, attribute_template, attribute_constraint).
- R5 (config/plugin.json): dynamo_provisioners: provisioning_target_id, aws_region, aws_access_key, aws_secret_key, table_name, partition_key, partition_key_template, sort_key, sort_key_template, duplicate_item. Plain columns, strings of 64. Renamed: aws_access_key_id->aws_access_key, aws_secret_access_key->aws_secret_key. Children dynamo_provisioner_keys (person_id), dynamo_provisioner_attr_maps (dynamo_provisioner_id). All carry Changelog behavior.
- Rebuild after migration: Transmogrify does not know the plugin tables (grep "dynamo" in RC src and plugins/CoreJob found nothing: not found after searching app/src and app/plugins/CoreJob), so the Provisioning Target and its one row of config, the attr map rows, and the credentials need re-entry (or a scripted copy using the column rename above); keys can be dropped and rebuilt by reprovisioning everyone. The AWS IAM user permissions are the same (README: GetItem, Scan, Query, DeleteItem, PutItem, UpdateItem).
- Never copy the credential values into the plan.

## 7. Tests
- origin/main: only empty placeholder files under Test/ (Test/Case/..., Test/Fixture/empty). No tests.
- origin/registry-5: tests/bootstrap.php (finds the CakePHP root and loads cakephp tests bootstrap) and tests/schema.sql (comment lines only). No test cases. No tests on either branch.
- There is no CI definition on either ref either (git ls-tree shows none). The QDL has its own tests (roles/oa4mp-server/tests/qdl/test_authorization_gates.qdl, test_partition_key_copy.qdl per QDL comments), not for item shape.

## Sizing note for the planner
Gap assessment is small: nine certain items, one is configuration UI (M7), one is data (M1/M2) and three are re-enabling blocks (M3/M4/M6). The only QDL-side question is on prod (older script) and is independent of the port. A live end-to-end run (Registry 5 target -> table -> QDL local run with a Registry 5 item) is needed only to confirm the possible items.
