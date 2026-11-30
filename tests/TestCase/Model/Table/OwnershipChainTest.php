<?php
/**
 * COmanage Registry Oa4mpClient Plugin Ownership Chain Test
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

use App\Command\CloneCommand;
use App\Lib\Events\RuleBuilderEventListener;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;

/**
 * Plugin records saved to the test database: Registry finds each record's CO
 * through the chain up to the core Server row, the application rules hold,
 * and cloning a CO copies no plugin record.
 *
 * Each test builds its own CO, so the tests do not depend on each other.
 * Where a test asks for it, saves run with Registry's rule builder listening,
 * as they do on a page, so a foreign key Registry cannot follow fails the
 * save there too.
 */
class OwnershipChainTest extends TestCase
{
  /**
   * The rule builder Registry attaches for page requests, while a test that
   * wants it runs.
   */
  private ?RuleBuilderEventListener $ruleBuilder = null;

  /**
   * Use Registry's own connection name for these tests.
   *
   * The test bootstrap aliases the "default" connection to "test", and
   * Registry prefixes the aliases of plugin relations with the connection's
   * name when it is not "default" (it does so to clone into another
   * database). Creating a CO then fails, so these tests drop the alias and
   * use "default", which points at the same test database.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();

    ConnectionManager::dropAlias('default');
    $this->getTableLocator()->clear();
  }

  /**
   * Stop listening for rule building, and restore the test alias.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    if ($this->ruleBuilder !== null) {
      EventManager::instance()->off($this->ruleBuilder);
      $this->ruleBuilder = null;
    }

    ConnectionManager::alias('test', 'default');
    $this->getTableLocator()->clear();

    parent::tearDown();
  }

  /**
   * Build rules as Registry does on a page request.
   *
   * @return void
   */
  private function withRegistryRules(): void
  {
    $this->ruleBuilder = new RuleBuilderEventListener();
    EventManager::instance()->on($this->ruleBuilder);
  }

  /**
   * A table, plugin or core.
   *
   * @param string $alias Table alias, with the plugin prefix for plugin tables.
   * @return Table
   */
  private function table(string $alias): Table
  {
    return $this->getTableLocator()->get($alias);
  }

  /**
   * Save a new record, setting the given keys directly the way the plugin's
   * own actions set parent keys.
   *
   * @param string $alias Table alias.
   * @param array<string, mixed> $data Posted data.
   * @param array<string, mixed> $keys Keys set directly.
   * @return EntityInterface
   */
  private function create(string $alias, array $data, array $keys = []): EntityInterface
  {
    $table = $this->table(alias: $alias);
    $entity = $table->newEntity($data);
    $entity->patch($keys, ['guard' => false]);

    return $table->saveOrFail($entity);
  }

  /**
   * A new CO.
   *
   * @return EntityInterface
   */
  private function createCo(): EntityInterface
  {
    return $this->create(alias: 'Cos', data: [
      'name' => 'OA4MP chain ' . bin2hex(random_bytes(4)),
      'description' => 'Oa4mpClient integration test',
      'status' => 'A',
    ]);
  }

  /**
   * A CO with a Server of the plugin's type, an Admin client with a Default
   * configuration and a Named configuration, and an OIDC client with a
   * Callback, a claim and a Claim constraint.
   *
   * @return array<string, EntityInterface>
   */
  private function createChain(): array
  {
    $chain = [];
    $chain['co'] = $this->createCo();
    $chain['server'] = $this->create(alias: 'Servers', data: [
      'co_id' => $chain['co']->id,
      'description' => 'Test admin client',
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => 'A',
    ]);
    $chain['admin'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpAdminClients',
      data: ['server_id' => $chain['server']->id],
      keys: [
        'serverurl' => 'https://oa4mp.example.org/oauth2/oidc-cm',
        'issuer' => 'https://oa4mp.example.org/oauth2',
        'admin_identifier' => 'admin-client-test',
        'secret' => 'not-a-real-secret',
        'qdl_claim_source' => 'COmanageRegistry/default/dynamodb_claims.qdl',
      ]
    );
    $chain['default'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
      data: [
        'aws_region' => 'us-east-2',
        'aws_access_key_identifier' => 'AKIAEXAMPLE',
        'aws_secret_access_key' => 'not-a-real-secret',
        'table_name' => 'registry',
        'partition_key' => 'sub',
        'partition_key_template' => '${sub}',
        'partition_key_claim_name' => 'sub',
      ],
      keys: ['oa4mp_admin_client_id' => $chain['admin']->id]
    );
    $chain['named'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpNamedConfigs',
      data: ['config_name' => 'Project', 'config' => '{"tokens": {}}'],
      keys: ['oa4mp_admin_client_id' => $chain['admin']->id]
    );
    $chain['namedScope'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpScopes',
      data: ['scope' => 'openid'],
      keys: ['oa4mp_named_config_id' => $chain['named']->id]
    );
    $chain['client'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpOidcClients',
      data: [
        'name' => 'Test client',
        'home_url' => 'https://app.example.org/',
        'proxy_limited' => false,
        'public_client' => false,
      ],
      keys: ['oa4mp_admin_client_id' => $chain['admin']->id]
    );
    $chain['callback'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpCallbacks',
      data: ['url' => 'https://app.example.org/callback'],
      keys: ['oa4mp_oidc_client_id' => $chain['client']->id]
    );
    $chain['claim'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpClaims',
      data: [
        'claim_name' => 'isMemberOf',
        'source_model' => 'CoGroupMember',
        'source_model_claim_value_field' => 'member',
        'claim_value_json_format' => 'string',
      ],
      keys: ['oa4mp_oidc_client_id' => $chain['client']->id]
    );
    $chain['constraint'] = $this->create(
      alias: 'Oa4mpClient.Oa4mpClaimConstraints',
      data: ['constraint_field' => 'owner', 'constraint_value' => 'true'],
      keys: ['oa4mp_claim_id' => $chain['claim']->id]
    );

    return $chain;
  }

  /**
   * The CO of a Claim constraint, five links below the core Server row, is
   * the CO of that Server row; so is the CO of a scope reached through a
   * Named configuration rather than an OIDC client.
   */
  public function testTheCoOfAClaimConstraintIsTheCoOfItsServer(): void
  {
    $chain = $this->createChain();

    $this->assertSame(
      $chain['co']->id,
      $this->table(alias: 'Oa4mpClient.Oa4mpClaimConstraints')->findCoForRecord($chain['constraint']->id)
    );
    $this->assertSame(
      $chain['co']->id,
      $this->table(alias: 'Oa4mpClient.Oa4mpScopes')->findCoForRecord($chain['namedScope']->id)
    );
  }

  /**
   * A group from the client's own CO may be its Authorized User Group and its
   * Editor group; Registry's rules refuse a group from another CO.
   */
  public function testGroupsMustBeInTheClientsCo(): void
  {
    $this->withRegistryRules();
    $chain = $this->createChain();
    $other = $this->createCo();

    $groups = $this->table(alias: 'Groups');
    $own = $groups->find()->where(['co_id' => $chain['co']->id])->firstOrFail();
    $foreign = $groups->find()->where(['co_id' => $other->id])->firstOrFail();

    $authorization = $this->create(
      alias: 'Oa4mpClient.Oa4mpAuthorizations',
      data: ['require_active' => true, 'authz_group_id' => $own->id],
      keys: ['oa4mp_oidc_client_id' => $chain['client']->id]
    );
    $this->assertSame($own->id, $authorization->authz_group_id);

    $table = $this->table(alias: 'Oa4mpClient.Oa4mpAccessControls');
    $control = $table->newEntity(['group_id' => $foreign->id]);
    $control->set('oa4mp_oidc_client_id', $chain['client']->id, ['guard' => false]);

    $this->assertFalse($table->save($control));
    $this->assertArrayHasKey('group_id', $control->getErrors());
  }

  /**
   * A Callback URL can be on a client once. The same URL on another client
   * is fine.
   */
  public function testADuplicateCallbackOnOneClientFails(): void
  {
    $chain = $this->createChain();
    $table = $this->table(alias: 'Oa4mpClient.Oa4mpCallbacks');

    $duplicate = $table->newEntity(['url' => ' https://app.example.org/callback ']);
    $duplicate->set('oa4mp_oidc_client_id', $chain['client']->id, ['guard' => false]);

    $this->assertFalse($table->save($duplicate));
    $this->assertArrayHasKey('callbackUnique', $duplicate->getError('url'));

    $otherClient = $this->create(
      alias: 'Oa4mpClient.Oa4mpOidcClients',
      data: ['name' => 'Other client', 'home_url' => 'https://other.example.org/', 'proxy_limited' => false],
      keys: ['oa4mp_admin_client_id' => $chain['admin']->id]
    );
    $this->create(
      alias: 'Oa4mpClient.Oa4mpCallbacks',
      data: ['url' => 'https://app.example.org/callback'],
      keys: ['oa4mp_oidc_client_id' => $otherClient->id]
    );
  }

  /**
   * A home URL posted with surrounding spaces is stored without them.
   */
  public function testAHomeUrlIsStoredTrimmed(): void
  {
    $chain = $this->createChain();

    $client = $this->create(
      alias: 'Oa4mpClient.Oa4mpOidcClients',
      data: ['name' => 'Spaced', 'home_url' => "  https://spaced.example.org/home \t", 'proxy_limited' => false],
      keys: ['oa4mp_admin_client_id' => $chain['admin']->id]
    );

    $stored = $this->table(alias: 'Oa4mpClient.Oa4mpOidcClients')->get($client->id);
    $this->assertSame('https://spaced.example.org/home', $stored->home_url);
  }

  /**
   * An OIDC client has at most one record of each one-to-one setting.
   */
  public function testASecondOneToOneRecordFails(): void
  {
    $chain = $this->createChain();
    $keys = ['oa4mp_oidc_client_id' => $chain['client']->id];

    $this->create(alias: 'Oa4mpClient.Oa4mpRefreshTokens', data: ['token_lifetime' => 1296000], keys: $keys);

    $table = $this->table(alias: 'Oa4mpClient.Oa4mpRefreshTokens');
    $second = $table->newEntity(['token_lifetime' => 100]);
    $second->patch($keys, ['guard' => false]);

    $this->assertFalse($table->save($second));
    $this->assertArrayHasKey('onePerParent', $second->getError('oa4mp_oidc_client_id'));
  }

  /**
   * Cloning a CO's Servers into another CO copies no plugin record: no
   * Server of the plugin's type is cloned at all, and the plugin's tables
   * hold the same rows before and after. The CO has two Admin clients, one
   * with OIDC clients and Named configurations and one, newly set up, with
   * neither.
   */
  public function testCloningACoCopiesNoPluginRow(): void
  {
    $chain = $this->createChain();
    $target = $this->createCo();

    $bareServer = $this->create(alias: 'Servers', data: [
      'co_id' => $chain['co']->id,
      'description' => 'Admin client with no clients',
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => 'A',
    ]);
    $this->create(
      alias: 'Oa4mpClient.Oa4mpAdminClients',
      data: ['server_id' => $bareServer->id],
      keys: [
        'serverurl' => 'https://oa4mp.example.org/oauth2/oidc-cm',
        'issuer' => 'https://oa4mp.example.org/oauth2',
        'admin_identifier' => 'admin-client-bare',
        'secret' => 'not-a-real-secret',
        'qdl_claim_source' => 'COmanageRegistry/default/dynamodb_claims.qdl',
      ]
    );

    $before = $this->pluginRowCounts();

    $out = new StubConsoleOutput();
    $err = new StubConsoleOutput();
    $locator = TableRegistry::getTableLocator();

    try {
      (new CloneCommand())->run(
        ['--co_id', (string)$chain['co']->id, '--target_co_id', (string)$target->id, '--model', 'Servers'],
        new ConsoleIo($out, $err)
      );
    } finally {
      // The clone command turns fallback table classes off for the process.
      $locator->allowFallbackClass(true);
    }

    $this->assertStringContainsString('Cloning Servers ' . $chain['server']->id, $out->output());
    $this->assertStringContainsString('Cloning Servers ' . $bareServer->id, $out->output());
    $this->assertSame($before, $this->pluginRowCounts(), 'the clone wrote plugin rows');
    $this->assertSame(
      0,
      $this->table(alias: 'Servers')->find()
        ->where(['co_id' => $target->id, 'plugin' => 'Oa4mpClient.Oa4mpAdminClients'])
        ->count(),
      'the clone created a Server of the plugin\'s type in the new CO'
    );
    $this->assertStringContainsString('oa4mp_admin_client.server_id', $err->output());
  }

  /**
   * A save Registry's CO cloning makes, which carries the save option
   * "clone", is refused for a new Admin client and for a stored one.
   */
  public function testAnAdminClientSaveFromCloningIsRefused(): void
  {
    $chain = $this->createChain();
    $table = $this->table(alias: 'Oa4mpClient.Oa4mpAdminClients');

    $copy = $table->newEntity(['server_id' => $chain['server']->id]);
    $this->assertFalse($table->save($copy, ['clone' => true]));
    $this->assertArrayHasKey('notCloned', $copy->getError('server_id'));

    $stored = $table->get($chain['admin']->id);
    $stored->set('issuer', 'https://elsewhere.example.org/oauth2', ['guard' => false]);
    $this->assertFalse($table->save($stored, ['clone' => true]));
    $this->assertArrayHasKey('notCloned', $stored->getError('server_id'));

    $this->assertSame(
      'https://oa4mp.example.org/oauth2',
      $table->get($chain['admin']->id)->issuer
    );
  }

  /**
   * The number of rows in each plugin table, archived and deleted rows
   * included.
   *
   * @return array<string, int>
   */
  private function pluginRowCounts(): array
  {
    $json = file_get_contents(dirname(__DIR__, 4) . '/config/plugin.json');
    $tables = array_keys(json_decode((string)$json, true, flags: JSON_THROW_ON_ERROR)['schema']['tables']);
    $connection = ConnectionManager::get('default');
    $counts = [];

    foreach ($tables as $table) {
      $counts[$table] = (int)$connection->execute("SELECT COUNT(*) FROM $table")->fetchColumn(0);
    }

    return $counts;
  }
}
