<?php
/**
 * COmanage Registry Oa4mpClient Plugin Tables Test
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         Oa4mpClient v8.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace Oa4mpClient\Test\TestCase\Model\Table;

use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Cake\Utility\Inflector;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The plugin's tables and entities, without writing to the database: every
 * declared table has a table class whose associations Registry's rules can
 * follow, posted data cannot set ids, parent keys or server-owned fields,
 * secrets are never rendered, and the 7.0.0 validation rules hold.
 */
class PluginTablesTest extends TestCase
{
  /**
   * For each table below the Admin client: its parent keys, and one setting
   * posted data may change, with an old and a new value.
   */
  private const CHILDREN = [
    'Oa4mpDefaultDynamoConfigs' => [['oa4mp_admin_client_id'], 'table_name', 'registry', 'other'],
    'Oa4mpNamedConfigs' => [['oa4mp_admin_client_id'], 'config_name', 'One', 'Two'],
    'Oa4mpOidcClients' => [['oa4mp_admin_client_id'], 'name', 'One', 'Two'],
    'Oa4mpCallbacks' => [['oa4mp_oidc_client_id'], 'url', 'https://a.example.org/cb', 'https://b.example.org/cb'],
    'Oa4mpScopes' => [['oa4mp_oidc_client_id', 'oa4mp_named_config_id'], 'scope', 'openid', 'email'],
    'Oa4mpEmailAddresses' => [['oa4mp_oidc_client_id'], 'mail', 'a@example.org', 'b@example.org'],
    'Oa4mpAccessTokens' => [['oa4mp_oidc_client_id'], 'is_jwt', false, true],
    'Oa4mpRefreshTokens' => [['oa4mp_oidc_client_id'], 'token_lifetime', 100, 200],
    'Oa4mpAuthorizations' => [['oa4mp_oidc_client_id'], 'require_active', false, true],
    'Oa4mpAccessControls' => [['oa4mp_oidc_client_id'], 'group_id', 3, 4],
    'Oa4mpDynamoConfigs' => [['oa4mp_oidc_client_id'], 'table_name', 'registry', 'other'],
    'Oa4mpClaims' => [['oa4mp_oidc_client_id'], 'claim_name', 'one', 'two'],
    'Oa4mpClaimConstraints' => [['oa4mp_claim_id'], 'constraint_value', 'one', 'two'],
  ];

  /**
   * A plugin table, loaded the way Registry loads a plugin model.
   *
   * @param string $alias Table alias, without the plugin prefix.
   * @return Table
   */
  private function table(string $alias): Table
  {
    return $this->getTableLocator()->get('Oa4mpClient.' . $alias);
  }

  /**
   * The tables config/plugin.json declares, keyed by name.
   *
   * @return array<string, array<string, mixed>>
   */
  private static function declaredTables(): array
  {
    $json = file_get_contents(dirname(__DIR__, 4) . '/config/plugin.json');

    return json_decode((string)$json, true, flags: JSON_THROW_ON_ERROR)['schema']['tables'];
  }

  /**
   * One data set per table below the Admin client.
   *
   * @return array<string, array<int, string>>
   */
  public static function childProvider(): array
  {
    $sets = [];

    foreach (array_keys(self::CHILDREN) as $alias) {
      $sets[$alias] = [$alias];
    }

    return $sets;
  }

  /**
   * Every declared table has a table class of this plugin, and every foreign
   * key column has an association whose property is the column name without
   * "_id". Registry's rule builder looks each one up that way on every save
   * from a page, and fails the save with an exception when one is missing.
   */
  public function testEveryForeignKeyHasAnAssociationRegistryCanFollow(): void
  {
    $this->assertSame(
      array_merge(['Oa4mpAdminClients'], array_keys(self::CHILDREN)),
      array_map(fn($t) => Inflector::camelize($t), array_keys(self::declaredTables())),
      'every declared table is covered here, and nothing else'
    );

    foreach (self::declaredTables() as $name => $config) {
      $table = $this->table(alias: Inflector::camelize($name));

      $this->assertStringStartsWith('Oa4mpClient\\Model\\Table\\', get_class($table), "$name has no table class");
      $this->assertSame($name, $table->getTable());

      $changelogKey = Inflector::singularize($name) . '_id';

      foreach (array_keys($config['columns']) as $column) {
        if ($column === $changelogKey || !str_ends_with($column, '_id')) {
          continue;
        }

        $this->assertNotNull(
          $table->associations()->getByProperty(substr($column, 0, -3)),
          "$name.$column has no association with property " . substr($column, 0, -3)
        );
      }
    }
  }

  /**
   * The properties the adapter reads are the properties the tables'
   * associations load into, to the table they name.
   */
  public function testTheAdapterReadsTheTablesAssociationProperties(): void
  {
    $sets = [
      'Oa4mpAdminClients' => EntityAdapter::ADMIN_PROPERTIES,
      'Oa4mpNamedConfigs' => EntityAdapter::NAMED_CONFIG_PROPERTIES,
      'Oa4mpOidcClients' => EntityAdapter::CLIENT_PROPERTIES,
      'Oa4mpClaims' => EntityAdapter::CLAIM_PROPERTIES,
    ];

    foreach ($sets as $alias => $properties) {
      $table = $this->table(alias: $alias);

      foreach ($properties as $property => $target) {
        $association = $table->associations()->getByProperty($property);

        $this->assertNotNull($association, "$alias has no association with property $property");
        $this->assertSame($target, $association->getAlias(), "$alias.$property loads the wrong table");
      }
    }
  }

  /**
   * Registry 5 carries no LDAP claim sourcing, so the plugin has no table
   * for LDAP configurations or Search attributes, in its schema or in the
   * database.
   */
  public function testNoTableForLdapConfigurationOrSearchAttributes(): void
  {
    $pattern = '/ldap|search_attribute/i';

    $this->assertSame([], preg_grep($pattern, array_keys(self::declaredTables())));

    $existing = ConnectionManager::get('test')->getSchemaCollection()->listTables();
    $this->assertSame([], array_values(preg_grep($pattern, preg_grep('/oa4mp/', $existing))));
    $this->assertSame([], glob(dirname(__DIR__, 4) . '/src/Model/{Table,Entity}/*{Ldap,SearchAttribute}*', GLOB_BRACE));
  }

  /**
   * Posted data cannot set a record's id or the key of its parent, on a new
   * record or a stored one, while the record's settings still take posted
   * values.
   */
  #[DataProvider('childProvider')]
  public function testPostedIdsAndParentKeysAreIgnored(string $alias): void
  {
    [$parentKeys, $field, $old, $new] = self::CHILDREN[$alias];
    $table = $this->table(alias: $alias);

    $posted = ['id' => 99, $field => $new];

    foreach ($parentKeys as $key) {
      $posted[$key] = 98;
    }

    $created = $table->newEntity($posted, ['validate' => false]);
    $this->assertNull($created->id);

    foreach ($parentKeys as $key) {
      $this->assertNull($created->get($key), "a new $alias took a posted $key");
    }

    $this->assertSame($new, $created->get($field));

    $stored = $table->newEmptyEntity();
    $stored->patch(['id' => 7, $field => $old], ['guard' => false]);

    foreach ($parentKeys as $key) {
      $stored->set($key, 8, ['guard' => false]);
    }

    $stored->setNew(false);
    $stored->clean();

    $table->patchEntity($stored, $posted, ['validate' => false]);

    $this->assertSame(7, $stored->id);

    foreach ($parentKeys as $key) {
      $this->assertSame(8, $stored->get($key), "a stored $alias took a posted $key");
    }

    $this->assertSame($new, $stored->get($field));
  }

  /**
   * The values only the OA4MP server sets, the client identifier and the
   * extra settings, cannot be posted.
   */
  public function testServerOwnedClientFieldsAreIgnored(): void
  {
    $client = $this->table(alias: 'Oa4mpOidcClients')->newEntity([
      'name' => 'Posted',
      'oa4mp_identifier' => 'cilogon:/client_id/posted',
      'oa4mp_server_extra' => '{"posted": true}',
    ], ['validate' => false]);

    $this->assertSame('Posted', $client->name);
    $this->assertNull($client->oa4mp_identifier);
    $this->assertNull($client->oa4mp_server_extra);
  }

  /**
   * No secret appears when an entity is rendered as JSON or as an array:
   * the Admin client secret and the AWS secret key of either kind of
   * DynamoDB configuration.
   */
  public function testSecretsAreNotRendered(): void
  {
    $secrets = [
      'Oa4mpAdminClients' => 'secret',
      'Oa4mpDefaultDynamoConfigs' => 'aws_secret_access_key',
      'Oa4mpDynamoConfigs' => 'aws_secret_access_key',
    ];

    foreach ($secrets as $alias => $field) {
      $entity = $this->table(alias: $alias)->newEmptyEntity();
      $entity->patch([$field => 'not-a-real-secret', 'table_name' => 'registry'], ['guard' => false]);

      $this->assertSame('not-a-real-secret', $entity->get($field), "$alias does not hold $field");

      $json = json_encode($entity, JSON_THROW_ON_ERROR);
      $this->assertStringNotContainsString($field, $json, "$alias renders $field");
      $this->assertStringNotContainsString('not-a-real-secret', $json, "$alias renders the value of $field");
      $this->assertArrayNotHasKey($field, $entity->toArray(), "$alias puts $field in its array");
    }
  }

  /**
   * A refresh token lifetime of one year or more fails validation, as in
   * 7.0.0; anything from zero to just under a year passes.
   */
  public function testRefreshTokenLifetimeIsUnderOneYear(): void
  {
    $table = $this->table(alias: 'Oa4mpRefreshTokens');

    foreach ([31536001, 31536000, '31536001', -1] as $lifetime) {
      $errors = $table->newEntity(['token_lifetime' => $lifetime])->getErrors();
      $this->assertArrayHasKey('token_lifetime', $errors, "a lifetime of $lifetime passed");
    }

    foreach ([0, 1296000, 31535999, '1296000'] as $lifetime) {
      $errors = $table->newEntity(['token_lifetime' => $lifetime])->getErrors();
      $this->assertArrayNotHasKey('token_lifetime', $errors, "a lifetime of $lifetime failed");
    }
  }

  /**
   * Surrounding spaces are trimmed from URLs before they are validated, so
   * a pasted URL validates and is kept trimmed.
   */
  public function testUrlsAreTrimmedBeforeValidation(): void
  {
    $client = $this->table(alias: 'Oa4mpOidcClients')
      ->newEntity(['home_url' => "  https://app.example.org/ \n"]);
    $this->assertSame('https://app.example.org/', $client->home_url);
    $this->assertArrayNotHasKey('home_url', $client->getErrors());

    $callback = $this->table(alias: 'Oa4mpCallbacks')
      ->newEntity(['url' => ' https://app.example.org/callback ']);
    $this->assertSame('https://app.example.org/callback', $callback->url);
    $this->assertArrayNotHasKey('url', $callback->getErrors());

    $authorization = $this->table(alias: 'Oa4mpAuthorizations')->newEntity([
      'authz_group_redirect_url' => ' https://app.example.org/a ',
      'require_active_redirect_url' => ' https://app.example.org/b ',
      'no_record_redirect_url' => ' https://app.example.org/c ',
    ]);
    $this->assertSame('https://app.example.org/a', $authorization->authz_group_redirect_url);
    $this->assertSame('https://app.example.org/b', $authorization->require_active_redirect_url);
    $this->assertSame('https://app.example.org/c', $authorization->no_record_redirect_url);
    $this->assertSame([], $authorization->getErrors());
  }

  /**
   * Callback URLs follow the 7.0.0 rules: no wildcards, only the
   * out-of-band URNs, no schemes that cannot take a redirect, and private-use
   * schemes only as reversed domain names.
   */
  public function testCallbackUrlRules(): void
  {
    $table = $this->table(alias: 'Oa4mpCallbacks');

    $valid = [
      'https://app.example.org/callback',
      'http://localhost:8080/cb',
      'urn:ietf:wg:oauth:2.0:oob',
      'org.example.app:/callback',
    ];

    foreach ($valid as $url) {
      $this->assertArrayNotHasKey('url', $table->newEntity(['url' => $url])->getErrors(), "$url was refused");
    }

    $invalid = [
      'https://*.example.org/callback',
      'urn:example:other',
      'ftp://files.example.org/cb',
      'Not A Domain:/callback',
      'no-scheme-at-all',
    ];

    foreach ($invalid as $url) {
      $this->assertArrayHasKey('url', $table->newEntity(['url' => $url])->getErrors(), "$url was accepted");
    }
  }

  /**
   * The remaining 7.0.0 field rules: an unknown scope, an unknown AWS
   * region, a Named configuration that is not JSON, and an email address
   * that is not one all fail; required settings are required on create.
   */
  public function testFieldRules(): void
  {
    $this->assertArrayHasKey(
      'scope',
      $this->table(alias: 'Oa4mpScopes')->newEntity(['scope' => 'offline_access'])->getErrors()
    );
    $this->assertArrayNotHasKey(
      'scope',
      $this->table(alias: 'Oa4mpScopes')->newEntity(['scope' => 'org.cilogon.userinfo'])->getErrors()
    );

    foreach (['Oa4mpDefaultDynamoConfigs', 'Oa4mpDynamoConfigs'] as $alias) {
      $errors = $this->table(alias: $alias)->newEntity(['aws_region' => 'us-nowhere-9'])->getErrors();

      $this->assertArrayHasKey('aws_region', $errors);

      foreach (['aws_access_key_identifier', 'aws_secret_access_key', 'table_name', 'partition_key'] as $required) {
        $this->assertArrayHasKey($required, $errors, "$alias does not require $required");
      }

      $this->assertArrayNotHasKey('sort_key', $errors);
    }

    $this->assertArrayHasKey(
      'config',
      $this->table(alias: 'Oa4mpNamedConfigs')->newEntity(['config_name' => 'x', 'config' => '{not json'])->getErrors()
    );
    $this->assertArrayNotHasKey(
      'config',
      $this->table(alias: 'Oa4mpNamedConfigs')->newEntity(['config_name' => 'x', 'config' => '{"a": 1}'])->getErrors()
    );

    $this->assertArrayHasKey(
      'mail',
      $this->table(alias: 'Oa4mpEmailAddresses')->newEntity(['mail' => 'not an address'])->getErrors()
    );

    $errors = $this->table(alias: 'Oa4mpOidcClients')->newEntity([])->getErrors();

    foreach (['name', 'home_url', 'proxy_limited'] as $required) {
      $this->assertArrayHasKey($required, $errors, "an OIDC client does not require $required");
    }

    $errors = $this->table(alias: 'Oa4mpClaims')->newEntity([])->getErrors();

    foreach (['claim_name', 'source_model', 'source_model_claim_value_field', 'claim_value_json_format'] as $required) {
      $this->assertArrayHasKey($required, $errors, "a claim does not require $required");
    }
  }

  /**
   * An Admin client setting that is given may not be blank or malformed,
   * while the bare record Registry creates with a new Server stays valid.
   */
  public function testAdminClientSettingsAreValidatedWhenGiven(): void
  {
    $table = $this->table(alias: 'Oa4mpAdminClients');

    $this->assertSame([], $table->newEntity(['server_id' => 5])->getErrors());

    $errors = $table->getValidator()->validate([
      'serverurl' => 'not a url',
      'issuer' => '',
      'admin_identifier' => '',
      'secret' => '',
      'mail' => 'not an address',
    ], false);

    foreach (['serverurl', 'issuer', 'admin_identifier', 'secret', 'mail'] as $field) {
      $this->assertArrayHasKey($field, $errors, "a bad $field passed");
    }
  }
}
