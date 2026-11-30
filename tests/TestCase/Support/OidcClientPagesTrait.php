<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Page Test Support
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

namespace Oa4mpClient\Test\TestCase\Support;

use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventManager;
use Cake\Log\Log;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\Marshaller;
use Oa4mpClient\Lib\Oa4mp\TransportSeam;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;

/**
 * Drives the OIDC client and Callback pages through Registry's own request
 * handling, with a fake OA4MP transport in place of the network and the
 * Registry log captured. See Oa4mpAdminClientsControllerTest for why each
 * request starts with an empty table registry and event manager.
 *
 * The test using this trait extends Cake's TestCase and uses
 * IntegrationTestTrait and RegistryRecordsTrait.
 */
trait OidcClientPagesTrait
{
  /**
   * Placeholder settings for an Admin client. Nothing contacts this server.
   *
   * @var array<string, string>
   */
  protected static array $adminSettings = [
    'mail' => 'oa4mp-ops@example.org',
    'serverurl' => 'https://oa4mp.example.org/oauth2/oidc-cm',
    'issuer' => 'https://oa4mp.example.org',
    'admin_identifier' => 'admin:placeholder',
    'secret' => 'placeholder-admin-secret-stored',
    'qdl_claim_source' => 'COmanageRegistry/default/dynamodb_claims.qdl',
  ];

  /**
   * Placeholder DynamoDB Default configuration.
   *
   * @var array<string, string>
   */
  protected static array $dynamoSettings = [
    'aws_region' => 'us-east-2',
    'table_name' => 'placeholder-table',
    'aws_access_key_identifier' => 'placeholder-access-key-id',
    'aws_secret_access_key' => 'placeholder-aws-secret-stored',
    'partition_key' => 'PartitionKey',
    'partition_key_template' => 'identifier#oidcsub#%%CLAIM_VALUE%%',
    'partition_key_claim_name' => 'sub',
  ];

  /**
   * The name of the log engine that captures what the pages log.
   */
  protected static string $logEngine = 'oa4mp_client_pages_test';

  /**
   * The fake transport the current test's pages use.
   */
  protected FakeTransport $transport;

  /**
   * The allowlist before the test.
   */
  protected string|false $savedAllowlist = false;

  /**
   * Use Registry's own connection name, as OwnershipChainTest explains,
   * capture the log, and start with a fake transport that answers nothing.
   *
   * @return void
   */
  protected function setUpPages(): void
  {
    ConnectionManager::dropAlias('default');
    $this->getTableLocator()->clear();

    $this->enableSecurityToken();
    $this->enableRetainFlashMessages();

    $this->answer();

    Log::drop(static::$logEngine);
    Log::setConfig(static::$logEngine, [
      'className' => 'Array',
      'levels' => [],
      'scopes' => null,
    ]);

    $this->savedAllowlist = getenv(RoleResolver::ALLOWLIST_ENV);
    putenv(RoleResolver::ALLOWLIST_ENV);
  }

  /**
   * Remove the fake transport and the log engine, and restore the test
   * alias and the allowlist.
   *
   * @return void
   */
  protected function tearDownPages(): void
  {
    TransportSeam::replace(null);
    Log::drop(static::$logEngine);

    putenv(
      $this->savedAllowlist === false
        ? RoleResolver::ALLOWLIST_ENV
        : RoleResolver::ALLOWLIST_ENV . '=' . $this->savedAllowlist
    );

    ConnectionManager::alias('test', 'default');
    $this->getTableLocator()->clear();
  }

  /**
   * Give the pages a fresh fake transport with these answers, in order.
   *
   * @param array<string, mixed>|\Throwable ...$answers The answers
   * @return FakeTransport
   */
  protected function answer(array|\Throwable ...$answers): FakeTransport
  {
    $this->transport = new FakeTransport(...$answers);
    TransportSeam::replace($this->transport);

    return $this->transport;
  }

  /**
   * Every line the pages logged, at any level.
   *
   * @return array<int, string>
   */
  protected function logLines(): array
  {
    return Log::engine(static::$logEngine)->read();
  }

  /**
   * Sign in to the web pages as a login identifier.
   *
   * @param string $login Login identifier
   * @return void
   */
  protected function signIn(string $login): void
  {
    $this->session(['Auth' => ['external' => ['user' => $login]]]);
  }

  /**
   * Start a fresh request.
   *
   * @return void
   */
  protected function freshRequest(): void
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
  protected function getPage(string $url): void
  {
    $this->freshRequest();
    $this->get($url);
  }

  /**
   * POST a form as a fresh request. Core's pages check a CSRF token; the
   * plugin's routes, like core plugins' routes, do not.
   *
   * @param string               $url  URL
   * @param array<string, mixed> $data Form data
   * @return void
   */
  protected function postForm(string $url, array $data = []): void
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
  protected function flashText(): string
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
   * A configured Admin client with a DynamoDB Default configuration.
   *
   * @param int                  $coId     CO ID
   * @param array<string, mixed> $settings Settings to change
   * @return EntityInterface
   */
  protected function configuredAdminClient(int $coId, array $settings = []): EntityInterface
  {
    $adminClient = $this->createAdminClient(coId: $coId, settings: $settings + static::$adminSettings);

    $this->create(
      alias: 'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
      data: ['oa4mp_admin_client_id' => $adminClient->id] + static::$dynamoSettings
    );

    return $adminClient;
  }

  /**
   * A stored confidential client as the add page leaves it: an OA4MP
   * identifier, a contact email, the openid scope, its own copy of the
   * DynamoDB Default configuration and Require Active Status on.
   *
   * @param int    $adminClientId Admin client ID
   * @param string $name          Client name
   * @return int                  OIDC client ID
   */
  protected function storedClient(int $adminClientId, string $name = 'Stored client'): int
  {
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => $name,
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => false,
    ])->id;

    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $id,
      'mail' => 'owner@example.org',
    ]);
    $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: [
      'oa4mp_oidc_client_id' => $id,
      'scope' => 'openid',
    ]);
    $this->create(
      alias: 'Oa4mpClient.Oa4mpDynamoConfigs',
      data: ['oa4mp_oidc_client_id' => $id] + static::$dynamoSettings
    );
    $this->create(alias: 'Oa4mpClient.Oa4mpAuthorizations', data: [
      'oa4mp_oidc_client_id' => $id,
      'require_active' => true,
    ]);

    return $id;
  }

  /**
   * Give a client an Editor group.
   *
   * @param int $clientId OIDC client ID
   * @param int $groupId  Group ID
   * @return void
   */
  protected function setEditorGroup(int $clientId, int $groupId): void
  {
    $this->create(alias: 'Oa4mpClient.Oa4mpAccessControls', data: [
      'oa4mp_oidc_client_id' => $clientId,
      'group_id' => $groupId,
    ]);
  }

  /**
   * A stored client, fresh from the database.
   *
   * @param int $id OIDC client ID
   * @return EntityInterface
   */
  protected function reloadClient(int $id): EntityInterface
  {
    $this->getTableLocator()->clear();

    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->getForServer($id);
  }

  /**
   * What the OA4MP server answers to a read of a stored client that matches
   * it: the client as the plugin marshals it, with what the server adds.
   *
   * @param int                  $id      OIDC client ID
   * @param array<string, mixed> $changes Keys the server's copy holds differently
   * @return array{status: int, body: string, contentType: string|null}
   */
  protected function inSyncRead(int $id, array $changes = []): array
  {
    $client = $this->reloadClient($id);
    $adminClient = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')
      ->getForServer((int)$client->oa4mp_admin_client_id);

    $content = (new Marshaller(contract: CfgContract::shipped()))->marshallContent(
      adminClient: EntityAdapter::adminClient(adminClient: $adminClient),
      data: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      clientIndexAddress: 'https://registry.example.org/registry/oa4mp-client/oa4mp-oidc-clients/index?co_id=1'
    );

    return $this->readAnswer(content: $content, clientId: (string)$client->oa4mp_identifier, changes: $changes);
  }

  /**
   * What the OA4MP server answers to a read of a client it holds as sent.
   *
   * @param array<string, mixed> $content  What was sent
   * @param string               $clientId The client's OA4MP identifier
   * @param array<string, mixed> $changes  Keys the server's copy holds differently
   * @return array{status: int, body: string, contentType: string|null}
   */
  protected function readAnswer(array $content, string $clientId, array $changes = []): array
  {
    $response = json_decode((string)json_encode($content), true, 512, JSON_THROW_ON_ERROR);
    $response['client_id'] = $clientId;
    $response['client_id_issued_at'] = 1787601383;
    $response['registration_client_uri'] = 'https://oa4mp.example.org/oauth2/oidc-cm?client_id=' . $clientId;

    return FakeTransport::answer(status: 200, body: (string)json_encode(array_replace($response, $changes)));
  }

  /**
   * The body of a request the fake transport was sent, decoded.
   *
   * @param int $index Request index
   * @return array<string, mixed>
   */
  protected function sentBody(int $index): array
  {
    return json_decode((string)$this->transport->requests[$index]['body'], true, 512, JSON_THROW_ON_ERROR);
  }
}
