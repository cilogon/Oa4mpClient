<?php
/**
 * COmanage Registry Oa4mpClient Plugin Registry 4 Reader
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

use Cake\Database\Connection;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\ConnectionManager;
use RuntimeException;

/**
 * Reads the plugin tables of a Registry 4 deployment, at release 7.0.0's
 * schema, through the database connection Transmogrify reads the Registry 4
 * database with.
 *
 * Registry's container writes that connection into local/config/database.php
 * under the name "transmogrify" when COMANAGE_REGISTRY_TRANSMOGRIFY and the
 * COMANAGE_REGISTRY_TRANSMOGRIFY_DATABASE* variables are set, and
 * Transmogrify opens it by that name. Registry 4 prefixes every table with
 * "cm_", as Transmogrify's own table map does.
 *
 * Only SELECT statements are run. Rows come back as arrays keyed by the
 * Registry 4 column names, every table ordered by id.
 */
class Registry4Reader
{
  /**
   * The name of Transmogrify's source connection.
   */
  public const CONNECTION = 'transmogrify';

  /**
   * The Registry 4 plugin tables, by the short name the importer uses.
   */
  public const TABLES = [
    'admin_clients' => 'cm_oa4mp_client_co_admin_clients',
    'named_configs' => 'cm_oa4mp_client_co_named_configs',
    'oidc_clients' => 'cm_oa4mp_client_co_oidc_clients',
    'callbacks' => 'cm_oa4mp_client_co_callbacks',
    'ldap_configs' => 'cm_oa4mp_client_co_ldap_configs',
    'search_attributes' => 'cm_oa4mp_client_co_search_attributes',
    'scopes' => 'cm_oa4mp_client_co_scopes',
    'email_addresses' => 'cm_oa4mp_client_co_email_addresses',
    'dynamo_configs' => 'cm_oa4mp_client_dynamo_configs',
    'claims' => 'cm_oa4mp_client_claims',
    'claim_constraints' => 'cm_oa4mp_client_claim_constraints',
    'refresh_tokens' => 'cm_oa4mp_client_refresh_tokens',
    'access_tokens' => 'cm_oa4mp_client_access_tokens',
    'authorizations' => 'cm_oa4mp_client_authorizations',
    'access_controls' => 'cm_oa4mp_client_access_controls',
  ];

  /**
   * The Registry 4 boolean columns, by short table name. A database may hand
   * them back as booleans, integers or strings; they are read as booleans,
   * and null stays null.
   */
  private const BOOLEANS = [
    'oidc_clients' => ['proxy_limited', 'public_client'],
    'ldap_configs' => ['enabled'],
    'search_attributes' => ['return_as_list'],
    'access_tokens' => ['is_jwt'],
    'authorizations' => ['require_active'],
  ];

  /**
   * The integer columns besides id, by short table name. A null stays null.
   */
  private const INTEGERS = [
    'admin_clients' => ['co_id', 'manage_co_group_id'],
    'named_configs' => ['admin_id'],
    'oidc_clients' => ['admin_id', 'refresh_token_lifetime', 'named_config_id'],
    'callbacks' => ['client_id'],
    'ldap_configs' => ['client_id', 'admin_id'],
    'search_attributes' => ['ldap_id', 'claim_id'],
    'scopes' => ['client_id', 'named_config_id'],
    'email_addresses' => ['client_id', 'admin_id'],
    'dynamo_configs' => ['client_id', 'admin_id'],
    'claims' => ['client_id'],
    'claim_constraints' => ['claim_id'],
    'refresh_tokens' => ['client_id', 'token_lifetime'],
    'access_tokens' => ['client_id'],
    'authorizations' => ['client_id', 'authz_co_group_id'],
    'access_controls' => ['client_id', 'co_group_id'],
  ];

  /**
   * @param Connection $connection The Registry 4 database
   */
  public function __construct(private Connection $connection)
  {
  }

  /**
   * A reader on Transmogrify's source connection.
   *
   * @return self
   * @throws \RuntimeException When no such connection is configured
   */
  public static function fromTransmogrify(): self
  {
    if (ConnectionManager::getConfig(self::CONNECTION) === null) {
      throw new RuntimeException(
        'No database connection named "' . self::CONNECTION . '" is configured. It is the connection'
        . ' Transmogrify reads the Registry 4 database with: set COMANAGE_REGISTRY_TRANSMOGRIFY and the'
        . ' COMANAGE_REGISTRY_TRANSMOGRIFY_DATABASE* variables as for Transmogrify.'
      );
    }

    $connection = ConnectionManager::get(self::CONNECTION);

    if (!$connection instanceof Connection) {
      throw new RuntimeException('The "' . self::CONNECTION . '" connection is not a database connection');
    }

    return new self(connection: $connection);
  }

  /**
   * Where the rows come from, for the operator: the database and user, never
   * the password.
   *
   * @return string
   */
  public function describe(): string
  {
    $config = $this->connection->config();

    return ($config['database'] ?? '?') . ' as ' . ($config['username'] ?? '?') . '@' . ($config['host'] ?? '?')
      . (empty($config['schema']) ? '' : ' (schema ' . $config['schema'] . ')');
  }

  /**
   * Every row of every Registry 4 plugin table.
   *
   * @return array<string, array<int, array<string, mixed>>> Rows by short table name, each ordered by id
   * @throws \RuntimeException When a plugin table is missing
   */
  public function read(): array
  {
    $rows = [];

    foreach (self::TABLES as $name => $table) {
      $rows[$name] = $this->readTable(name: $name, table: $table);
    }

    return $rows;
  }

  /**
   * Every row of one table, with booleans and integers normalized.
   *
   * @param string $name  Short table name
   * @param string $table Registry 4 table name
   * @return array<int, array<string, mixed>>
   * @throws \RuntimeException When the table is missing
   */
  private function readTable(string $name, string $table): array
  {
    try {
      $found = $this->connection->selectQuery(fields: '*', table: $table)
        ->orderBy(['id' => 'ASC'])
        ->execute()
        ->fetchAll('assoc');
    } catch (QueryException $e) {
      throw new RuntimeException(
        'Could not read the Registry 4 table ' . $table . ' (' . $e->getMessage() . '). Is the plugin'
        . ' at release 7.0.0 in that deployment?',
        0,
        $e
      );
    }

    $rows = [];

    foreach ($found as $row) {
      $row['id'] = (int)$row['id'];

      foreach (self::INTEGERS[$name] ?? [] as $column) {
        if (array_key_exists($column, $row) && $row[$column] !== null) {
          $row[$column] = (int)$row[$column];
        }
      }

      foreach (self::BOOLEANS[$name] ?? [] as $column) {
        if (array_key_exists($column, $row) && $row[$column] !== null) {
          $row[$column] = filter_var($row[$column], FILTER_VALIDATE_BOOLEAN);
        }
      }

      $rows[] = $row;
    }

    return $rows;
  }
}
