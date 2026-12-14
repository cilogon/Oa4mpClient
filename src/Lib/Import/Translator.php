<?php
/**
 * COmanage Registry Oa4mpClient Plugin Registry 4 Translator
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

namespace Oa4mpClient\Lib\Import;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;

/**
 * Turns the Registry 4 plugin rows Registry4Reader returns into a plan of
 * Registry 5 plugin rows, one Admin client at a time.
 *
 * Every record in the plan is ['r4Id' => its Registry 4 id, 'fields' =>
 * its Registry 5 columns], without its own id or parent key: those are
 * assigned when the plan is written. CO and group ids are carried
 * unchanged, because Transmogrify keeps them.
 *
 * What changes on the way:
 *
 * - An Admin client becomes a core Server row (its CO, and its Registry 4
 *   name as the description) with the Admin client attached. Its first
 *   contact email address, the one the 7.0.0 Admin client page showed,
 *   becomes its mail.
 * - DynamoDB configurations split by parent: the Admin client's becomes its
 *   Default configuration, a client's becomes the client's copy of it. Release
 *   7.0.0 had no per-client DynamoDB page, so no copy is the client's own.
 * - A client's deprecated refresh_token_lifetime becomes a refresh token
 *   record when it has none, as the 7.0.0 edit page converted it.
 * - LDAP configurations and their search attributes have no Registry 5
 *   table. They are counted, so a client that uses one can be refused.
 * - A client under a Named configuration loses its own claims, scopes,
 *   authorization settings and DynamoDB copy. The Named configuration
 *   replaces them in the cfg sent to OA4MP, so they have no effect, and
 *   Registry 5 deletes them when a Named configuration is applied. Release
 *   7.0.0 left some of them behind; carried over, they would come back into
 *   force if the Named configuration were removed. Its access token setting
 *   is carried: the cfg sends it next to the Named configuration's, so a
 *   client with JWT access tokens keeps them (cilogon/Oa4mpClient#98).
 * - A public client loses its claims and its authorization and access token
 *   settings. They travel only in the cfg, which OA4MP refuses on a public
 *   client, so they never reached the server.
 *
 * What a client loses is listed in the plan under 'dropped', with the reason
 * under 'droppedBecause', so the dry run can show it.
 *
 * The plan also gives each Admin client and client as an unsaved entity
 * graph carrying the Registry 4 ids, the shape EntityAdapter takes, so the
 * check against OA4MP before anything is written reads the client exactly as
 * it will be stored.
 */
class Translator
{
  /**
   * The Core Server plugin name of an Admin client.
   */
  public const SERVER_PLUGIN = 'Oa4mpClient.Oa4mpAdminClients';

  /**
   * DynamoDB settings: Registry 4 column => Registry 5 column.
   */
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

  /**
   * The plan keys of a client that hold a list of records; the others hold
   * one record or null.
   */
  private const LIST_KEYS = ['claims', 'scopes'];

  /**
   * What a client under a Named configuration loses, the records the Named
   * configuration replaces in the cfg: plan key => how the dry run names it.
   */
  private const NAMED_CONFIG_DROPS = [
    'claims' => 'claim(s)',
    'scopes' => 'scope(s)',
    'authorization' => 'authorization settings',
    'dynamoConfig' => 'DynamoDB configuration',
  ];

  /**
   * What a public client loses, the records that travel only in the cfg:
   * plan key => how the dry run names it.
   */
  private const PUBLIC_CLIENT_DROPS = [
    'claims' => 'claim(s)',
    'authorization' => 'authorization settings',
    'accessToken' => 'access token setting',
  ];

  /**
   * Registry 4 columns that hold a credential. Their values never belong in
   * anything the importer prints.
   */
  private const SECRET_COLUMNS = [
    'admin_clients' => ['secret'],
    'dynamo_configs' => ['aws_access_key_id', 'aws_secret_access_key'],
    'ldap_configs' => ['password'],
  ];

  /**
   * The plan for every Registry 4 Admin client, oldest first, and the OIDC
   * clients whose Admin client is missing.
   *
   * @param array<string, array<int, array<string, mixed>>> $rows As Registry4Reader::read() returns them
   * @return array{adminClients: array<int, array<string, mixed>>, orphans: array<int, array<string, mixed>>}
   */
  public static function translate(array $rows): array
  {
    $by = fn(string $table, string $column): array => self::groupBy(rows: $rows[$table] ?? [], column: $column);

    $emailsByAdmin = $by('email_addresses', 'admin_id');
    $emailsByClient = $by('email_addresses', 'client_id');
    $dynamoByAdmin = self::groupBy(
      rows: array_filter($rows['dynamo_configs'] ?? [], fn(array $r): bool => $r['client_id'] === null),
      column: 'admin_id'
    );
    $dynamoByClient = $by('dynamo_configs', 'client_id');
    $ldapByAdmin = self::groupBy(
      rows: array_filter($rows['ldap_configs'] ?? [], fn(array $r): bool => $r['client_id'] === null),
      column: 'admin_id'
    );
    $ldapByClient = $by('ldap_configs', 'client_id');
    $namedByAdmin = $by('named_configs', 'admin_id');
    $scopesByNamed = $by('scopes', 'named_config_id');
    $scopesByClient = $by('scopes', 'client_id');
    $callbacksByClient = $by('callbacks', 'client_id');
    $claimsByClient = $by('claims', 'client_id');
    $constraintsByClaim = $by('claim_constraints', 'claim_id');
    $clientsByAdmin = $by('oidc_clients', 'admin_id');

    $one = [
      'accessToken' => $by('access_tokens', 'client_id'),
      'refreshToken' => $by('refresh_tokens', 'client_id'),
      'authorization' => $by('authorizations', 'client_id'),
      'accessControl' => $by('access_controls', 'client_id'),
    ];

    $adminClients = [];
    $adminIds = [];

    foreach ($rows['admin_clients'] ?? [] as $admin) {
      $adminIds[] = $admin['id'];
      $emails = $emailsByAdmin[$admin['id']] ?? [];
      $defaults = $dynamoByAdmin[$admin['id']] ?? [];

      $plan = [
        'r4Id' => $admin['id'],
        'coId' => $admin['co_id'],
        'description' => $admin['name'],
        'fields' => [
          'manage_group_id' => $admin['manage_co_group_id'],
          'serverurl' => $admin['serverurl'],
          'issuer' => $admin['issuer'],
          'admin_identifier' => $admin['admin_identifier'],
          'secret' => $admin['secret'],
          'qdl_claim_source' => $admin['qdl_claim_source'],
          'qdl_claim_process' => $admin['qdl_claim_process'],
          'mail' => empty($emails) ? null : $emails[0]['mail'],
        ],
        'defaultDynamo' => empty($defaults) ? null : self::dynamo(row: $defaults[0], forClient: false),
        'defaultDynamoCount' => count($defaults),
        'defaultLdapCount' => count($ldapByAdmin[$admin['id']] ?? []),
        'namedConfigs' => [],
        'clients' => [],
      ];

      foreach ($namedByAdmin[$admin['id']] ?? [] as $named) {
        $plan['namedConfigs'][] = [
          'r4Id' => $named['id'],
          'fields' => [
            'config_name' => $named['config_name'],
            'description' => $named['description'],
            'config' => $named['config'],
          ],
          'scopes' => self::records(rows: $scopesByNamed[$named['id']] ?? [], columns: ['scope' => 'scope']),
        ];
      }

      foreach ($clientsByAdmin[$admin['id']] ?? [] as $client) {
        $plan['clients'][] = self::client(
          client: $client,
          children: [
            'emails' => $emailsByClient[$client['id']] ?? [],
            'scopes' => $scopesByClient[$client['id']] ?? [],
            'callbacks' => $callbacksByClient[$client['id']] ?? [],
            'claims' => $claimsByClient[$client['id']] ?? [],
            'dynamo' => $dynamoByClient[$client['id']] ?? [],
            'ldap' => $ldapByClient[$client['id']] ?? [],
          ] + array_map(fn(array $grouped): array => $grouped[$client['id']] ?? [], $one),
          constraintsByClaim: $constraintsByClaim
        );
      }

      $adminClients[] = $plan;
    }

    $orphans = [];

    foreach ($rows['oidc_clients'] ?? [] as $client) {
      if (!in_array($client['admin_id'], $adminIds, true)) {
        $orphans[] = ['r4Id' => $client['id'], 'adminR4Id' => $client['admin_id'], 'fields' => [
          'oa4mp_identifier' => $client['oa4mp_identifier'],
          'name' => $client['name'],
        ]];
      }
    }

    return ['adminClients' => $adminClients, 'orphans' => $orphans];
  }

  /**
   * Every credential value in the Registry 4 rows, longest first.
   *
   * @param array<string, array<int, array<string, mixed>>> $rows As Registry4Reader::read() returns them
   * @return array<int, string>
   */
  public static function secrets(array $rows): array
  {
    $secrets = [];

    foreach (self::SECRET_COLUMNS as $table => $columns) {
      foreach ($rows[$table] ?? [] as $row) {
        foreach ($columns as $column) {
          if (is_string($row[$column] ?? null) && $row[$column] !== '') {
            $secrets[] = $row[$column];
          }
        }
      }
    }

    $secrets = array_values(array_unique($secrets));
    usort($secrets, fn(string $a, string $b): int => strlen($b) <=> strlen($a));

    return $secrets;
  }

  /**
   * The Admin client of a plan as an unsaved entity graph with its Registry
   * 4 ids: its Server, its Named configurations with their scopes, and its
   * Default configuration, the shape EntityAdapter::adminClient() takes.
   *
   * @param array<string, mixed> $plan An Admin client plan
   * @return EntityInterface
   */
  public static function adminClientEntity(array $plan): EntityInterface
  {
    $admin = self::stored(data: ['id' => $plan['r4Id']] + $plan['fields']);
    $admin->set('server', self::stored(data: ['co_id' => $plan['coId'], 'description' => $plan['description']]));
    $admin->set(
      'oa4mp_default_dynamo_config',
      $plan['defaultDynamo'] === null ? null : self::stored(data: [
        'id' => $plan['defaultDynamo']['r4Id'],
        'oa4mp_admin_client_id' => $plan['r4Id'],
      ] + $plan['defaultDynamo']['fields'])
    );

    $named = [];

    foreach ($plan['namedConfigs'] as $config) {
      $entity = self::stored(
        data: ['id' => $config['r4Id'], 'oa4mp_admin_client_id' => $plan['r4Id']] + $config['fields']
      );
      $entity->set('oa4mp_scopes', self::children(
        records: $config['scopes'],
        parent: ['oa4mp_named_config_id' => $config['r4Id'], 'oa4mp_oidc_client_id' => null]
      ));
      $named[] = $entity;
    }

    $admin->set('oa4mp_named_configs', $named);

    return $admin;
  }

  /**
   * A client of a plan as an unsaved entity graph with its Registry 4 ids,
   * the shape EntityAdapter::clientData() takes for a stored client.
   *
   * @param array<string, mixed> $client     A client plan
   * @param int                  $adminR4Id  Its Admin client's Registry 4 id
   * @return EntityInterface
   */
  public static function clientEntity(array $client, int $adminR4Id): EntityInterface
  {
    $id = $client['r4Id'];
    $parent = ['oa4mp_oidc_client_id' => $id];

    $entity = self::stored(data: [
      'id' => $id,
      'oa4mp_admin_client_id' => $adminR4Id,
      'oa4mp_named_config_id' => $client['namedConfigR4Id'],
    ] + $client['fields']);

    foreach (
      [
        'oa4mp_access_token' => 'accessToken',
        'oa4mp_refresh_token' => 'refreshToken',
        'oa4mp_authorization' => 'authorization',
        'oa4mp_access_control' => 'accessControl',
        'oa4mp_dynamo_config' => 'dynamoConfig',
      ] as $property => $key
    ) {
      $record = $client[$key];
      $entity->set(
        $property,
        $record === null ? null : self::stored(data: ['id' => $record['r4Id']] + $parent + $record['fields'])
      );
    }

    $entity->set('oa4mp_email_addresses', self::children(records: $client['emails'], parent: $parent));
    $entity->set('oa4mp_callbacks', self::children(records: $client['callbacks'], parent: $parent));
    $entity->set(
      'oa4mp_scopes',
      self::children(records: $client['scopes'], parent: $parent + ['oa4mp_named_config_id' => null])
    );

    $claims = [];

    foreach ($client['claims'] as $claim) {
      $claimEntity = self::stored(data: ['id' => $claim['r4Id']] + $parent + $claim['fields']);
      $claimEntity->set('oa4mp_claim_constraints', self::children(
        records: $claim['constraints'],
        parent: ['oa4mp_claim_id' => $claim['r4Id']]
      ));
      $claims[] = $claimEntity;
    }

    $entity->set('oa4mp_claims', $claims);

    // The Named configuration a client uses is read from its Admin client's
    // list; the client's own property is loaded too, as getForServer() does.
    $entity->set('oa4mp_named_config', null);

    return $entity;
  }

  /**
   * The plan for one OIDC client.
   *
   * @param array<string, mixed>                          $client             The client row
   * @param array<string, array<int, array<string, mixed>>> $children         Its child rows, by kind
   * @param array<int, array<int, array<string, mixed>>> $constraintsByClaim Constraint rows by claim id
   * @return array<string, mixed>
   */
  private static function client(array $client, array $children, array $constraintsByClaim): array
  {
    $refreshToken = self::first(
      rows: $children['refreshToken'],
      columns: ['token_lifetime' => 'token_lifetime']
    );

    if ($refreshToken === null && !empty($client['refresh_token_lifetime'])) {
      $refreshToken = ['r4Id' => 0, 'fields' => ['token_lifetime' => $client['refresh_token_lifetime']]];
    }

    $claims = [];

    foreach ($children['claims'] as $claim) {
      $claims[] = [
        'r4Id' => $claim['id'],
        'fields' => [
          'claim_name' => $claim['claim_name'],
          'source_model' => $claim['source_model'],
          'source_model_claim_value_field' => $claim['source_model_claim_value_field'],
          'claim_value_selection' => $claim['claim_value_selection'],
          'claim_value_json_format' => $claim['claim_value_json_format'],
          'claim_multiple_value_serialization' => $claim['claim_multiple_value_serialization'],
          'claim_value_string_serialization_delimiter' => $claim['claim_value_string_serialization_delimiter'],
        ],
        'constraints' => self::records(
          rows: $constraintsByClaim[$claim['id']] ?? [],
          columns: ['constraint_field' => 'constraint_field', 'constraint_value' => 'constraint_value']
        ),
      ];
    }

    $plan = [
      'r4Id' => $client['id'],
      'namedConfigR4Id' => $client['named_config_id'],
      'fields' => [
        'oa4mp_identifier' => $client['oa4mp_identifier'],
        'name' => $client['name'],
        'home_url' => $client['home_url'],
        'error_url' => $client['error_url'],
        'proxy_limited' => $client['proxy_limited'],
        'public_client' => $client['public_client'],
        'oa4mp_server_extra' => $client['oa4mp_server_extra'],
      ],
      'emails' => self::records(rows: $children['emails'], columns: ['mail' => 'mail']),
      'scopes' => self::records(rows: $children['scopes'], columns: ['scope' => 'scope']),
      'callbacks' => self::records(rows: $children['callbacks'], columns: ['url' => 'url']),
      'accessToken' => self::first(rows: $children['accessToken'], columns: ['is_jwt' => 'is_jwt']),
      'refreshToken' => $refreshToken,
      'authorization' => self::first(rows: $children['authorization'], columns: [
        'authz_co_group_id' => 'authz_group_id',
        'require_active' => 'require_active',
        'authz_group_redirect_url' => 'authz_group_redirect_url',
        'require_active_redirect_url' => 'require_active_redirect_url',
        'no_record_redirect_url' => 'no_record_redirect_url',
      ]),
      'accessControl' => self::first(rows: $children['accessControl'], columns: ['co_group_id' => 'group_id']),
      'dynamoConfig' => empty($children['dynamo']) ? null : self::dynamo(row: $children['dynamo'][0], forClient: true),
      'dynamoConfigCount' => count($children['dynamo']),
      'ldapConfigCount' => count($children['ldap']),
      'claims' => $claims,
    ];

    if ($client['named_config_id'] !== null) {
      return self::drop(plan: $plan, drops: self::NAMED_CONFIG_DROPS, because: 'it uses a Named configuration');
    }

    if (!empty($client['public_client'])) {
      return self::drop(plan: $plan, drops: self::PUBLIC_CLIENT_DROPS, because: 'it is a public client');
    }

    return $plan + ['dropped' => [], 'droppedBecause' => null];
  }

  /**
   * Leave records out of a client plan, and list what was left out.
   *
   * @param array<string, mixed>  $plan    A client plan
   * @param array<string, string> $drops   Plan key => how the dry run names it
   * @param string                $because Why, for the dry run
   * @return array<string, mixed>
   */
  private static function drop(array $plan, array $drops, string $because): array
  {
    $dropped = [];

    foreach ($drops as $key => $label) {
      $many = in_array($key, self::LIST_KEYS, true);

      if ($many && !empty($plan[$key])) {
        $dropped[] = count($plan[$key]) . ' ' . $label;
      } elseif (!$many && $plan[$key] !== null) {
        $dropped[] = 'its ' . $label;
      }

      $plan[$key] = $many ? [] : null;
    }

    if (array_key_exists('dynamoConfig', $drops)) {
      $plan['dynamoConfigCount'] = 0;
    }

    return $plan + ['dropped' => $dropped, 'droppedBecause' => $because];
  }

  /**
   * A DynamoDB configuration record.
   *
   * @param array<string, mixed> $row       The Registry 4 row
   * @param bool                 $forClient Whether it is a client's copy
   * @return array<string, mixed>
   */
  private static function dynamo(array $row, bool $forClient): array
  {
    $record = self::record(row: $row, columns: self::DYNAMO_SETTINGS);

    if ($forClient) {
      $record['fields']['own_configuration'] = false;
    }

    return $record;
  }

  /**
   * The first row as a record, or null when there is none.
   *
   * @param array<int, array<string, mixed>> $rows    Rows
   * @param array<string, string>            $columns Registry 4 column => Registry 5 column
   * @return array<string, mixed>|null
   */
  private static function first(array $rows, array $columns): ?array
  {
    return empty($rows) ? null : self::record(row: $rows[0], columns: $columns);
  }

  /**
   * Rows as records.
   *
   * @param array<int, array<string, mixed>> $rows    Rows
   * @param array<string, string>            $columns Registry 4 column => Registry 5 column
   * @return array<int, array<string, mixed>>
   */
  private static function records(array $rows, array $columns): array
  {
    return array_map(fn(array $row): array => self::record(row: $row, columns: $columns), array_values($rows));
  }

  /**
   * One row as a record.
   *
   * @param array<string, mixed>  $row     The row
   * @param array<string, string> $columns Registry 4 column => Registry 5 column
   * @return array<string, mixed>
   */
  private static function record(array $row, array $columns): array
  {
    $fields = [];

    foreach ($columns as $from => $to) {
      $fields[$to] = $row[$from] ?? null;
    }

    return ['r4Id' => $row['id'], 'fields' => $fields];
  }

  /**
   * Rows grouped by a column, each group in the order given. Rows whose
   * column is null are left out.
   *
   * @param array<int, array<string, mixed>> $rows   Rows
   * @param string                           $column Column
   * @return array<int, array<int, array<string, mixed>>>
   */
  private static function groupBy(array $rows, string $column): array
  {
    $groups = [];

    foreach ($rows as $row) {
      if (($row[$column] ?? null) !== null) {
        $groups[$row[$column]][] = $row;
      }
    }

    return $groups;
  }

  /**
   * An entity that reads as stored.
   *
   * @param array<string, mixed> $data Fields
   * @return EntityInterface
   */
  private static function stored(array $data): EntityInterface
  {
    return new Entity($data, ['markNew' => false, 'markClean' => true]);
  }

  /**
   * Child records as stored entities.
   *
   * @param array<int, array<string, mixed>> $records Records
   * @param array<string, mixed>             $parent  Parent key fields
   * @return array<int, EntityInterface>
   */
  private static function children(array $records, array $parent): array
  {
    return array_map(
      fn(array $record): EntityInterface => self::stored(data: ['id' => $record['r4Id']] + $parent + $record['fields']),
      $records
    );
  }
}
