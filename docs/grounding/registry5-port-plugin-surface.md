# Grounding: Oa4mpClient plugin surface (7.0.0, main) for the Registry 5 port

Extraction only; verbatim quotes with file:line. Paths relative to the repo root.

## 1. Data model (Config/Schema/schema.xml, 15 tables, prefix oa4mp_client_)
- co_admin_clients :27 -- `co_id` REFERENCES cm_cos(id) :32-33; `manage_co_group_id` REFERENCES cm_co_groups(id) :35-36; plain cols serverurl, name, issuer, admin_identifier, secret, qdl_claim_source, qdl_claim_process :38-44
- co_named_configs :53 -- admin_id -> co_admin_clients :58
- co_oidc_clients :72 -- admin_id -> co_admin_clients :77; named_config_id -> co_named_configs :87
- co_callbacks :101 -- client_id -> co_oidc_clients :106
- co_ldap_configs :119 -- client_id -> co_oidc_clients :124; admin_id -> co_admin_clients :127
- co_search_attributes :146 -- ldap_id -> co_ldap_configs :151; `<field name="claim_id" type="I"/>` :161 (no constraint)
- co_scopes :172 -- client_id -> co_oidc_clients :177; named_config_id -> co_named_configs :180
- co_email_addresses :198 -- client_id -> oidc_clients :203; admin_id -> admin_clients :206
- dynamo_configs :220 -- client_id :225; admin_id :228; `aws_access_key_id` C(64) :232
- claims :244 -- client_id -> oidc_clients :249
- claim_constraints :263 -- claim_id -> claims :268
- refresh_tokens :277, access_tokens :295 -- client_id -> oidc_clients :282, :300
- authorizations :313 -- client_id :318; `authz_co_group_id` -> cm_co_groups :321-322
- access_controls :337 -- client_id :342; `co_group_id` -> cm_co_groups :345-346
- Only core FKs: cm_cos, cm_co_groups. No co_people FK in the schema.
- schema.xml:22-24: "While this schema mostly works with database prefixes, foreign key constraints must be specified in raw SQL, which needs the prefixed table name."
- Models: all `public $actsAs = array('Containable');` (e.g. Model/Oa4mpClientClaim.php:33); no Changelog behavior on plugin models. Belongs-to core: Model/Oa4mpClientCoAdminClient.php:38-43 `"Co", "ManageCoGroup" => array('className' => 'CoGroup', 'foreignKey' => 'manage_co_group_id')`.

## 2. Controllers, non-standard actions, routes
12 files in Controller/ (11 controllers + Oa4mpClientNamedConfigActions.php trait/helper; Controller/Component/Oa4mpClientAuthzComponent.php). All extend StandardController: `App::uses("StandardController", "Controller");` (e.g. Controller/Oa4mpClientRefreshTokensController.php:30).
- `manage()`: AccessControls:74, AccessTokens:74, Authorizations:75, RefreshTokens:75, CoNamedConfigs:279
- `delegate($coId)`: CoAdminClients:188
- `edit_scopes()`: CoScopes:73
- Claims/CoCallbacks/CoOidcClients override add/edit with data-building helpers (e.g. CoOidcClients addDataFromPost:646, editDataForStoredClient:690, setAddFormData:772, verifyRequestedId:1021)
- Every controller overrides `isAuthorized()` and `parseCOID($data = null)`.
- Routes: none. `grep Router::` finds only URL generation, e.g. Controller/Oa4mpClientClaimsController.php:448 "Name the plugin and the controller. Without them Router::url resolves..."; no Config/routes.php (Config/ holds only Schema/).
- Console: Console/Command/Oa4mpSmokeShell.php, Oa4mpTestShell.php

## 3. Registry 4 core facilities used
Plugin hooks:
- Model/Oa4mpClient.php:30 `public $cmPluginType = "other";`
- Model/Oa4mpClient.php:39-58 `public function cmPluginMenus()` returns `"cmp" => array(_txt('pl.oa4mp_client.menu.admin_clients.cmp') => array('controller' => 'oa4mp_client_co_admin_clients', 'action' => 'index'), ...)`, `"coconfig" => array(... 'icon' => 'settings_applications')`, and conditionally `"comain"` (:44-51, :146-152)
- Menu gating reads session: `$coPersonId = CakeSession::read('Auth.User.co_person_id');` Model/Oa4mpClient.php:53
- No cmPluginHasMany found.
Controller/auth:
- Controller/Oa4mpClientCoOidcClientsController.php:261 `protected function calculateImpliedCoId($data = null)`; :975 parseCOID calls it (:983)
- CoAdminClientsController.php:90-95 "Circumvent the StandardController and AppController logic for determining the current CO ... `$this->cur_co = null;`"
- Roles: `$roles = $this->Role->calculateCMRoles();` (CoAdminClients:278 and ten other sites); `$this->Role->isCoGroupMember($coPersonId, $client['Oa4mpClientAccessControl']['co_group_id'])` CoOidcClients:902; component Controller/Component/Oa4mpClientAuthzComponent.php:32 `public $components = array("Session", "Role");`
- Permissions array: CoAdminClients:~283 `$p['add'] = $roles['cmadmin'];`; delegate :`$p['delegate'] = $roles['cmadmin'] || $roles['coadmin'];`
- Env-var gate: CoAdminClients:270 `getenv('COMANAGE_REGISTRY_OA4MP_ADMIN_USERS')`
Core models via ClassRegistry / association chains:
- Model/Oa4mpClient.php:78 `ClassRegistry::init('CoPerson')` with `$args['contain'] = 'CoGroupMember';` (:81); :184 `ClassRegistry::init('CoGroup')`; :222 `ClassRegistry::init('CoPerson')`
- Model/Oa4mpClient.php:225 `$CoPerson->idsForIdentifier($username, null, true)`; :239 raw join on `cos`, `Co.name = DEF_COMANAGE_CO_NAME`, `TemplateableStatusEnum::Active`; :191 "The join bypasses ChangelogBehavior, so exclude those rows by hand." with `CoGroupMember.deleted IS NOT TRUE`, `co_group_member_id IS NULL`; `GroupEnum::Admins`, `StatusEnum::Active`
- CoOidcClients:788 `...Oa4mpClientCoAdminClient->Co->CoPerson->EmailAddress->find('all', ...)`; `EmailAddressEnum::Official` :793; :808 `->Co->CoGroup->adminCoGroupId(...)`; :827 `->Co->CoGroup->CoGroupMember->find(...)`
- Model/Oa4mpClientCoSearchAttribute.php:143 `ClassRegistry::init('CoService')`; :232,:393-535 `'source_model' => 'CoGroupMember' | 'Identifier' | 'EmailAddress'`
- LDAP provisioner: Model/Oa4mpClientCoSearchAttribute.php:555 `$args['contain'] = array('CoLdapProvisionerTarget' => array('CoLdapProvisionerAttribute'));` :560-561 `'CoLdapProvisionerTarget' => array('className' => 'LdapProvisioner.CoLdapProvisionerTarget'`; :578 compares `['serverurl']` with the plugin's LDAP config; comment :79-81 cites "Model/CoLdapProvisionerTarget.php lines 692-718"
- Model/Oa4mpClientOa4mpServer.php:2740-2748 `ClassRegistry::init('CoProvisioningTarget'); ->bindModel(array('hasOne' => array('CoLdapProvisionerTarget' => array('className' => 'LdapProvisioner.CoLdapProvisionerTarget', 'foreignKey' => 'co_provisioning_target_id'...`
- Localization: `_txt('pl.oa4mp_client.menu.coconfig')`; Lib/lang.php keys like `'ct.oa4mp_client_access_tokens.1' => 'Access Token'` :40; Lib/enum.php present.
- Not found in plugin code: UnixClusterAccount, CoTAndCAgreement, Cou (as model), CoExtendedType, CmpEnrollmentConfiguration, Name, CoPersonRole, a DynamoProvisioner plugin (Dynamo is the plugin's own table dynamo_configs, Model/Oa4mpClientDynamoConfig.php:62-74 validates aws_region/aws_access_key_id/aws_secret_access_key).
- HTTP: Model/Oa4mpClientOa4mpServer.php:28 `App::uses("HttpSocket", "Network/Http");`; `$http = new HttpSocket();` at :1501, :1560, :2232, :3141. Core Server/HttpServer models not used; server URL is the plugin's `serverurl` column (schema.xml:38).
- Env: `COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT` Model/Oa4mpClientOa4mpServer.php:1909-1910, CoAdminClients:126.
- Loose coupling: Model/Oa4mpClientOa4mpServer.php:1698 `$request['header']['Content-Type'] = 'application/json; charset=UTF-8';`

## 4. View layer
- 25 .ctp entries (13 regular files, 12 are symlinks into core, e.g. `View/Oa4mpClientClaims/add.ctp -> ../../../../../app/View/Standard/add.ctp`, `CoScopes/edit_scopes.ctp -> .../app/View/Standard/edit.ctp`; 20 symlinks total under View/) + 15 .inc files in 10 view dirs; Elements, Helper, Layouts empty. Regular-file lines: 4972 (wc over symlinks counts 7020 incl. core targets).
- Largest: View/Oa4mpClientClaims/fields.inc 1303; CoAdminClients/fields.inc 601; CoNamedConfigs/fields.inc 360; each tabs.inc 256; largest .ctp Authorizations/manage.ctp 220, CoNamedConfigs/index.ctp 187, CoOidcClients/index.ctp 180.
- tabs.inc is included by path at render: View/Oa4mpClientAuthorizations/manage.ctp:57-59 `if(file_exists(APP . "Plugin/" . $this->plugin . "/View/Oa4mpClientAuthorizations/tabs.inc")) { include(APP . "Plugin/" . ...` `elseif(file_exists(LOCAL . "Plugin/" ...`. Referenced from 8 .ctp files (manage.ctp and fields.inc/tabs wrappers). tabs.inc builds a nav with `$this->Html->link(_txt('pl.oa4mp_client_co_named_config.tab.name'), array('plugin' => 'oa4mp_client', 'controller' => 'oa4mp_client_co_named_configs', 'action' => 'manage', 'clientid' => $vv_client_id), array('class' => 'nav-link spin'))` (Oa4mpClientClaims/tabs.inc tail).
- Inline `<script type="text/javascript">` blocks in 12 view files (e.g. CoOidcClients/index.ctp:69, Claims/fields.inc:325).
- Registry hook functions: View/Oa4mpClientCoOidcClients/index.ctp:71 `function js_local_onload() { new ClipboardJS('.copybtn'); }`; View/Oa4mpClientCoNamedConfigs/fields.inc:46-49 `function js_local_onload() { var visible = $("#oa4mp_co_named_configs_scope_adhoc").find("li:visible").length; ...`
- Server-to-JS data: View/Oa4mpClientClaims/fields.inc:325-329 `const oa4mpOptionSets = <?php print $optionSetsJson; ?>; const oa4mpConstraint0Texts = ...; const oa4mpSourceModelConfigs = ...; const STANDARD_CLAIMS = ["sub","iss","aud",...`
- Form markup follows Registry 4 field-list idiom: fields.inc:90 `<ul id="..." class="fields form-list form-list-admin">` with `<div class="field-name"><div class="field-title">` and `$this->Form->label(...)`.
- webroot/: css, img, js.

## 5. Size (wc -l)
- Model/: 6135 total (18 files): OA4MPServer 3318, CoSearchAttribute 868, CoOidcClient 362, DynamoConfig 212, Oa4mpClient 254, CoCallback 176, others 57-130
- Controller/: 5575 total (12 files); CoOidcClients 1049, Claims 966, CoNamedConfigs 900, CoCallbacks 625, CoScopes 361, AccessControls 359, CoAdminClients 309, Authorizations 292, AccessTokens 284, RefreshTokens 259, NamedConfigActions 164
- View/: 4972 lines in regular files (13 .ctp + 15 .inc; 20 symlinks to core app/View/Standard)
- Lib/lang.php: 586
- Test/ (all .php): 25480; Test/Case/Model/ClaimCfgDriftTest.php 1782; Test/Case/Controller/ValidateBeforeServerWriteTest.php 1993

## 6. Test suite
- Test/run.sh:1-6 "Single entry command for the Oa4mpClient hermetic test suite ... Brings up a real COmanage Registry + Postgres with the plugin-under-test overlaid, creates the schema via Registry's native `cake database` (which applies the overlaid plugin's schema.xml), runs the thin-runner test suite"
- Test/run.sh:115 `./Console/cake Oa4mpClient.Oa4mp_test` (Console/Command/Oa4mpTestShell.php); schema check "schema.xml declares 15 tables, each once"
- Registry image: Test/docker/docker-compose.yml:38 `image: ${OA4MP_TEST_REGISTRY_IMAGE:-ghcr.io/cilogon/comanage-registry:latest}`; DB postgres digest-pinned (:16)
- Plugin overlaid "over the image's bundled released copy at app/Plugin/Oa4mpClient" (docker-compose.yml:5)
- 56 *Test.php files under Test/Case (dirs Config, Controller, Lib, LiveServer, Model, View); 562 `function test` methods.
- Workflows: .github/workflows/hermetic-tests.yml ("Hermetic suite" job runs `Test/run.sh`, plus a "Secret scan" job); live-server-tests.yml (cron `0 7 * * *` + workflow_dispatch, runs `Test/run-live.sh`). Test/run-live.sh is the live tier.
- Hermetic tier never sends HTTP (Model/Oa4mpClientOa4mpServer.php:3244: "the hermetic test tier must never make an HTTP request").

## 7. Installation and deployment statements
- README.md:23-28 "## Installation  Install this plugin as you would any other COmanage Registry plugin: place it in the Registry's plugin directory and enable it from the Registry's plugin management interface. See the COmanage Registry documentation for general plugin installation, and the internal operational runbooks for the CILogon-specific Admin client and claim-source setup."
- README.md:3-6 "lets CO administrators and delegated group members create and manage OIDC clients registered with an OA4MP OpenID Provider (OP) ... keeps each client in step with its representation on the OA4MP server."
- README.md:19-21 internal runbooks (Admin client, DynamoProvisioner target) live in a private repo, not here.
- CHANGELOG.md:5 `## 7.0.0 (2026-11-16)`; top entries concern #85 confirm-page layout, #80 `COMANAGE_REGISTRY_OA4MP_ADMIN_USERS` flag, #78 main-menu link, #67 reserved claim `cilogon_<key claim>` with `dynamodb_claims.qdl` "ships separately".
- docs/runbooks/oa4mp-extras-pre-deploy-snapshot.md (only runbook in repo): "The plugin stores whatever the OA4MP server reports outside its known-keys list in `oa4mp_server_extra`, and refreshes that column from the server every time a client is verified."
- Test image bundles the plugin: docker-compose.yml:5; Registry image comes from CILogon's GHCR build.
- External systems: OA4MP server over HTTP JSON (HttpSocket; per-admin `serverurl`, `admin_identifier`, `secret`, schema.xml:38-42); LDAP (co_ldap_configs, matched against the core LdapProvisioner target's serverurl); DynamoDB (dynamo_configs with aws_region/key columns, QDL claim script paths `qdl_claim_source`/`qdl_claim_process`).

## Prior plan's Open Questions (input doc, lines 786-800), quoted
- "1. **Base controller inheritance**: Does Registry 5.x have a `StandardController` equivalent? - **Resolution**: Yes, standard CRUD controllers inherit from `App\Controller\StandardController` ..."
- "2. **Authorization component** ... Implemented at the Controller layer by returning `'authz'` from `willHandleAuth()` and implementing a custom `calculatePermission()` method using `RegistryAuthComponent`."
- "3. **Database migrations** ... Schema definition is declared in `config/plugin.json` schema metadata block instead of Phinx migration scripts, and core `SchemaManager` ..."
- "4. **Required traits** ... `Timestamp` behavior ... `PrimaryLinkTrait`"
- 8 of the tabs.inc files are also symlinks (one 256-line tabs.inc is shared across controllers; 'find View -type l' lists 20 symlinks total).
