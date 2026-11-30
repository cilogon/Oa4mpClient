<?php
/**
 * COmanage Registry Oa4mpClient Plugin Admin Client Pages Test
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

namespace Oa4mpClient\Test\TestCase\Controller;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;

/**
 * The Admin client pages, driven through Registry's own request handling:
 * the plugin's pages, core's Servers pages, and core's REST API, with people
 * signed in the way Registry's login signs them in.
 *
 * Each request starts with an empty table registry and global event
 * manager, as each web request starts in a fresh process: every table builds
 * its rules after the plugin's listeners are registered, and core's own
 * listeners are registered once.
 */
class Oa4mpAdminClientsControllerTest extends TestCase
{
  use IntegrationTestTrait;
  use RegistryRecordsTrait;

  /**
   * Placeholder settings for an Admin client. Nothing contacts this server.
   */
  private const SETTINGS = [
    'mail' => 'oa4mp-ops@example.org',
    'serverurl' => 'https://oa4mp.example.org/oauth2/oidc-cm',
    'issuer' => 'https://oa4mp.example.org',
    'admin_identifier' => 'admin:placeholder',
    'secret' => 'placeholder-admin-secret-stored',
    'qdl_claim_source' => 'COmanageRegistry/default/dynamodb_claims.qdl',
  ];

  /**
   * Placeholder DynamoDB Default configuration.
   */
  private const DYNAMO = [
    'aws_region' => 'us-east-2',
    'table_name' => 'placeholder-table',
    'aws_access_key_identifier' => 'placeholder-access-key-id',
    'aws_secret_access_key' => 'placeholder-aws-secret-stored',
    'partition_key' => 'PartitionKey',
    'partition_key_template' => 'identifier#oidcsub#%%CLAIM_VALUE%%',
    'partition_key_claim_name' => 'sub',
    'sort_key' => '',
    'sort_key_template' => '',
  ];

  /**
   * The CO the tests work in.
   */
  private int $coId;

  /**
   * A platform administrator the allowlist names.
   */
  private string $listedAdmin;

  /**
   * A platform administrator the allowlist does not name.
   */
  private string $unlistedAdmin;

  /**
   * An administrator of the CO, not a platform administrator.
   */
  private string $coAdmin;

  /**
   * The allowlist before the test.
   */
  private string|false $savedAllowlist;

  /**
   * Use Registry's own connection name, as OwnershipChainTest explains, and
   * set up the people every test signs in as.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();

    ConnectionManager::dropAlias('default');
    $this->getTableLocator()->clear();

    $this->enableSecurityToken();
    $this->enableRetainFlashMessages();

    $this->coId = $this->createCo();
    $comanageCoId = $this->comanageCoId();
    $platformAdmins = $this->adminsGroupId(coId: $comanageCoId);

    $this->listedAdmin = $this->login('listed-admin');
    $this->unlistedAdmin = $this->login('unlisted-admin');
    $this->coAdmin = $this->login('co-admin');

    $this->createPerson(coId: $comanageCoId, login: $this->listedAdmin, groupIds: [$platformAdmins]);
    $this->createPerson(coId: $comanageCoId, login: $this->unlistedAdmin, groupIds: [$platformAdmins]);
    $this->createPerson(coId: $this->coId, login: $this->coAdmin, groupIds: [$this->adminsGroupId(coId: $this->coId)]);

    $this->savedAllowlist = getenv(RoleResolver::ALLOWLIST_ENV);
    putenv(RoleResolver::ALLOWLIST_ENV . '=' . $this->listedAdmin);
  }

  /**
   * Restore the allowlist, the request globals and the test alias.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    putenv(
      $this->savedAllowlist === false
        ? RoleResolver::ALLOWLIST_ENV
        : RoleResolver::ALLOWLIST_ENV . '=' . $this->savedAllowlist
    );
    unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);

    ConnectionManager::alias('test', 'default');
    $this->getTableLocator()->clear();

    parent::tearDown();
  }

  /**
   * Sign in to the web pages as a login identifier.
   *
   * @param string $login Login identifier
   * @return void
   */
  private function signIn(string $login): void
  {
    $this->session(['Auth' => ['external' => ['user' => $login]]]);
  }

  /**
   * Start a fresh request.
   *
   * @return void
   */
  private function freshRequest(): void
  {
    $this->getTableLocator()->clear();
    EventManager::instance(new EventManager());
    $this->_flashMessages = [];
  }

  /**
   * GET a page as a fresh request.
   *
   * @param string $url URL
   * @return void
   */
  private function getPage(string $url): void
  {
    $this->freshRequest();
    $this->get($url);
  }

  /**
   * POST a form as a fresh request. Core's pages check a CSRF token; the
   * plugin's routes, like core plugins' routes, do not, and a form there
   * carries no CSRF field.
   *
   * @param string               $url  URL
   * @param array<string, mixed> $data Form data
   * @return void
   */
  private function postForm(string $url, array $data = []): void
  {
    $this->freshRequest();
    $this->_securityToken = true;
    $this->_csrfToken = !str_starts_with($url, '/oa4mp-client/');
    $this->post($url, $data);
  }

  /**
   * Every flash message the last request left, as one string.
   *
   * @return string
   */
  private function flashText(): string
  {
    $messages = [];

    foreach ($this->_flashMessages as $key => $list) {
      foreach ((array)$list as $flash) {
        $messages[] = $flash['message'] ?? '';
      }
    }

    return implode("\n", $messages);
  }

  /**
   * The stored Admin client, or null when it is gone.
   *
   * @param int $id Admin client ID
   * @return EntityInterface|null
   */
  private function storedAdminClient(int $id): ?EntityInterface
  {
    $this->getTableLocator()->clear();

    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find()
      ->where(['Oa4mpAdminClients.id' => $id])
      ->first();
  }

  /**
   * Whether a record is still present (not deleted).
   *
   * @param string $alias Table alias
   * @param int    $id    Record ID
   * @return bool
   */
  private function exists(string $alias, int $id): bool
  {
    $this->getTableLocator()->clear();
    $table = $this->getTableLocator()->get($alias);

    return $table->find()->where([$table->aliasField('id') => $id])->count() === 1;
  }

  /**
   * A configured Admin client with a Default configuration.
   *
   * @return EntityInterface The Admin client
   */
  private function configuredAdminClient(): EntityInterface
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);

    $this->create(
      alias: 'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
      data: ['oa4mp_admin_client_id' => $adminClient->id] + self::DYNAMO
    );

    return $adminClient;
  }

  /**
   * A platform API user privileged in the test CO, sending its credentials
   * with the next requests.
   *
   * @return void
   */
  private function signInToApi(): void
  {
    $username = 'co_' . $this->coId . '.oa4mp' . bin2hex(random_bytes(3));
    $key = 'placeholder-api-key-' . bin2hex(random_bytes(6));

    $this->create(alias: 'ApiUsers', data: [
      'co_id' => $this->coId,
      'username' => $username,
      'api_key' => $key,
      'privileged' => true,
      'status' => SuspendableStatusEnum::Active,
    ]);

    $_SERVER['PHP_AUTH_USER'] = $username;
    $_SERVER['PHP_AUTH_PW'] = $key;
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
  }

  /**
   * Send a REST API request as the signed-in API user.
   *
   * @param string      $method HTTP method
   * @param string      $url    URL
   * @param string|null $body   JSON body
   * @return void
   */
  private function api(string $method, string $url, ?string $body = null): void
  {
    $this->freshRequest();
    $this->_csrfToken = false;
    $this->_securityToken = false;
    $this->configRequest(['headers' => [
      'Accept' => 'application/json',
      'Content-Type' => 'application/json',
    ]]);

    match ($method) {
      'POST' => $this->post($url, (string)$body),
      'DELETE' => $this->delete($url),
    };
  }

  /**
   * An allowed platform administrator creates an Admin client the Registry 5
   * way, by adding a Server of this type, then saves its settings and its
   * Default configuration. No page shows either secret back.
   *
   * @return void
   */
  public function testAnAllowedPlatformAdminCreatesAnAdminClientWithItsDefaultConfiguration(): void
  {
    $secret = 'placeholder-admin-secret-' . bin2hex(random_bytes(4));
    $awsSecret = 'placeholder-aws-secret-' . bin2hex(random_bytes(4));
    $bodies = [];

    $this->signIn($this->listedAdmin);
    $this->postForm('/servers/add', [
      'co_id' => $this->coId,
      'description' => 'Development OA4MP',
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => SuspendableStatusEnum::Active,
    ]);

    $server = $this->getTableLocator()->get('Servers')->find()
      ->where(['co_id' => $this->coId, 'description' => 'Development OA4MP'])
      ->firstOrFail();
    $adminClient = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find()
      ->where(['server_id' => $server->id])
      ->firstOrFail();
    $this->assertRedirectContains('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);
    $this->assertFalse($adminClient->isConfigured());

    $this->postForm(
      '/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id,
      ['secret' => $secret] + self::SETTINGS
    );
    $this->assertRedirectContains('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);

    $this->getPage('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);
    $this->assertResponseOk();
    $bodies[] = (string)$this->_response->getBody();

    $this->postForm(
      '/oa4mp-client/oa4mp-default-dynamo-configs/add?oa4mp_admin_client_id=' . $adminClient->id,
      ['oa4mp_admin_client_id' => $adminClient->id, 'aws_secret_access_key' => $awsSecret] + self::DYNAMO
    );
    $config = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->firstOrFail();
    $this->assertRedirectContains('/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $config->id);

    foreach (
      [
        '/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $config->id,
        '/oa4mp-client/oa4mp-default-dynamo-configs/index?oa4mp_admin_client_id=' . $adminClient->id,
        '/oa4mp-client/oa4mp-admin-clients/view/' . $adminClient->id,
        '/oa4mp-client/oa4mp-admin-clients/index',
      ] as $url
    ) {
      $this->getPage($url);
      $this->assertResponseOk($url);
      $bodies[] = (string)$this->_response->getBody();
    }

    $stored = $this->storedAdminClient($adminClient->id);
    $this->assertTrue($stored->isConfigured());
    $this->assertSame($secret, $stored->secret);
    $this->assertSame(self::SETTINGS['serverurl'], $stored->serverurl);
    $this->assertSame($awsSecret, $config->aws_secret_access_key);
    $this->assertSame((int)$server->id, (int)$stored->server_id);

    foreach ($bodies as $body) {
      $this->assertStringNotContainsString($secret, $body);
      $this->assertStringNotContainsString($awsSecret, $body);
    }
    $this->assertStringContainsString(self::SETTINGS['admin_identifier'], $bodies[0]);
  }

  /**
   * Saving either form with its secret left blank keeps the stored secret,
   * and saving the Default configuration twice leaves one row.
   *
   * @return void
   */
  public function testSavingWithTheSecretLeftBlankKeepsTheStoredSecret(): void
  {
    $adminClient = $this->configuredAdminClient();
    $configs = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs');
    $configId = $configs->find()->where(['oa4mp_admin_client_id' => $adminClient->id])->firstOrFail()->id;

    $this->signIn($this->listedAdmin);
    $this->postForm(
      '/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id,
      ['secret' => '', 'issuer' => 'https://renamed.example.org'] + self::SETTINGS
    );
    $this->assertRedirectContains('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);

    foreach (['first', 'second'] as $table) {
      $this->postForm(
        '/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $configId,
        ['aws_secret_access_key' => '', 'table_name' => $table] + self::DYNAMO
      );
      $this->assertRedirectContains('/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $configId);
    }

    $stored = $this->storedAdminClient($adminClient->id);
    $this->assertSame('https://renamed.example.org', $stored->issuer);
    $this->assertSame(self::SETTINGS['secret'], $stored->secret);

    $this->getTableLocator()->clear();
    $rows = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->all()
      ->toList();
    $this->assertCount(1, $rows);
    $this->assertSame('second', $rows[0]->table_name);
    $this->assertSame(self::DYNAMO['aws_secret_access_key'], $rows[0]->aws_secret_access_key);
  }

  /**
   * A CO administrator who is not a platform administrator, and a platform
   * administrator the allowlist does not name, can neither view nor edit an
   * Admin client's settings or its Default configuration.
   *
   * @return void
   */
  public function testOnlyAnAllowedPlatformAdminSeesOrEditsTheSettings(): void
  {
    $adminClient = $this->configuredAdminClient();
    $configId = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->firstOrFail()
      ->id;

    foreach ([$this->coAdmin, $this->unlistedAdmin] as $login) {
      $this->signIn($login);

      foreach (
        [
          '/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id,
          '/oa4mp-client/oa4mp-admin-clients/view/' . $adminClient->id,
          '/oa4mp-client/oa4mp-admin-clients/index',
          '/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $configId,
        ] as $url
      ) {
        $this->getPage($url);
        $this->assertRedirectNotContains('/oa4mp-client/', "$login $url");
        $this->assertResponseNotContains(self::SETTINGS['serverurl'], "$login $url");
      }

      $this->postForm(
        '/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id,
        ['serverurl' => 'https://attacker.example.org/'] + self::SETTINGS
      );
      $this->postForm(
        '/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $configId,
        ['table_name' => 'attacker-table'] + self::DYNAMO
      );
    }

    $this->signIn($this->listedAdmin);
    $this->getPage('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);
    $this->assertResponseOk();

    $this->assertSame(self::SETTINGS['serverurl'], $this->storedAdminClient($adminClient->id)->serverurl);
    $this->assertSame(
      self::DYNAMO['table_name'],
      $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->get($configId)->table_name
    );
  }

  /**
   * A CO administrator can open the delegate page and set the management
   * group to a group of the CO, as in 7.0.0, but not to a group of another
   * CO.
   *
   * @return void
   */
  public function testACoAdminDelegatesToAGroupOfTheCo(): void
  {
    $adminClient = $this->configuredAdminClient();
    $managers = $this->createGroup(coId: $this->coId, name: 'OIDC Client Managers');
    $elsewhere = $this->createGroup(coId: $this->createCo(), name: 'Other CO Managers');

    $this->signIn($this->coAdmin);
    $this->getPage('/oa4mp-client/oa4mp-admin-clients/delegate/' . $adminClient->id);
    $this->assertResponseOk();
    $this->assertResponseContains('OIDC Client Managers');
    $this->assertResponseNotContains('Other CO Managers');
    $this->assertResponseNotContains(self::SETTINGS['serverurl']);

    $this->postForm('/oa4mp-client/oa4mp-admin-clients/delegate/' . $adminClient->id, [
      'manage_group_id' => $managers,
    ]);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-admin-clients/delegate/' . $adminClient->id);
    $this->assertSame($managers, (int)$this->storedAdminClient($adminClient->id)->manage_group_id);

    $this->postForm('/oa4mp-client/oa4mp-admin-clients/delegate/' . $adminClient->id, [
      'manage_group_id' => $elsewhere,
    ]);
    $this->assertSame($managers, (int)$this->storedAdminClient($adminClient->id)->manage_group_id);

    $this->postForm('/oa4mp-client/oa4mp-admin-clients/delegate/' . $adminClient->id, [
      'manage_group_id' => '',
    ]);
    $this->assertNull($this->storedAdminClient($adminClient->id)->manage_group_id);
  }

  /**
   * A Server of this type that a person the allowlist excludes adds on
   * core's Servers page gets a bare Admin client, which that person cannot
   * configure.
   *
   * @return void
   */
  public function testAServerAddedByAnExcludedPersonStaysNotConfigured(): void
  {
    foreach ([$this->coAdmin, $this->unlistedAdmin] as $login) {
      $this->signIn($login);
      $this->postForm('/servers/add', [
        'co_id' => $this->coId,
        'description' => "Added by $login",
        'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
        'status' => SuspendableStatusEnum::Active,
      ]);

      $server = $this->getTableLocator()->get('Servers')->find()
        ->where(['co_id' => $this->coId, 'description' => "Added by $login"])
        ->firstOrFail();
      $adminClient = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find()
        ->where(['server_id' => $server->id])
        ->firstOrFail();

      $this->postForm('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id, self::SETTINGS);
      $this->postForm(
        '/oa4mp-client/oa4mp-default-dynamo-configs/add?oa4mp_admin_client_id=' . $adminClient->id,
        ['oa4mp_admin_client_id' => $adminClient->id] + self::DYNAMO
      );

      $stored = $this->storedAdminClient($adminClient->id);
      $this->assertFalse($stored->isConfigured(), $login);
      $this->assertNull($stored->serverurl, $login);
      $this->assertSame(0, $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->find()
        ->where(['oa4mp_admin_client_id' => $adminClient->id])
        ->count(), $login);
      $this->assertSame(0, $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find('configured')
        ->where(['server_id' => $server->id])
        ->count(), $login);
    }
  }

  /**
   * The plugin's delete action refuses an Admin client that still has OIDC
   * clients, saying how many.
   *
   * @return void
   */
  public function testDeletingAnAdminClientWithClientsIsRefusedWithTheCount(): void
  {
    $adminClient = $this->configuredAdminClient();
    $clients = [$this->createClient($adminClient->id), $this->createClient($adminClient->id)];

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-admin-clients/delete/' . $adminClient->id);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);
    $this->assertStringContainsString('still manages 2 OIDC clients', $this->flashText());
    $this->assertTrue($this->exists('Oa4mpClient.Oa4mpAdminClients', $adminClient->id));
    $this->assertTrue($this->exists('Servers', $adminClient->server_id));

    foreach ($clients as $client) {
      $this->assertTrue($this->exists('Oa4mpClient.Oa4mpOidcClients', $client));
    }
  }

  /**
   * The plugin's delete action removes an Admin client without clients,
   * with its Server row and its Default configuration.
   *
   * @return void
   */
  public function testDeletingAnAdminClientWithoutClientsRemovesIt(): void
  {
    $adminClient = $this->configuredAdminClient();
    $configId = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->firstOrFail()
      ->id;

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-admin-clients/delete/' . $adminClient->id);

    $this->assertRedirect('/oa4mp-client/oa4mp-admin-clients');
    $this->assertFalse($this->exists('Oa4mpClient.Oa4mpAdminClients', $adminClient->id));
    $this->assertFalse($this->exists('Servers', $adminClient->server_id));
    $this->assertFalse($this->exists('Oa4mpClient.Oa4mpDefaultDynamoConfigs', $configId));
  }

  /**
   * The plugin's delete action is refused to a CO administrator and to a
   * platform administrator the allowlist does not name.
   *
   * @return void
   */
  public function testOnlyAnAllowedPlatformAdminUsesThePluginDelete(): void
  {
    $adminClient = $this->configuredAdminClient();

    foreach ([$this->coAdmin, $this->unlistedAdmin] as $login) {
      $this->signIn($login);
      $this->postForm('/oa4mp-client/oa4mp-admin-clients/delete/' . $adminClient->id);

      $this->assertTrue($this->exists('Oa4mpClient.Oa4mpAdminClients', $adminClient->id), $login);
      $this->assertTrue($this->exists('Servers', $adminClient->server_id), $login);
    }
  }

  /**
   * Deleting the Server row on core's Servers page is refused, with and
   * without OIDC clients, and the Server row, the Admin client and its
   * clients all remain.
   *
   * @return void
   */
  public function testDeletingTheServerOnCoreServersPageIsRefused(): void
  {
    $withClients = $this->configuredAdminClient();
    $clients = [$this->createClient($withClients->id)];
    $withoutClients = $this->configuredAdminClient();

    foreach ([$this->coAdmin, $this->listedAdmin] as $login) {
      $this->signIn($login);

      foreach (
        [
          'still manages 1 OIDC client' => $withClients,
          'is deleted from its own page' => $withoutClients,
        ] as $refusal => $adminClient
      ) {
        $this->postForm('/servers/delete/' . $adminClient->server_id);

        $this->assertRedirectContains('/servers/edit/' . $adminClient->server_id, $login);
        $this->assertStringContainsString($refusal, $this->flashText(), $login);
        $this->assertTrue($this->exists('Servers', $adminClient->server_id), $login);
        $this->assertTrue($this->exists('Oa4mpClient.Oa4mpAdminClients', $adminClient->id), $login);
      }

      foreach ($clients as $client) {
        $this->assertTrue($this->exists('Oa4mpClient.Oa4mpOidcClients', $client), $login);
      }
    }
  }

  /**
   * Deleting the Server row through core's REST API is refused the same way.
   *
   * @return void
   */
  public function testDeletingTheServerThroughTheRestApiIsRefused(): void
  {
    $withClients = $this->configuredAdminClient();
    $client = $this->createClient($withClients->id);
    $withoutClients = $this->configuredAdminClient();

    $this->signInToApi();

    foreach ([$withClients, $withoutClients] as $adminClient) {
      $this->api('DELETE', '/api/v2/servers/' . $adminClient->server_id . '.json');

      $this->assertResponseCode(400);
      $this->assertResponseContains(
        $adminClient === $withClients ? 'still manages 1 OIDC client' : 'is deleted from its own page'
      );
      $this->assertTrue($this->exists('Servers', $adminClient->server_id));
      $this->assertTrue($this->exists('Oa4mpClient.Oa4mpAdminClients', $adminClient->id));
    }

    $this->assertTrue($this->exists('Oa4mpClient.Oa4mpOidcClients', $client));
  }

  /**
   * A Server of this type added through core's REST API with a nested Admin
   * client object gets a bare Admin client: the nested settings are not
   * mass assigned. The nested object names a Server link, which core's save
   * replaces with the new Server's, so the save succeeds.
   *
   * @return void
   */
  public function testAServerAddedThroughTheRestApiWithANestedAdminClientStaysNotConfigured(): void
  {
    $secret = 'placeholder-nested-secret-' . bin2hex(random_bytes(4));

    $this->signInToApi();
    $this->api('POST', '/api/v2/servers.json', json_encode(['Servers' => [[
      'co_id' => $this->coId,
      'description' => 'Added through the API',
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => SuspendableStatusEnum::Active,
      'oa4mp_admin_client' => [
        'server_id' => 1,
        'secret' => $secret,
        'manage_group_id' => $this->adminsGroupId($this->coId),
      ] + self::SETTINGS,
    ]]]));
    $this->assertResponseSuccess();

    $this->getTableLocator()->clear();
    $server = $this->getTableLocator()->get('Servers')->find()
      ->where(['co_id' => $this->coId, 'description' => 'Added through the API'])
      ->firstOrFail();
    $adminClients = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients');
    $adminClient = $adminClients->find()->where(['server_id' => $server->id])->firstOrFail();

    $this->assertFalse($adminClient->isConfigured());
    $this->assertNull($adminClient->serverurl);
    $this->assertNull($adminClient->manage_group_id);
    $this->assertSame(0, $adminClients->find()->where(['secret' => $secret])->count());
  }

  /**
   * Editing the core Server row's description or status changes nothing
   * about what the Admin client can do: it stays configured, its page still
   * works, and its Server row still cannot be deleted from core's page.
   *
   * @return void
   */
  public function testEditingTheServerRowChangesNothingForTheAdminClient(): void
  {
    $adminClient = $this->configuredAdminClient();

    $this->signIn($this->coAdmin);
    $this->postForm('/servers/edit/' . $adminClient->server_id, [
      'co_id' => $this->coId,
      'description' => 'Renamed on the Servers page',
      'status' => SuspendableStatusEnum::Suspended,
    ]);

    $this->getTableLocator()->clear();
    $server = $this->getTableLocator()->get('Servers')->get($adminClient->server_id);
    $this->assertSame(SuspendableStatusEnum::Suspended, $server->status);
    $this->assertSame('Renamed on the Servers page', $server->description);

    $this->assertTrue($this->storedAdminClient($adminClient->id)->isConfigured());
    $this->assertSame(1, $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find('configured')
      ->where(['Oa4mpAdminClients.id' => $adminClient->id])
      ->count());

    $this->postForm('/servers/delete/' . $adminClient->server_id);
    $this->assertTrue($this->exists('Servers', $adminClient->server_id));

    $this->signIn($this->listedAdmin);
    $this->getPage('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id);
    $this->assertResponseOk();
  }

  /**
   * A hand-built post that names another Server row, another record id, or
   * another Admin client leaves every link unchanged.
   *
   * @return void
   */
  public function testAHandBuiltPostNamingOtherRecordsLeavesTheLinksUnchanged(): void
  {
    $adminClient = $this->configuredAdminClient();
    $other = $this->configuredAdminClient();
    $configs = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs');
    $configId = $configs->find()->where(['oa4mp_admin_client_id' => $adminClient->id])->firstOrFail()->id;

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-admin-clients/edit/' . $adminClient->id, [
      'id' => $other->id,
      'server_id' => $other->server_id,
      'manage_group_id' => $this->adminsGroupId($this->coId),
      'issuer' => 'https://changed.example.org',
    ] + self::SETTINGS);
    $this->postForm('/oa4mp-client/oa4mp-default-dynamo-configs/edit/' . $configId, [
      'id' => $configId + 1000,
      'oa4mp_admin_client_id' => $other->id,
      'table_name' => 'changed-table',
    ] + self::DYNAMO);

    $stored = $this->storedAdminClient($adminClient->id);
    $this->assertSame('https://changed.example.org', $stored->issuer);
    $this->assertSame((int)$adminClient->server_id, (int)$stored->server_id);
    $this->assertNull($stored->manage_group_id);
    $this->assertSame(self::SETTINGS['issuer'], $this->storedAdminClient($other->id)->issuer);

    $config = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs')->get($configId);
    $this->assertSame('changed-table', $config->table_name);
    $this->assertSame((int)$adminClient->id, (int)$config->oa4mp_admin_client_id);
  }

  /**
   * The index lists Admin clients across COs for an allowed platform
   * administrator.
   *
   * @return void
   */
  public function testTheIndexListsAdminClientsAcrossCos(): void
  {
    $here = $this->configuredAdminClient();
    $elsewhere = $this->createAdminClient(coId: $this->createCo());

    $this->signIn($this->listedAdmin);
    // Newest first, so the records of this test are on the first page.
    $this->getPage('/oa4mp-client/oa4mp-admin-clients/index?sort=id&direction=desc');

    $this->assertResponseOk();

    foreach ([$here, $elsewhere] as $adminClient) {
      $description = $this->getTableLocator()->get('Servers')->get($adminClient->server_id)->description;
      $this->assertResponseContains($description);
    }
  }
}
