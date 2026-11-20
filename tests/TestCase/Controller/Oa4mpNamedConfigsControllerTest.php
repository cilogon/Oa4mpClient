<?php
/**
 * COmanage Registry Oa4mpClient Plugin Named Configuration Pages Test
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

use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;

/**
 * The Named configuration pages of an Admin client, driven through
 * Registry's own request handling with people signed in the way Registry's
 * login signs them in. See Oa4mpAdminClientsControllerTest for why each
 * request starts with an empty table registry and event manager.
 */
class Oa4mpNamedConfigsControllerTest extends TestCase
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
   * A placeholder cfg document.
   */
  private const CONFIG = '{"tokens": {"identity": {"type": "identity"}}, "comment": "placeholder"}';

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
   * Restore the allowlist and the test alias.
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
   * POST a plugin form as a fresh request. The plugin's routes check no CSRF
   * token.
   *
   * @param string               $url  URL
   * @param array<string, mixed> $data Form data
   * @return void
   */
  private function postForm(string $url, array $data = []): void
  {
    $this->freshRequest();
    $this->_securityToken = true;
    $this->_csrfToken = false;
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

    foreach ($this->_flashMessages as $list) {
      foreach ((array)$list as $flash) {
        $messages[] = $flash['message'] ?? '';
      }
    }

    return implode("\n", $messages);
  }

  /**
   * The stored Named configurations of an Admin client.
   *
   * @param int $adminClientId Admin client ID
   * @return array<int, EntityInterface>
   */
  private function definitions(int $adminClientId): array
  {
    $this->getTableLocator()->clear();

    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpNamedConfigs')->find()
      ->where(['oa4mp_admin_client_id' => $adminClientId])
      ->all()
      ->toList();
  }

  /**
   * The stored scopes of a Named configuration, oldest first, keyed by id.
   *
   * @param int $namedConfigId Named configuration ID
   * @return array<int, string>
   */
  private function scopes(int $namedConfigId): array
  {
    $this->getTableLocator()->clear();

    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpScopes')->find()
      ->where(['oa4mp_named_config_id' => $namedConfigId])
      ->orderBy(['id' => 'ASC'])
      ->all()
      ->combine('id', 'scope')
      ->toArray();
  }

  /**
   * A stored Named configuration with scopes.
   *
   * @param int                $adminClientId Admin client ID
   * @param array<int, string> $scopes        Its scopes
   * @return int                              Named configuration ID
   */
  private function createDefinition(int $adminClientId, array $scopes = ['openid']): int
  {
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'config_name' => 'Stored definition',
      'description' => 'Placeholder',
      'config' => self::CONFIG,
    ])->id;

    foreach ($scopes as $scope) {
      $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: ['oa4mp_named_config_id' => $id, 'scope' => $scope]);
    }

    return $id;
  }

  /**
   * An allowed platform administrator adds a definition with valid JSON,
   * standard scopes and additional scopes, sees it on its pages, and edits
   * its scopes. openid is always kept, and a scope kept keeps its row.
   *
   * @return void
   */
  public function testADefinitionWithValidJsonAndScopesIsSaved(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);

    $this->signIn($this->listedAdmin);
    $this->getPage('/oa4mp-client/oa4mp-named-configs/add?oa4mp_admin_client_id=' . $adminClient->id);
    $this->assertResponseOk();

    $this->postForm('/oa4mp-client/oa4mp-named-configs/add?oa4mp_admin_client_id=' . $adminClient->id, [
      'oa4mp_admin_client_id' => $adminClient->id,
      'config_name' => '  GA4GH passports  ',
      'description' => 'Passport claims for the project',
      'config' => self::CONFIG,
      'scopes' => ['profile', 'email'],
      'additional_scopes' => "ga4gh_passport_v1\nstorage.read:/public  storage.read:/public\n",
    ]);

    $definitions = $this->definitions($adminClient->id);
    $this->assertCount(1, $definitions, $this->flashText());
    $definition = $definitions[0];
    $this->assertRedirectContains('/oa4mp-client/oa4mp-named-configs/edit/' . $definition->id);
    $this->assertSame('GA4GH passports', $definition->config_name);
    $this->assertSame(self::CONFIG, $definition->config);
    $this->assertSame(
      ['openid', 'profile', 'email', 'ga4gh_passport_v1', 'storage.read:/public'],
      array_values($this->scopes($definition->id))
    );

    foreach (
      [
        '/oa4mp-client/oa4mp-named-configs/edit/' . $definition->id,
        '/oa4mp-client/oa4mp-named-configs/view/' . $definition->id,
        '/oa4mp-client/oa4mp-named-configs/index?oa4mp_admin_client_id=' . $adminClient->id,
      ] as $url
    ) {
      $this->getPage($url);
      $this->assertResponseOk($url);
      $this->assertResponseContains('GA4GH passports', $url);
    }

    $this->getPage('/oa4mp-client/oa4mp-named-configs/edit/' . $definition->id);
    $this->assertResponseContains('storage.read:/public');
    $this->assertResponseContains('storage.${action}');

    $before = $this->scopes($definition->id);
    $this->postForm('/oa4mp-client/oa4mp-named-configs/edit/' . $definition->id, [
      'config_name' => 'GA4GH passports',
      'description' => '',
      'config' => self::CONFIG,
      'scopes' => ['profile', 'org.cilogon.userinfo'],
      'additional_scopes' => 'ga4gh_passport_v1',
    ]);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-named-configs/edit/' . $definition->id);

    $after = $this->scopes($definition->id);
    $this->assertSame(
      ['openid', 'profile', 'ga4gh_passport_v1', 'org.cilogon.userinfo'],
      array_values($after)
    );
    $this->assertSame(array_search('openid', $before, true), array_search('openid', $after, true));
    $this->assertSame(
      array_search('ga4gh_passport_v1', $before, true),
      array_search('ga4gh_passport_v1', $after, true)
    );
  }

  /**
   * A definition whose config is not valid JSON is refused with a message,
   * on add and on edit, and nothing is saved.
   *
   * @return void
   */
  public function testADefinitionWithInvalidJsonIsRejected(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);
    $storedId = $this->createDefinition(adminClientId: $adminClient->id, scopes: ['openid', 'email']);
    $storedScopes = $this->scopes($storedId);
    $scopeRows = $this->getTableLocator()->get('Oa4mpClient.Oa4mpScopes')->find()->count();

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-named-configs/add?oa4mp_admin_client_id=' . $adminClient->id, [
      'oa4mp_admin_client_id' => $adminClient->id,
      'config_name' => 'Broken',
      'config' => '{"tokens": {not json',
      'scopes' => ['profile'],
      'additional_scopes' => 'ga4gh_passport_v1',
    ]);

    $this->assertNoRedirect();
    $this->assertStringContainsString('The config must be valid JSON', $this->flashText());
    $this->assertResponseContains('ga4gh_passport_v1');
    $this->assertSame([$storedId], array_map(fn($d) => $d->id, $this->definitions($adminClient->id)));
    $this->assertSame($scopeRows, $this->getTableLocator()->get('Oa4mpClient.Oa4mpScopes')->find()->count());

    $this->postForm('/oa4mp-client/oa4mp-named-configs/edit/' . $storedId, [
      'config_name' => 'Renamed',
      'config' => 'not json',
      'scopes' => ['profile'],
      'additional_scopes' => '',
    ]);

    $this->assertNoRedirect();
    $this->assertStringContainsString('The config must be valid JSON', $this->flashText());
    $stored = $this->definitions($adminClient->id)[0];
    $this->assertSame('Stored definition', $stored->config_name);
    $this->assertSame(self::CONFIG, $stored->config);
    $this->assertSame($storedScopes, $this->scopes($storedId));
  }

  /**
   * A platform administrator the allowlist excludes, and a CO
   * administrator, can neither see, add, edit nor delete a definition.
   *
   * @return void
   */
  public function testAPersonTheAllowlistExcludesIsRefused(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);
    $id = $this->createDefinition(adminClientId: $adminClient->id);
    $scopes = $this->scopes($id);

    foreach ([$this->unlistedAdmin, $this->coAdmin] as $login) {
      $this->signIn($login);

      foreach (
        [
          '/oa4mp-client/oa4mp-named-configs/index?oa4mp_admin_client_id=' . $adminClient->id,
          '/oa4mp-client/oa4mp-named-configs/add?oa4mp_admin_client_id=' . $adminClient->id,
          '/oa4mp-client/oa4mp-named-configs/edit/' . $id,
          '/oa4mp-client/oa4mp-named-configs/view/' . $id,
        ] as $url
      ) {
        $this->getPage($url);
        $this->assertRedirectNotContains('/oa4mp-client/', "$login $url");
        $this->assertResponseNotContains('Stored definition', "$login $url");
      }

      $this->postForm('/oa4mp-client/oa4mp-named-configs/add?oa4mp_admin_client_id=' . $adminClient->id, [
        'oa4mp_admin_client_id' => $adminClient->id,
        'config_name' => "Added by $login",
        'config' => self::CONFIG,
      ]);
      $this->postForm('/oa4mp-client/oa4mp-named-configs/edit/' . $id, [
        'config_name' => "Edited by $login",
        'config' => '{}',
        'additional_scopes' => 'attacker',
      ]);
      $this->postForm('/oa4mp-client/oa4mp-named-configs/delete/' . $id);

      $definitions = $this->definitions($adminClient->id);
      $this->assertCount(1, $definitions, $login);
      $this->assertSame('Stored definition', $definitions[0]->config_name, $login);
      $this->assertSame(self::CONFIG, $definitions[0]->config, $login);
      $this->assertSame($scopes, $this->scopes($id), $login);
    }
  }

  /**
   * Deleting a definition that an OIDC client uses fails with a message and
   * leaves the definition, its scopes and the client's reference in place.
   * A definition no client uses is deleted with its scopes.
   *
   * @return void
   */
  public function testDeletingADefinitionAClientUsesFails(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);
    $used = $this->createDefinition(adminClientId: $adminClient->id, scopes: ['openid', 'profile']);
    $unused = $this->createDefinition(adminClientId: $adminClient->id, scopes: ['openid']);
    $clientId = $this->createClient($adminClient->id);

    $clients = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients');
    $clients->updateAll(['oa4mp_named_config_id' => $used], ['id' => $clientId]);
    $usedScopes = $this->scopes($used);

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-named-configs/delete/' . $used);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-named-configs/edit/' . $used);
    $this->assertStringContainsString('1 OIDC client uses this Named Configuration', $this->flashText());
    $this->assertContains($used, array_map(fn($d) => $d->id, $this->definitions($adminClient->id)));
    $this->assertSame($usedScopes, $this->scopes($used));

    $this->getTableLocator()->clear();
    $client = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->get($clientId);
    $this->assertSame($used, (int)$client->oa4mp_named_config_id);

    $this->postForm('/oa4mp-client/oa4mp-named-configs/delete/' . $unused);

    $this->assertSame([$used], array_map(fn($d) => $d->id, $this->definitions($adminClient->id)));
    $this->assertSame([], $this->scopes($unused));
  }

  /**
   * A hand-built post that names another record id or another Admin client
   * leaves the definition's links unchanged, and a value outside the
   * standard scopes in the standard scope list is refused.
   *
   * @return void
   */
  public function testAHandBuiltPostLeavesTheLinksUnchanged(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: self::SETTINGS);
    $other = $this->createAdminClient(coId: $this->createCo(), settings: self::SETTINGS);
    $id = $this->createDefinition(adminClientId: $adminClient->id);

    $this->signIn($this->listedAdmin);
    $this->postForm('/oa4mp-client/oa4mp-named-configs/edit/' . $id, [
      'id' => $id + 1000,
      'oa4mp_admin_client_id' => $other->id,
      'config_name' => 'Renamed',
      'config' => self::CONFIG,
    ]);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-named-configs/edit/' . $id);

    $definitions = $this->definitions($adminClient->id);
    $this->assertCount(1, $definitions);
    $this->assertSame($id, $definitions[0]->id);
    $this->assertSame('Renamed', $definitions[0]->config_name);
    $this->assertSame([], $this->definitions($other->id));

    $this->postForm('/oa4mp-client/oa4mp-named-configs/edit/' . $id, [
      'config_name' => 'Renamed again',
      'config' => self::CONFIG,
      'scopes' => ['edu.uiuc.ncsa.myproxy.getcert'],
    ]);
    $this->assertNoRedirect();
    $this->assertStringContainsString('is not one of the standard scopes', $this->flashText());
    $this->assertSame('Renamed', $this->definitions($adminClient->id)[0]->config_name);
    $this->assertSame(['openid'], array_values($this->scopes($id)));
  }
}
