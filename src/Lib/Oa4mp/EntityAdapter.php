<?php
/**
 * COmanage Registry Oa4mpClient Plugin Entity Adapter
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

namespace Oa4mpClient\Lib\Oa4mp;

use Cake\Datasource\EntityInterface;
use InvalidArgumentException;

/**
 * Turns the plugin's Registry 5 entities into the Registry 4 array shapes the
 * engine takes: the $adminClient and $data arguments of
 * Marshaller::marshallContent(), the comparator and the OA4MP client.
 *
 * The Registry 4 edition at 7.0.0 built those arrays with Containable, and
 * the engine depends on the details of how it did:
 *
 * - A stored client's missing one-to-one record (no refresh token row, no
 *   per-client DynamoDB configuration) reads as a row of nulls under the
 *   model's key, never as a missing key.
 * - A client not yet saved, as the add page marshals it, carries only the
 *   fields and records the form set, and its Admin client carries no Named
 *   configurations.
 * - Some Registry 4 columns have no Registry 5 column: the deprecated
 *   refresh_token_lifetime, and the second parent key of rows Registry 4
 *   shared between Admin clients and OIDC clients. A stored row carries them
 *   as nulls.
 *
 * Values pass through unchanged, so a form's strings stay strings, as the
 * engine expects. Only the Admin client's co_id and name come from its core
 * Server row (its CO and its description), which must be loaded as the
 * Admin client's "server" property. Secrets are copied only where the engine
 * needs them: the AWS secret key is part of the cfg, and the Admin client
 * secret is added only on request, for calls to the OA4MP server.
 *
 * Child records are taken in the order the entity holds them; the caller
 * loads them ordered by id, as Registry 4 did.
 */
class EntityAdapter
{
  /**
   * The Registry 5 property names of each association the adapter reads,
   * named as the plugin's tables name them.
   */
  public const ADMIN_PROPERTIES = [
    'server' => 'Servers',
    'oa4mp_named_configs' => 'Oa4mpNamedConfigs',
    'oa4mp_default_dynamo_config' => 'Oa4mpDefaultDynamoConfigs',
  ];

  public const NAMED_CONFIG_PROPERTIES = [
    'oa4mp_scopes' => 'Oa4mpScopes',
  ];

  public const CLIENT_PROPERTIES = [
    'oa4mp_access_control' => 'Oa4mpAccessControls',
    'oa4mp_access_token' => 'Oa4mpAccessTokens',
    'oa4mp_authorization' => 'Oa4mpAuthorizations',
    'oa4mp_refresh_token' => 'Oa4mpRefreshTokens',
    'oa4mp_email_addresses' => 'Oa4mpEmailAddresses',
    'oa4mp_scopes' => 'Oa4mpScopes',
    'oa4mp_callbacks' => 'Oa4mpCallbacks',
    'oa4mp_claims' => 'Oa4mpClaims',
    'oa4mp_named_config' => 'Oa4mpNamedConfigs',
    'oa4mp_dynamo_config' => 'Oa4mpDynamoConfigs',
  ];

  public const CLAIM_PROPERTIES = [
    'oa4mp_claim_constraints' => 'Oa4mpClaimConstraints',
  ];

  /**
   * Registry 4 key => Registry 5 field, for each row shape. A null field is
   * a Registry 4 column with no Registry 5 column.
   */
  private const ADMIN_CLIENT = [
    'id' => 'id',
    'co_id' => null,
    'manage_co_group_id' => 'manage_group_id',
    'serverurl' => 'serverurl',
    'name' => null,
    'issuer' => 'issuer',
    'admin_identifier' => 'admin_identifier',
    'qdl_claim_source' => 'qdl_claim_source',
    'qdl_claim_process' => 'qdl_claim_process',
  ];

  private const DYNAMO_SETTINGS = [
    'aws_region' => 'aws_region',
    'aws_access_key_id' => 'aws_access_key_identifier',
    'aws_secret_access_key' => 'aws_secret_access_key',
    'table_name' => 'table_name',
    'partition_key' => 'partition_key',
    'partition_key_template' => 'partition_key_template',
    'partition_key_claim_name' => 'partition_key_claim_name',
    'sort_key' => 'sort_key',
    'sort_key_template' => 'sort_key_template',
  ];

  private const DEFAULT_DYNAMO_CONFIG = [
    'id' => 'id',
    'client_id' => null,
    'admin_id' => 'oa4mp_admin_client_id',
  ] + self::DYNAMO_SETTINGS;

  private const DYNAMO_CONFIG = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'admin_id' => null,
  ] + self::DYNAMO_SETTINGS;

  private const NAMED_CONFIG = [
    'id' => 'id',
    'admin_id' => 'oa4mp_admin_client_id',
    'config_name' => 'config_name',
    'description' => 'description',
    'config' => 'config',
  ];

  private const SCOPE = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'named_config_id' => 'oa4mp_named_config_id',
    'scope' => 'scope',
  ];

  private const OIDC_CLIENT = [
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
  ];

  private const ACCESS_CONTROL = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'co_group_id' => 'group_id',
  ];

  private const ACCESS_TOKEN = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'is_jwt' => 'is_jwt',
  ];

  private const AUTHORIZATION = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'authz_co_group_id' => 'authz_group_id',
    'require_active' => 'require_active',
    'authz_group_redirect_url' => 'authz_group_redirect_url',
    'require_active_redirect_url' => 'require_active_redirect_url',
    'no_record_redirect_url' => 'no_record_redirect_url',
  ];

  private const REFRESH_TOKEN = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'token_lifetime' => 'token_lifetime',
  ];

  private const EMAIL_ADDRESS = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'admin_id' => null,
    'mail' => 'mail',
  ];

  private const CALLBACK = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'url' => 'url',
  ];

  private const CLAIM = [
    'id' => 'id',
    'client_id' => 'oa4mp_oidc_client_id',
    'claim_name' => 'claim_name',
    'source_model' => 'source_model',
    'source_model_claim_value_field' => 'source_model_claim_value_field',
    'claim_value_selection' => 'claim_value_selection',
    'claim_value_json_format' => 'claim_value_json_format',
    'claim_multiple_value_serialization' => 'claim_multiple_value_serialization',
    'claim_value_string_serialization_delimiter' => 'claim_value_string_serialization_delimiter',
  ];

  private const CLAIM_CONSTRAINT = [
    'id' => 'id',
    'claim_id' => 'oa4mp_claim_id',
    'constraint_field' => 'constraint_field',
    'constraint_value' => 'constraint_value',
  ];

  /**
   * The settings of a DynamoDB configuration, as Registry 4 key => Registry
   * 5 field. A new client's own configuration is a copy of these from the
   * Admin client's Default configuration.
   *
   * @return array<string, string>
   */
  public static function dynamoSettingsMap(): array
  {
    return self::DYNAMO_SETTINGS;
  }

  /**
   * An Admin client in the shape the engine takes as $adminClient:
   * Oa4mpClientCoAdminClient, Oa4mpClientCoNamedConfig (each with its
   * Oa4mpClientCoScope) and DefaultDynamoConfig.
   *
   * @param EntityInterface $adminClient The Admin client, with its server,
   *        oa4mp_named_configs (each with oa4mp_scopes) and
   *        oa4mp_default_dynamo_config loaded.
   * @param bool $withSecret Whether to include the Admin client secret, which
   *        only a call to the OA4MP server needs.
   * @return array<string, mixed>
   * @throws InvalidArgumentException If the core Server row is not loaded.
   */
  public static function adminClient(EntityInterface $adminClient, bool $withSecret = false): array
  {
    return [
      'Oa4mpClientCoAdminClient' => self::adminClientRow(adminClient: $adminClient, withSecret: $withSecret),
      'Oa4mpClientCoNamedConfig' => self::namedConfigs(adminClient: $adminClient),
      'DefaultDynamoConfig' => self::row(
        entity: self::one(entity: $adminClient, property: 'oa4mp_default_dynamo_config'),
        map: self::DEFAULT_DYNAMO_CONFIG,
        stored: true
      ),
    ];
  }

  /**
   * An OIDC client and its settings in the shape the engine takes as $data.
   *
   * @param EntityInterface $client The OIDC client, with its settings loaded
   *        under the properties CLIENT_PROPERTIES names, and each claim's
   *        oa4mp_claim_constraints. A client not yet saved carries only what
   *        it was given.
   * @param EntityInterface $adminClient Its Admin client, loaded as
   *        adminClient() requires.
   * @return array<string, mixed>
   * @throws InvalidArgumentException If the core Server row is not loaded.
   */
  public static function clientData(EntityInterface $client, EntityInterface $adminClient): array
  {
    $stored = !$client->isNew();

    $admin = self::adminClientRow(adminClient: $adminClient, withSecret: false);

    if ($stored) {
      $admin['Oa4mpClientCoNamedConfig'] = self::namedConfigs(adminClient: $adminClient);
    }

    $admin['DefaultDynamoConfig'] = self::row(
      entity: self::one(entity: $adminClient, property: 'oa4mp_default_dynamo_config'),
      map: self::DEFAULT_DYNAMO_CONFIG,
      stored: true
    );

    $data = [
      'Oa4mpClientCoOidcClient' => self::row(entity: $client, map: self::OIDC_CLIENT, stored: $stored),
      'Oa4mpClientCoAdminClient' => $admin,
    ];

    $hasOne = [
      'Oa4mpClientAccessControl' => ['oa4mp_access_control', self::ACCESS_CONTROL],
      'Oa4mpClientAccessToken' => ['oa4mp_access_token', self::ACCESS_TOKEN],
      'Oa4mpClientAuthorization' => ['oa4mp_authorization', self::AUTHORIZATION],
      'Oa4mpClientRefreshToken' => ['oa4mp_refresh_token', self::REFRESH_TOKEN],
      'Oa4mpClientCoNamedConfig' => ['oa4mp_named_config', self::NAMED_CONFIG],
      'Oa4mpClientDynamoConfig' => ['oa4mp_dynamo_config', self::DYNAMO_CONFIG],
    ];

    foreach ($hasOne as $key => [$property, $map]) {
      $entity = self::one(entity: $client, property: $property);

      // A stored client reads a missing record as a row of nulls; a new
      // client simply does not have it.
      if ($entity !== null || $stored) {
        $data[$key] = self::row(entity: $entity, map: $map, stored: $entity === null || !$entity->isNew());
      }
    }

    $hasMany = [
      'Oa4mpClientCoEmailAddress' => ['oa4mp_email_addresses', self::EMAIL_ADDRESS],
      'Oa4mpClientCoScope' => ['oa4mp_scopes', self::SCOPE],
      'Oa4mpClientCoCallback' => ['oa4mp_callbacks', self::CALLBACK],
    ];

    foreach ($hasMany as $key => [$property, $map]) {
      $data[$key] = self::rows(entities: self::many(entity: $client, property: $property), map: $map);
    }

    $data['Oa4mpClientClaim'] = [];

    foreach (self::many(entity: $client, property: 'oa4mp_claims') as $claim) {
      $row = self::row(entity: $claim, map: self::CLAIM, stored: !$claim->isNew());
      $row['Oa4mpClientClaimConstraint'] = self::rows(
        entities: self::many(entity: $claim, property: 'oa4mp_claim_constraints'),
        map: self::CLAIM_CONSTRAINT
      );
      $data['Oa4mpClientClaim'][] = $row;
    }

    return $data;
  }

  /**
   * The Oa4mpClientCoAdminClient row.
   *
   * @param EntityInterface $adminClient The Admin client, with its server.
   * @param bool $withSecret Whether to include the secret.
   * @return array<string, mixed>
   * @throws InvalidArgumentException If the core Server row is not loaded.
   */
  private static function adminClientRow(EntityInterface $adminClient, bool $withSecret): array
  {
    $server = self::one(entity: $adminClient, property: 'server');

    if ($server === null) {
      throw new InvalidArgumentException('The Admin client\'s Server row must be loaded');
    }

    $row = self::row(entity: $adminClient, map: self::ADMIN_CLIENT, stored: true);
    $row['co_id'] = $server->get('co_id');
    $row['name'] = $server->get('description');

    if ($withSecret) {
      $row['secret'] = $adminClient->get('secret');
    }

    return $row;
  }

  /**
   * The Admin client's Named configurations, each with its scopes.
   *
   * @param EntityInterface $adminClient The Admin client.
   * @return array<int, array<string, mixed>>
   */
  private static function namedConfigs(EntityInterface $adminClient): array
  {
    $configs = [];

    foreach (self::many(entity: $adminClient, property: 'oa4mp_named_configs') as $config) {
      $row = self::row(entity: $config, map: self::NAMED_CONFIG, stored: !$config->isNew());
      $row['Oa4mpClientCoScope'] = self::rows(
        entities: self::many(entity: $config, property: 'oa4mp_scopes'),
        map: self::SCOPE
      );
      $configs[] = $row;
    }

    return $configs;
  }

  /**
   * One row in the Registry 4 shape.
   *
   * A stored row carries every key, null where the entity has no value or
   * Registry 5 has no column. A new row carries only the fields set on it.
   *
   * @param EntityInterface|null $entity The record, or null for none.
   * @param array<string, string|null> $map Registry 4 key => Registry 5 field.
   * @param bool $stored Whether the row is a stored one.
   * @return array<string, mixed>
   */
  private static function row(?EntityInterface $entity, array $map, bool $stored): array
  {
    $row = [];

    foreach ($map as $key => $field) {
      if ($stored) {
        $row[$key] = ($entity === null || $field === null) ? null : $entity->get($field);
      } elseif ($field !== null && $entity !== null && $entity->has($field)) {
        $row[$key] = $entity->get($field);
      }
    }

    return $row;
  }

  /**
   * A list of rows in the Registry 4 shape, each stored or new on its own.
   *
   * @param array<int, EntityInterface> $entities The records.
   * @param array<string, string|null> $map Registry 4 key => Registry 5 field.
   * @return array<int, array<string, mixed>>
   */
  private static function rows(array $entities, array $map): array
  {
    $rows = [];

    foreach ($entities as $entity) {
      $rows[] = self::row(entity: $entity, map: $map, stored: !$entity->isNew());
    }

    return $rows;
  }

  /**
   * A one-to-one associated record, or null when there is none.
   *
   * @param EntityInterface $entity The parent record.
   * @param string $property The association's property.
   * @return EntityInterface|null
   */
  private static function one(EntityInterface $entity, string $property): ?EntityInterface
  {
    $value = $entity->get($property);

    return $value instanceof EntityInterface ? $value : null;
  }

  /**
   * The records of a one-to-many association, or none.
   *
   * @param EntityInterface $entity The parent record.
   * @param string $property The association's property.
   * @return array<int, EntityInterface>
   */
  private static function many(EntityInterface $entity, string $property): array
  {
    $value = $entity->get($property);

    if (!is_iterable($value)) {
      return [];
    }

    $records = [];

    foreach ($value as $record) {
      if ($record instanceof EntityInterface) {
        $records[] = $record;
      }
    }

    return $records;
  }
}
