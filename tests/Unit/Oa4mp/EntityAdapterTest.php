<?php
/**
 * COmanage Registry Oa4mpClient Plugin Entity Adapter Test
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

namespace Oa4mpClient\Test\Unit\Oa4mp;

use Cake\ORM\Entity;
use InvalidArgumentException;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every Parity fixture, rebuilt as Registry 5 entities, adapts back to the
 * Registry 4 arrays the fixture holds, and so marshals to the request
 * Registry 4 recorded.
 *
 * The entities are plain Cake entities holding the Registry 5 columns that
 * config/plugin.json declares, so this runs without the Registry
 * application. Each Registry 4 key is mapped to a Registry 5 column below,
 * independently of the adapter, and every column named here must exist in
 * config/plugin.json.
 */
class EntityAdapterTest extends TestCase
{
  /**
   * Registry 4 key => Registry 5 column, per table. Null marks a Registry 4
   * key with no Registry 5 column, which the fixtures hold as null.
   */
  private const COLUMNS = [
    'oa4mp_admin_clients' => [
      'id' => 'id',
      'co_id' => null,
      'manage_co_group_id' => 'manage_group_id',
      'serverurl' => 'serverurl',
      'name' => null,
      'issuer' => 'issuer',
      'admin_identifier' => 'admin_identifier',
      'qdl_claim_source' => 'qdl_claim_source',
      'qdl_claim_process' => 'qdl_claim_process',
    ],
    'oa4mp_default_dynamo_configs' => [
      'id' => 'id',
      'client_id' => null,
      'admin_id' => 'oa4mp_admin_client_id',
      'aws_region' => 'aws_region',
      'aws_access_key_id' => 'aws_access_key_identifier',
      'aws_secret_access_key' => 'aws_secret_access_key',
      'table_name' => 'table_name',
      'partition_key' => 'partition_key',
      'partition_key_template' => 'partition_key_template',
      'partition_key_claim_name' => 'partition_key_claim_name',
      'sort_key' => 'sort_key',
      'sort_key_template' => 'sort_key_template',
    ],
    'oa4mp_dynamo_configs' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'admin_id' => null,
      'aws_region' => 'aws_region',
      'aws_access_key_id' => 'aws_access_key_identifier',
      'aws_secret_access_key' => 'aws_secret_access_key',
      'table_name' => 'table_name',
      'partition_key' => 'partition_key',
      'partition_key_template' => 'partition_key_template',
      'partition_key_claim_name' => 'partition_key_claim_name',
      'sort_key' => 'sort_key',
      'sort_key_template' => 'sort_key_template',
    ],
    'oa4mp_named_configs' => [
      'id' => 'id',
      'admin_id' => 'oa4mp_admin_client_id',
      'config_name' => 'config_name',
      'description' => 'description',
      'config' => 'config',
    ],
    'oa4mp_scopes' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'named_config_id' => 'oa4mp_named_config_id',
      'scope' => 'scope',
    ],
    'oa4mp_oidc_clients' => [
      'id' => 'id',
      'admin_id' => 'oa4mp_admin_client_id',
      'oa4mp_identifier' => 'oa4mp_identifier',
      'name' => 'name',
      'home_url' => 'home_url',
      'error_url' => 'error_url',
      'proxy_limited' => 'proxy_limited',
      'refresh_token_lifetime' => null,
      'public_client' => 'public_client',
      'named_config_id' => 'oa4mp_named_config_id',
      'oa4mp_server_extra' => 'oa4mp_server_extra',
    ],
    'oa4mp_access_controls' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'co_group_id' => 'group_id',
    ],
    'oa4mp_access_tokens' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'is_jwt' => 'is_jwt',
    ],
    'oa4mp_authorizations' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'authz_co_group_id' => 'authz_group_id',
      'require_active' => 'require_active',
      'authz_group_redirect_url' => 'authz_group_redirect_url',
      'require_active_redirect_url' => 'require_active_redirect_url',
      'no_record_redirect_url' => 'no_record_redirect_url',
    ],
    'oa4mp_refresh_tokens' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'token_lifetime' => 'token_lifetime',
    ],
    'oa4mp_email_addresses' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'admin_id' => null,
      'mail' => 'mail',
    ],
    'oa4mp_callbacks' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'url' => 'url',
    ],
    'oa4mp_claims' => [
      'id' => 'id',
      'client_id' => 'oa4mp_oidc_client_id',
      'claim_name' => 'claim_name',
      'source_model' => 'source_model',
      'source_model_claim_value_field' => 'source_model_claim_value_field',
      'claim_value_selection' => 'claim_value_selection',
      'claim_value_json_format' => 'claim_value_json_format',
      'claim_multiple_value_serialization' => 'claim_multiple_value_serialization',
      'claim_value_string_serialization_delimiter' => 'claim_value_string_serialization_delimiter',
    ],
    'oa4mp_claim_constraints' => [
      'id' => 'id',
      'claim_id' => 'oa4mp_claim_id',
      'constraint_field' => 'constraint_field',
      'constraint_value' => 'constraint_value',
    ],
  ];

  /**
   * The client's one-to-one records: Registry 4 key => [Registry 5
   * property, table].
   */
  private const CLIENT_ONE = [
    'Oa4mpClientAccessControl' => ['oa4mp_access_control', 'oa4mp_access_controls'],
    'Oa4mpClientAccessToken' => ['oa4mp_access_token', 'oa4mp_access_tokens'],
    'Oa4mpClientAuthorization' => ['oa4mp_authorization', 'oa4mp_authorizations'],
    'Oa4mpClientRefreshToken' => ['oa4mp_refresh_token', 'oa4mp_refresh_tokens'],
    'Oa4mpClientCoNamedConfig' => ['oa4mp_named_config', 'oa4mp_named_configs'],
    'Oa4mpClientDynamoConfig' => ['oa4mp_dynamo_config', 'oa4mp_dynamo_configs'],
  ];

  /**
   * The client's one-to-many records, apart from claims.
   */
  private const CLIENT_MANY = [
    'Oa4mpClientCoEmailAddress' => ['oa4mp_email_addresses', 'oa4mp_email_addresses'],
    'Oa4mpClientCoScope' => ['oa4mp_scopes', 'oa4mp_scopes'],
    'Oa4mpClientCoCallback' => ['oa4mp_callbacks', 'oa4mp_callbacks'],
  ];

  /**
   * The columns config/plugin.json declares, per table.
   *
   * @var array<string, array<int, string>>|null
   */
  private static ?array $declared = null;

  /**
   * One data set per Parity fixture.
   *
   * @return array<string, array<int, string>>
   */
  public static function fixtureProvider(): array
  {
    return MarshallerParityTest::fixtureProvider();
  }

  /**
   * Entities built from a fixture adapt to arrays equal to the fixture's
   * own, key for key and value for value, types included.
   */
  #[DataProvider('fixtureProvider')]
  public function testFixtureEntitiesAdaptToTheFixtureArrays(string $name): void
  {
    $fixture = MarshallerParityTest::fixture(name: $name);
    $adminClient = $this->adminClientEntity(fixture: $fixture);
    $client = $this->clientEntity(data: $fixture['data']);

    $this->assertSame(
      self::canonical(value: $fixture['adminClient']),
      self::canonical(value: EntityAdapter::adminClient(adminClient: $adminClient)),
      "the Admin client of $name adapts to different arrays"
    );
    $this->assertSame(
      self::canonical(value: $fixture['data']),
      self::canonical(value: EntityAdapter::clientData(client: $client, adminClient: $adminClient)),
      "the client data of $name adapts to different arrays"
    );
  }

  /**
   * What the adapter builds from a fixture's entities marshals to the request
   * Registry 4 recorded for it.
   */
  #[DataProvider('fixtureProvider')]
  public function testFixtureEntitiesMarshalToTheRecordedRequest(string $name): void
  {
    $fixture = MarshallerParityTest::fixture(name: $name);
    $adminClient = $this->adminClientEntity(fixture: $fixture);
    $client = $this->clientEntity(data: $fixture['data']);

    $content = MarshallerParityTest::marshal(name: $name, fixture: [
      'adminClient' => EntityAdapter::adminClient(adminClient: $adminClient),
      'data' => EntityAdapter::clientData(client: $client, adminClient: $adminClient),
    ]);

    $this->assertSame(
      file_get_contents(MarshallerParityTest::parityDir() . '/expected/' . $name . '/request-body.json'),
      json_encode($content)
    );
  }

  /**
   * The Admin client secret is left out unless asked for, and then sits in
   * the Admin client row where the OA4MP client reads it.
   */
  public function testTheAdminClientSecretIsIncludedOnlyOnRequest(): void
  {
    $fixture = MarshallerParityTest::fixture(name: 'confidential-minimal');
    $adminClient = $this->adminClientEntity(fixture: $fixture);
    $adminClient->set('secret', 'not-a-real-admin-secret');

    $this->assertArrayNotHasKey(
      'secret',
      EntityAdapter::adminClient(adminClient: $adminClient)['Oa4mpClientCoAdminClient']
    );
    $this->assertSame(
      'not-a-real-admin-secret',
      EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true)['Oa4mpClientCoAdminClient']['secret']
    );

    $client = $this->clientEntity(data: $fixture['data']);
    $this->assertStringNotContainsString(
      'not-a-real-admin-secret',
      json_encode(EntityAdapter::clientData(client: $client, adminClient: $adminClient))
    );
  }

  /**
   * The Admin client's CO and name come from its Server row, so adapting one
   * without that row loaded is an error rather than a row of nulls.
   */
  public function testAnAdminClientWithoutItsServerIsRefused(): void
  {
    $adminClient = new Entity(['id' => 1, 'serverurl' => 'https://oa4mp.example.org/oauth2/oidc-cm']);
    $adminClient->setNew(false);

    $this->expectException(InvalidArgumentException::class);
    EntityAdapter::adminClient(adminClient: $adminClient);
  }

  /**
   * The Admin client, from a fixture's adminClient section.
   *
   * @param array<string, mixed> $fixture The fixture.
   * @return Entity
   */
  private function adminClientEntity(array $fixture): Entity
  {
    $row = $fixture['adminClient']['Oa4mpClientCoAdminClient'];
    $adminClient = $this->entity(row: $row, table: 'oa4mp_admin_clients');
    $adminClient->set('server', $this->stored(fields: [
      'id' => 90,
      'co_id' => $row['co_id'],
      'description' => $row['name'],
    ]));

    $configs = [];

    foreach ($fixture['adminClient']['Oa4mpClientCoNamedConfig'] as $config) {
      $entity = $this->entity(row: $config, table: 'oa4mp_named_configs');
      $entity->set('oa4mp_scopes', $this->entities(rows: $config['Oa4mpClientCoScope'], table: 'oa4mp_scopes'));
      $configs[] = $entity;
    }

    $adminClient->set('oa4mp_named_configs', $configs);

    $default = $fixture['adminClient']['DefaultDynamoConfig'];

    if (!self::isNullRow(row: $default)) {
      $adminClient->set(
        'oa4mp_default_dynamo_config',
        $this->entity(row: $default, table: 'oa4mp_default_dynamo_configs')
      );
    }

    return $adminClient;
  }

  /**
   * The OIDC client, from a fixture's data section. A stored client reads a
   * row of nulls as no record, as the Registry 4 edition's Containable did.
   *
   * @param array<string, mixed> $data The fixture's data.
   * @return Entity
   */
  private function clientEntity(array $data): Entity
  {
    $client = $this->entity(row: $data['Oa4mpClientCoOidcClient'], table: 'oa4mp_oidc_clients');
    $stored = !$client->isNew();

    foreach (self::CLIENT_ONE as $key => [$property, $table]) {
      if (!array_key_exists($key, $data) || ($stored && self::isNullRow(row: $data[$key]))) {
        continue;
      }

      $client->set($property, $this->entity(row: $data[$key], table: $table));
    }

    foreach (self::CLIENT_MANY as $key => [$property, $table]) {
      $client->set($property, $this->entities(rows: $data[$key] ?? [], table: $table));
    }

    $claims = [];

    foreach ($data['Oa4mpClientClaim'] ?? [] as $row) {
      $claim = $this->entity(row: $row, table: 'oa4mp_claims');
      $claim->set(
        'oa4mp_claim_constraints',
        $this->entities(rows: $row['Oa4mpClientClaimConstraint'], table: 'oa4mp_claim_constraints')
      );
      $claims[] = $claim;
    }

    $client->set('oa4mp_claims', $claims);

    return $client;
  }

  /**
   * Entities for a list of rows.
   *
   * @param array<int, array<string, mixed>> $rows Registry 4 rows.
   * @param string $table The Registry 5 table.
   * @return array<int, Entity>
   */
  private function entities(array $rows, string $table): array
  {
    return array_map(fn(array $row) => $this->entity(row: $row, table: $table), $rows);
  }

  /**
   * An entity holding a Registry 4 row's values under the Registry 5 column
   * names, values unchanged. A row with no id is a record not yet saved, as
   * a form posts it. Nested lists and Registry 4 keys with no Registry 5
   * column are left out.
   *
   * @param array<string, mixed> $row A Registry 4 row.
   * @param string $table The Registry 5 table.
   * @return Entity
   */
  private function entity(array $row, string $table): Entity
  {
    $fields = [];

    foreach ($row as $key => $value) {
      if (is_array($value)) {
        continue;
      }

      $this->assertArrayHasKey($key, self::COLUMNS[$table], "no column mapping for $table key $key");
      $column = self::COLUMNS[$table][$key];

      if ($column === null) {
        continue;
      }

      $this->assertContains($column, self::declaredColumns(table: $table), "$table has no column $column");
      $fields[$column] = $value;
    }

    $entity = new Entity($fields, ['markClean' => true, 'markNew' => !array_key_exists('id', $row)]);

    return $entity;
  }

  /**
   * A stored entity holding the given fields.
   *
   * @param array<string, mixed> $fields Fields.
   * @return Entity
   */
  private function stored(array $fields): Entity
  {
    return new Entity($fields, ['markClean' => true, 'markNew' => false]);
  }

  /**
   * Whether every value of a row is null, the way Containable read a missing
   * one-to-one record.
   *
   * @param array<string, mixed> $row A Registry 4 row.
   * @return bool
   */
  private static function isNullRow(array $row): bool
  {
    return array_filter($row, fn($v) => $v !== null) === [];
  }

  /**
   * The columns config/plugin.json declares for a table.
   *
   * @param string $table Table name.
   * @return array<int, string>
   */
  private static function declaredColumns(string $table): array
  {
    if (self::$declared === null) {
      $json = file_get_contents(dirname(__DIR__, 3) . '/config/plugin.json');
      $tables = json_decode((string)$json, true, flags: JSON_THROW_ON_ERROR)['schema']['tables'];
      self::$declared = array_map(fn(array $t) => array_keys($t['columns']), $tables);
    }

    return self::$declared[$table] ?? [];
  }

  /**
   * A value with the keys of every string-keyed array sorted, so two arrays
   * compare by content and not by key order. Lists keep their order.
   *
   * @param mixed $value Value.
   * @return mixed
   */
  private static function canonical(mixed $value): mixed
  {
    if (!is_array($value)) {
      return $value;
    }

    $value = array_map(fn($v) => self::canonical(value: $v), $value);

    if (!array_is_list($value)) {
      ksort($value);
    }

    return $value;
  }
}
