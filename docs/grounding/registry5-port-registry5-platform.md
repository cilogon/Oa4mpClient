# Grounding: Registry 5 platform (checkout <Registry 5 checkout>, branch cilogon-develop)
Paths are relative to the checkout. Extraction only.

## 1. Plugin model
- app/src/Model/Table/PluginsTable.php:39-50 -- three plugin locations:
  `PluginLocationEnum::Core => ['path' => ROOT . DS . 'plugins', 'status' => Active]`,
  `Available => ROOT . DS . 'availableplugins' (Suspended)`, `Local => LOCAL . DS . 'plugins' (Suspended)`.
- app/config/paths.php:99 `define('LOCAL', ROOT . DS . '..' . DS . 'local' . DS);` ; app/config/app.php:92-99 lists the same three dirs ("Local plugins, must be activated").
- app/src/Model/Table/PluginsTable.php:447-475 `syncPluginRegistry()` -- every directory found in those paths becomes a `plugins` row ("Core plugins are inserted as active, others as suspended").
- Activation: PluginsTable.php:84-95 permissions `'activate' => ['platformAdmin'], 'applySchema' => ['platformAdmin'], 'deactivate' => ['platformAdmin']`; app/src/Command/PluginCommand.php:48-56 has options `action` and `plugin`.
- Loading: app/src/Application.php:65-90
  `$activePlugins = $Plugins->find('active')->all();` ... `$loader->addPsr4($p->plugin . '\\', $ppath);` ... `$this->addPlugin($p->plugin);`
  (plugin class expected at `<Plugin>/src/<Plugin>Plugin.php`, e.g. app/plugins/TermsAgreer/src/TermsAgreerPlugin.php:16 `class TermsAgreerPlugin extends BasePlugin`, with routes() at :41-54 `$routes->plugin('TermsAgreer', ['path' => '/terms-agreer'], ... $builder->fallbacks();`).
- Core code reading plugin.json, app/src/Model/Table/PluginsTable.php:
  - :368-382 `$cfg = $this->pluginPath($plugin, 'config' . DS . 'plugin.json'); ... $jcfg = json_decode($json); if(isset($jcfg->$key)) { return $jcfg->$key; }`
  - :279-306 `getPluginModelsByType()`: "Plugins can implement multiple plugin types, and multiple "entry point" models into each type. The index for this configuration is maintained in the plugin's src/config/plugin.json file."
  - :391-... `ruleInUse`: "Convert $type to a table class (eg: "report" to "Reports")" via `Inflector::pluralize(Inflector::classify($type))`.
  - :154 `getPluginSchema()` -> `readPluginConfig($plugin, 'schema')`.
- Types declared in existing plugin.json files (key names under "types"): api, identifier_assignment, enrollment_flow_step, job, normalization, server, external_identity_source, traffic_detour, provisioning_target, ldap_schema, authenticator, organization_source, flange. (plugins/*/config/plugin.json, availableplugins/*/config/plugin.json)
- Full small plugin.json, app/plugins/TermsAgreer/config/plugin.json:1-36:
```
{ "types": { "enrollment_flow_step": [ "AgreementCollectors" ] },
  "schema": { "tables": { "agreement_collectors": {
        "columns": { "id": {}, "enrollment_flow_step_id": {}, "t_and_c_mode": { "type": "string", "size": 2 } },
        "indexes": { "agreement_collectors_i1": { "columns": [ "enrollment_flow_step_id" ] } } },
      "petition_agreements": { "columns": { ...
          "terms_and_conditions_id": { "type": "integer", "foreignkey": { "table": "terms_and_conditions", "column": "id" } },
```
- A plugin with no core type: app/availableplugins/Transmogrify/config/plugin.json:1-2 is `{` `}` (empty object); it has src/Command, src/Service, config/schema/tables.json, no templates. PluginsTable.php:288-293 handles an absent "types" (`$this->llog('debug', "Plugin $plugin->plugin does not have a plugin.json file")` when empty). Core model that uses types: PluggableModelTrait is used by ClustersTable (app/src/Model/Table/ClustersTable.php:21), ServersTable, ProvisioningTargetsTable etc. No core table named "other" found after searching app/src/Model/Table and plugin.json files.

## 2. Plugin anatomy
- app/plugins/CoreServer (types: server): dirs `config/ resources/ src/ templates/ tests/ webroot/ composer.json phpunit.xml.dist README.md`; src/{Controller,Lib/Enum,Model/{Entity,Table}}; templates/<Models>/fields.inc (+ columns.inc for MatchServerAttributes); resources/locales/en_US/core_server.po. app/plugins/TermsAgreer has no tests/ or composer.json.
- app/plugins/CoreServer/composer.json:6-9 `"php": ">=7.2", "cakephp/cakephp": "4.4.*"` (stale in plugin; autoload `"CoreServer\\": "src/"`).
- Table, app/plugins/CoreServer/src/Model/Table/HttpServersTable.php:41-80:
```
class HttpServersTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait; CoLinkTrait; LabeledLogTrait; PermissionsTrait; PrimaryLinkTrait; TableMetaTrait; ValidationTrait;
  $this->addBehavior('Changelog'); $this->addBehavior('Log'); $this->addBehavior('Timestamp');
  $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
  $this->belongsTo('Servers'); $this->setDisplayField('hostname');
  $this->setPrimaryLink('server_id'); $this->setRequiresCO(true);
  $this->setAutoViewVars(['authTypes' => ['type' => 'enum','class' => 'CoreServer.HttpAuthTypeEnum']]);
```
- Schema is declared in plugin.json ("schema.tables", columns/indexes/foreignkey, example above) and applied by SchemaManager: app/src/Model/Table/PluginsTable.php:131,154 `$SchemaManager->applySchemaObject($pSchemaConfig);`; app/src/Lib/Util/SchemaManager.php:85 `applySchemaFile(string $schemaFile, bool $parseOnly=false, bool $diffOnly=false, string $tablePrefix="")` (JSON via json_decode). Transmogrify uses a separate file config/schema/tables.json.
- Controller, app/plugins/CoreServer/src/Controller/HttpServersController.php:32-35 `use App\Controller\StandardPluginController; class HttpServersController extends StandardPluginController { protected array $paginate = ['order' => ['HttpServers.url' => 'asc']];` ; :51-60 beforeRender sets `vv_bc_parent_obj` from `$this->HttpServers->Servers->get($link->value)`.
- Templates: app/plugins/CoreServer/templates/HttpServers/fields.inc:28-45 `$fields = ['url','username','password','auth_type','skip_ssl_verification']; $subnav = ['tabs' => ['Servers', 'CoreServer.HttpServers'], 'action' => [...]]`.
- Locale: app/plugins/CoreServer/resources/locales/en_US/core_server.po:1-24, first entry `msgid "controller.HttpServers"`; core locales in app/resources/locales/en_US/{command,controller,default,enumeration,error,field,information,menu,operation}.po.
- Entities: src/Model/Entity/<Name>.php. Lib/Enum classes under src/Lib/Enum.

## 3. Permissions
- app/src/Lib/Traits/PermissionsTrait.php:43-56 `getPermissions(): array|\Closure` / `setPermissions(array|\Closure $perms)`.
- Declaration, app/plugins/CoreServer/src/Model/Table/HttpServersTable.php:82-96:
```
$this->setPermissions(['ui' => [
  'entity' => ['delete' => false, 'edit' => ['platformAdmin','coAdmin'], 'view' => ['platformAdmin','coAdmin']],
  'table'  => ['add' => ['platformAdmin','coAdmin'], 'index' => ['platformAdmin','coAdmin']]]]);
```
  `true` = any authenticated user (RegistryAuthComponent.php:~500 `elseif($roles === true) { // Any authenticated user is permitted`). TermsAgreer AgreementCollectorsTable.php:110-122 uses `'dispatch' => true, 'display' => true`. PluginsTable.php:90-95 also has `'readOnly' => [...]`.
- Roles, app/src/Controller/Component/RegistryAuthComponent.php:388-413: `authenticatedUser, platformAdmin, coAdmin, coMember, approver, self, platform, privileged, unprivileged` (comment: "$role = "platformAdmin", which corresponds to the variables set, above"). Contexts: 'ui', 'api-ajax', 'api-ms' (:370-374). Other public helpers: isCoOrCouAdmin (:986), isCoMember (:956), isAdminForIdentifier (:817), getPersonID (:756).
- Dynamic logic: setPermissions accepts a Closure, app/src/Model/Table/PetitionsTable.php:188-195
```
$this->setPermissions(function (\Cake\Http\ServerRequest $r, \App\Controller\Component\RegistryAuthComponent $auth, ?int $id, string $context): array {
```
  and calls `$auth->isCoAdmin($coId)` inside (:202-209). Also AuthenticationEventsTable.php:82. Group-membership role: no role named for group membership found after searching RegistryAuthComponent.php, Closure examples (only Petitions, AuthenticationEvents).
- Authenticated user source: RegistryAuthComponent.php:100 `$this->authenticatedUser = $_SERVER['PHP_AUTH_USER'];`, :143 `$auth['external']['user']`.

## 4. Navigation
- Menu permissions are computed in RegistryAuthComponent.php:725-742 `getMenuPermissions()`: keys `platform`, `configuration`, `groups`, `people`.
- Links are hard-coded in templates: app/templates/element/menuPanel.php:296-308 (`['plugin' => null, 'controller' => 'servers', 'action' => 'index', '?' => ['co_id' => $vv_cur_co->id]]`, label `__d('controller','Servers', [2])`); menuPanel.php:130-134 `<li><!-- more links here, including plugins --></li>` inside a `/* Placeholders ... */` PHP comment.
- Other nav files: templates/element/{menuMain,menuTop,menuAction,subnavigation}.php; src/View/Helper/MenuHelper.php (getMenuOrder, getMenuIcon). Plugin-contributed menu hook: not found after searching src/Model/Table/PluginsTable.php, plugins/*/src/*Plugin.php, templates/element/menu*.php for "menu".
- Plugin entries appear under the Pluggable parent's UI (fields.inc `$subnav` tabs, e.g. `'tabs' => ['Servers', 'CoreServer.HttpServers']`).

## 5. Counterparts
- Tables in app/src/Model/Table: Groups, GroupMembers (belongsTo GroupNestings, Groups, People :88-90), GroupNestings, Identifiers (belongsTo ExternalIdentities, Groups, People, Servers, Types ... IdentifiersTable.php:101-108), Names, EmailAddresses, PersonRoles (belongsTo Cous, People, ManagerPeople, SponsorPeople, Types :93-109), Cous, People, Clusters, Servers, TermsAndConditions, TAndCAgreements (belongsTo TermsAndConditions, People, TAndCAgreementsTable.php:64-65), Types.
- TermsAgreer plugin exists (app/plugins/TermsAgreer; type enrollment_flow_step; tables agreement_collectors, petition_agreements); the core TAndCAgreements/TermsAndConditions tables above hold agreements.
- Unix cluster: Clusters table is a pluggable model (ClustersTable.php:21 `use \App\Lib\Traits\PluggableModelTrait;`). No plugin declares type "cluster" in plugin.json. app/plugins/LdapConnector/config/plugin.json:2 `"_comment": "TODO: Add PosixGroupSchemas, PosixAccountSchemas, VoPosixGroupSchemas, and VoPosixAccountSchemas to types.ldap_schema after the Unix Cluster Plugin is implemented."` Unix Cluster plugin: not found after searching src, plugins, availableplugins, config.
- LdapConnector (app/plugins/LdapConnector/config/plugin.json:3-17): types `"provisioning_target": ["LdapProvisioners"]`, `"ldap_schema": ["PersonSchemas","OrganizationalPersonSchemas","InetOrgPersonSchemas","LdapPublicKeySchemas","GroupOfNamesSchemas","EduMemberSchemas","EduPersonSchemas","VoPersonSchemas"]`; table ldap_provisioners columns `provisioning_target_id, server_id, dn_attribute_name, scope_suffix, attr_opts, dn_identifier_type_id`. LdapProvisionersTable.php:44 uses ProvisionerTrait (:52); provisions only `People` and `Groups` (:433).
- DynamoDB provisioner/connector: not found after searching `grep -rli dynamo` over app/src, app/plugins, app/availableplugins, app/config, app/templates, container, local.
- CoreServer server types: app/plugins/CoreServer/config/plugin.json:2-11 `"server": ["HttpServers","LdapServers","MatchServers","Oauth2Servers","SmtpServers","SqlServers"]`; availableplugins/KerberosConnector also declares `server`. ServersController.php:59-64 calls `checkConnectivity` on the plugin table if it exists.
- Outbound HTTP: app/plugins/CoreServer/src/Model/Table/HttpServersTable.php:107-130
```
public function createHttpClient(int $id): Client {  // Cake\Http\Client
  $Client = Client::createFromUrl($httpServer->url);
  if($httpServer->auth_type == HttpAuthTypeEnum::Basic) { ... $Client->setConfig('auth', $authConfig); }
  if(!empty($httpServer->skip_ssl_verification) ...) { $Client->setConfig('ssl_verify_peer', false); ...
```
  Other `Cake\Http\Client` users: OrcidSourcesTable, availableplugins/FederationConnector/.../FederationSourcesTable.php. Oauth2Servers table at plugins/CoreServer/src/Model/Table/Oauth2ServersTable.php; GrantTypesEnum in Lib/Enum.

## 6. Testing
- app/phpunit.xml.dist:1-30: `bootstrap="tests/bootstrap.php"`, suite `app` -> `tests/TestCase/`, FixtureInjector listener, coverage includes `src/` and `plugins/*/src/`; composer.json:59 `"test": "phpunit --colors=always"`.
- app/tests/ has bootstrap.php, Fixture/ (empty), TestCase/{ApplicationTest.php,Controller,Model/Behavior,View}.
- Plugin tests: plugins/CoreServer/{phpunit.xml.dist,tests/bootstrap.php,tests/schema.sql}; plugins/LdapConnector/tests/TestCase/Controller/LdapProvisionersControllerTest.php:
  `use IntegrationTestTrait; protected array $fixtures = ['plugin.LdapConnector.LdapProvisioners'];`
- app/src/Application.php:74 adds PSR-4 `<Plugin>\Test\` -> plugin tests/ dir. app/src/Command/TestCommand.php (options test, datasource, http_server_id, recipient).
- CI workflow files: not found after searching checkout root for .github, .gitlab-ci.yml, .gitlab (only .git, .gitignore, .idea at root). app/phpcs.xml and app/phpstan.neon exist.

## 7. Running locally
- container/ holds only build.sh (491 lines) and registry/{base,mod_auth_openidc}/Dockerfile plus base/{comanage_utils.sh,docker-comanage-entrypoint}. Compose files: not found after searching container/ and checkout root.
- build.sh:149-160,227-274 CILogon additions: `build_cilogon_ecr`, `--cilogon-ecr` ("does not push").
- container/registry/base/Dockerfile:19-20 `ARG PHP_IMAGE_VERSION=8.5.13` / `FROM php:${PHP_IMAGE_VERSION}-apache-bookworm`; :85-87 `WORKDIR $COMANAGE_REGISTRY_DIR` / `COPY app ${COMANAGE_REGISTRY_DIR}/app/`; :91-98 `mkdir -p ${COMANAGE_REGISTRY_DIR}/local/{tmp/...,logs,config}` (no local/plugins created); :134 `ENTRYPOINT ["docker-comanage-entrypoint"]`; env default `COMANAGE_REGISTRY_DIR:-/srv/comanage-registry`.
- Entrypoint: docker-comanage-entrypoint:22-24 `source /usr/local/lib/comanage_utils.sh` / `comanage_utils::exec_apache_http_server "$@"`.
- Database config generated by comanage_utils.sh:387-... (`prepare_database_config`): `'driver' => '${COMANAGE_REGISTRY_DATABASE_DRIVER:-Cake\Database\Driver\Postgres}'`, `'host' => '${COMANAGE_REGISTRY_DATABASE_HOST:-registry-database}'`. Env vars include COMANAGE_REGISTRY_DATABASE{,_HOST,_PORT,_USER,_USER_PASSWORD,_USER_PASSWORD_FILE,_SCHEMA,_DRIVER}, COMANAGE_REGISTRY_NO_DATABASE_CONFIG, _SKIP_SETUP, _SKIP_UPGRADE, _SECURITY_SALT, _VIRTUAL_HOST_FQDN, _ADMIN_{GIVEN_NAME,FAMILY_NAME,USERNAME}.
- Setup, comanage_utils.sh:1028-1055:
```
echo "Running ./bin/cake database..." ; ./bin/cake database
./bin/cake setup --admin-given-name "${COMANAGE_REGISTRY_ADMIN_GIVEN_NAME}" --admin-family-name "${COMANAGE_REGISTRY_ADMIN_FAMILY_NAME}" --admin-username "${COMANAGE_REGISTRY_ADMIN_USERNAME}"
```
  (skipped if `COMANAGE_REGISTRY_SKIP_SETUP`; defaults Registry / Admin / registry.admin at Dockerfile:~123-127.) Source of src/Command: SetupCommand.php, DatabaseCommand.php, PluginCommand.php, UpgradeCommand.php present.
- Web login, comanage_utils.sh:1158-1245 (only when `a2query -m auth_openidc` succeeds; image from container/registry/mod_auth_openidc/Dockerfile:57,73-74 `FROM comanage` / `a2enmod auth_openidc`, default MOD_AUTH_OPENIDC_VERSION 2.4.20.3):
```
OIDCProviderMetadataURL ${COMANAGE_REGISTRY_OIDC_PROVIDER_METADATA_URL}
OIDCRemoteUserClaim ${COMANAGE_REGISTRY_OIDC_REMOTE_USER_CLAIM:-sub}
OIDCClientID ${COMANAGE_REGISTRY_OIDC_CLIENT_ID}   OIDCClientSecret ...   OIDCCryptoPassphrase ...
OIDCRedirectURI https://${COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN}/secure/redirect
<Directory /var/www/html/${COMANAGE_REGISTRY_WEBROOT:-registry}/auth/login> AuthType openid-connect  OIDCUnAuthAction auth
```
  Shibboleth / basic-auth virtual-host config: not found after searching comanage_utils.sh:1158-1245 (only mod_auth_openidc branch). App reads `$_SERVER['PHP_AUTH_USER']` (RegistryAuthComponent.php:100).
- Extra plugin directory: app/config/app.php:92-99 includes `LOCAL . DS . 'plugins' . DS`; LOCAL = `<root>/../local/` = /srv/comanage-registry/local in the image (Dockerfile:91-96). <Registry 5 checkout>/local currently has `config logs tmp`. Dockerfile:87 `COPY app ${COMANAGE_REGISTRY_DIR}/app/` puts app/plugins and app/availableplugins in the image.

## 8. PHP / CakePHP versions
- app/composer.json:8 `"php": ">=8.2"`; :13 `"cakephp/cakephp": "5.4.*"`; :29 `"phpunit/phpunit": "^11.5.50 || ^12.5.8 || ^13.0"`; :25 `"cakephp/cakephp-codesniffer": "^5.3"`. Container PHP 8.5.13 (Dockerfile:19). git log: 67f56edc "CIL-2485 container upgrade PHP to 8.5.13".
