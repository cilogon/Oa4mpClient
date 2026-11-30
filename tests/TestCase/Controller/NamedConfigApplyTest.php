<?php
/**
 * COmanage Registry Oa4mpClient Plugin Named Configuration Apply Test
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

use Cake\Datasource\EntityInterface;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\Marshaller;
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;

/**
 * Applying and removing a Named configuration on an OIDC client, as in
 * release 7.0.0: each asks for confirmation first, applying deletes the
 * client's own settings the Named configuration replaces and sends its cfg,
 * removing starts the client over with a new client's settings, and while
 * one is applied the tabs it replaces refuse requests. Only none or a Named
 * configuration of the client's own Admin client may be chosen. Every OA4MP
 * call goes to a fake transport.
 */
class NamedConfigApplyTest extends TestCase
{
  use IntegrationTestTrait;
  use OidcClientPagesTrait;
  use RegistryRecordsTrait;

  /**
   * The CO the tests work in.
   */
  private int $coId;

  /**
   * The Admin client the tests' clients belong to.
   */
  private EntityInterface $adminClient;

  /**
   * Set up the CO, its administrator, an Admin client, and the pages.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->setUpPages();

    $this->coId = $this->createCo();
    $coAdmin = $this->login('co-admin');
    $this->createPerson(coId: $this->coId, login: $coAdmin, groupIds: [$this->adminsGroupId(coId: $this->coId)]);
    $this->adminClient = $this->configuredAdminClient(coId: $this->coId);

    $this->signIn($coAdmin);
  }

  /**
   * Tear down the pages.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    $this->tearDownPages();

    parent::tearDown();
  }

  /**
   * The address of a client's Named configuration page.
   *
   * @param int $clientId OIDC client ID
   * @return string
   */
  private function page(int $clientId): string
  {
    return '/oa4mp-client/oa4mp-oidc-clients/named-config/' . $clientId;
  }

  /**
   * The address of a client's tab.
   *
   * @param string $tab      The tab's controller, dashed
   * @param int    $clientId OIDC client ID
   * @return string
   */
  private function tab(string $tab, int $clientId): string
  {
    return '/oa4mp-client/' . $tab . '?oa4mp_oidc_client_id=' . $clientId;
  }

  /**
   * A file of the Parity fixture for a Named configuration, decoded.
   *
   * @param string $path Path below tests/Parity
   * @return array<string, mixed>
   */
  private function parity(string $path): array
  {
    $file = dirname(__DIR__, 2) . '/Parity/' . $path;

    return json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * A Named configuration of an Admin client, with the Parity fixture's
   * configuration and scopes unless others are given.
   *
   * @param int                     $adminClientId Admin client ID
   * @param string                  $name          Its name
   * @param array<int, string>|null $scopes        Its scopes
   * @return int                                   Named configuration ID
   */
  private function namedConfig(int $adminClientId, string $name, ?array $scopes = null): int
  {
    $fixture = $this->parity('fixtures/named-config.json')['adminClient']['Oa4mpClientCoNamedConfig'][0];

    $id = $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'config_name' => $name,
      'description' => $name . ' description',
      'config' => $fixture['config'],
    ])->id;

    foreach ($scopes ?? array_column($fixture['Oa4mpClientCoScope'], 'scope') as $scope) {
      $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: ['oa4mp_named_config_id' => $id, 'scope' => $scope]);
    }

    return $id;
  }

  /**
   * A stored confidential client with every setting a Named configuration
   * replaces: the profile scope besides openid, a Claim with a constraint, a
   * JWT access token setting, Require Active Status and its own DynamoDB
   * configuration, and a Callback.
   *
   * @return int OIDC client ID
   */
  private function fullClient(): int
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: ['oa4mp_oidc_client_id' => $id, 'scope' => 'profile']);
    $this->create(alias: 'Oa4mpClient.Oa4mpAccessTokens', data: ['oa4mp_oidc_client_id' => $id, 'is_jwt' => true]);
    $this->create(alias: 'Oa4mpClient.Oa4mpCallbacks', data: [
      'oa4mp_oidc_client_id' => $id,
      'url' => 'https://app.example.org/callback',
    ]);
    $claim = $this->create(alias: 'Oa4mpClient.Oa4mpClaims', data: [
      'oa4mp_oidc_client_id' => $id,
      'claim_name' => 'isMemberOf',
      'source_model' => 'CoGroupMember',
      'source_model_claim_value_field' => 'member',
      'claim_value_json_format' => 'string',
    ]);
    $this->create(alias: 'Oa4mpClient.Oa4mpClaimConstraints', data: [
      'oa4mp_claim_id' => $claim->id,
      'constraint_field' => 'owner',
      'constraint_value' => 'true',
    ]);

    return $id;
  }

  /**
   * A stored client with a Named configuration applied, as an apply leaves
   * it: no scopes, Claims, authorization, access token or DynamoDB records
   * of its own.
   *
   * @param int $configId Named configuration ID
   * @return int          OIDC client ID
   */
  private function appliedClient(int $configId): int
  {
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => 'Applied client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => false,
      'oa4mp_named_config_id' => $configId,
    ])->id;

    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $id,
      'mail' => 'owner@example.org',
    ]);

    return $id;
  }

  /**
   * What the OA4MP server answers to a read of a stored client that uses a
   * Named configuration and matches it.
   *
   * @param int $id OIDC client ID
   * @return array{status: int, body: string, contentType: string|null}
   */
  private function namedInSyncRead(int $id): array
  {
    $client = $this->reloadClient($id);
    $adminClient = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')
      ->getForServer((int)$client->oa4mp_admin_client_id);

    $content = (new Marshaller(contract: CfgContract::shipped()))->marshallContent(
      adminClient: EntityAdapter::adminClient(adminClient: $adminClient),
      data: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      clientIndexAddress: 'https://registry.example.org/registry/oa4mp-client/oa4mp-oidc-clients/index?co_id=1',
      namedConfigAddress: 'https://registry.example.org/registry/oa4mp-client/oa4mp-named-configs/view/'
        . $client->oa4mp_named_config_id
    );

    return $this->readAnswer(content: $content, clientId: (string)$client->oa4mp_identifier);
  }

  /**
   * What a client holds of the records a Named configuration replaces.
   *
   * @param int $id OIDC client ID
   * @return array<string, mixed>
   */
  private function replaced(int $id): array
  {
    $client = $this->reloadClient($id);

    return [
      'scopes' => array_map(fn($s) => $s->scope, $client->oa4mp_scopes),
      'claims' => count($client->oa4mp_claims),
      'authorization' => $client->oa4mp_authorization?->require_active,
      'access_token' => $client->oa4mp_access_token?->is_jwt,
      'dynamo' => $client->oa4mp_dynamo_config?->table_name,
    ];
  }

  /**
   * Choosing a Named configuration shows a confirmation that names it and
   * lists what applying it deletes: the client's scopes, its Claims, its
   * authorization and JWT access token settings, and its DynamoDB
   * configuration. Nothing is sent or stored before it is confirmed.
   *
   * @return void
   */
  public function testApplyingShowsAConfirmationThatListsWhatWillBeDeleted(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $id = $this->fullClient();
    $before = $this->replaced($id);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->page($id));

    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('Named Configuration for Stored client');
    $this->assertResponseContains('No Named Configuration');
    $this->assertResponseContains('Project configuration description');
    $this->assertResponseContains('value="' . $configId . '"');

    $this->answer();
    $this->postForm($this->page($id), ['selected_config_id' => (string)$configId]);

    $this->assertResponseOk($this->flashText());
    $this->assertSame([], $this->transport->requests, 'nothing is sent before the change is confirmed');
    $this->assertResponseContains('Apply Named Configuration &quot;Project configuration&quot;');
    $this->assertResponseContains('Those settings will be deleted');
    $this->assertResponseContains('This client&#039;s scopes will be deleted: openid profile');
    $this->assertResponseContains('This client&#039;s Claim will be deleted.');
    $this->assertResponseContains('Require Active Status and Authorized User Group settings will stop being enforced');
    $this->assertResponseContains('This client currently gets JWT access tokens');
    $this->assertResponseContains('own DynamoDB configuration will be deleted');
    $this->assertResponseContains('name="confirmed"');
    $this->assertResponseContains('href="' . $this->page($id) . '"');
    $this->assertSame($before, $this->replaced($id));
    $this->assertNull($this->reloadClient($id)->oa4mp_named_config_id);
  }

  /**
   * Once confirmed, the change goes to OA4MP before anything is stored, and
   * a refusal stores nothing. Accepted, the client's own scopes, Claims,
   * authorization, access token and DynamoDB records are gone, and the cfg
   * sent is the Parity fixture's for a Named configuration, its address
   * aside. The stored client then matches what was sent, and its tab bar
   * leaves out the tabs the Named configuration replaces.
   *
   * @return void
   */
  public function testAfterConfirmingTheReplacedSettingsAreGoneAndTheCfgIsTheParityFixture(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Other configuration', scopes: ['openid']);
    $id = $this->fullClient();
    $before = $this->replaced($id);
    $confirmed = ['selected_config_id' => (string)$configId, 'confirmed' => '1'];

    // OA4MP refuses: nothing is stored.
    $this->answer(
      $this->inSyncRead(id: $id),
      FakeTransport::answer(status: 500, body: 'Internal Server Error'),
      $this->inSyncRead(id: $id)
    );
    $this->postForm($this->page($id), $confirmed);

    $this->assertResponseOk($this->flashText());
    $this->assertSame('PUT', $this->transport->requests[1]['method']);
    $this->assertStringContainsString('Unable to edit OIDC client', $this->flashText());
    $this->assertSame($before, $this->replaced($id));
    $this->assertNull($this->reloadClient($id)->oa4mp_named_config_id);

    // OA4MP accepts.
    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->page($id), $confirmed);

    $this->assertRedirectContains($this->page($id));
    $this->assertStringContainsString('Named Configuration Updated', $this->flashText());
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame('PUT', $this->transport->requests[1]['method']);

    $sent = $this->sentBody(1);
    $address = $sent['cfg']['metadata']['Oa4mpClient']['Oa4mpClientCoNamedConfig'];
    $this->assertStringEndsWith('/oa4mp-client/oa4mp-named-configs/view/' . $configId, $address);
    $sent['cfg']['metadata']['Oa4mpClient']['Oa4mpClientCoNamedConfig']
      = $this->parity('expected/named-config/addresses.json')['named_config_address'];
    $this->assertSame($this->parity('expected/named-config/cfg.json'), $sent['cfg']);
    $this->assertSame('openid email profile org.cilogon.userinfo', $sent['scope']);

    $this->assertSame(
      ['scopes' => [], 'claims' => 0, 'authorization' => null, 'access_token' => null, 'dynamo' => null],
      $this->replaced($id)
    );
    $this->assertSame([], $this->getTableLocator()->get('Oa4mpClient.Oa4mpClaimConstraints')->find()
      ->innerJoinWith('Oa4mpClaims')
      ->where(['Oa4mpClaims.oa4mp_oidc_client_id' => $id])
      ->all()
      ->toList(), 'the Claim constraints go with the Claim');
    $client = $this->reloadClient($id);
    $this->assertSame($configId, $client->oa4mp_named_config_id);
    $this->assertCount(1, $client->oa4mp_callbacks, 'the Callbacks are kept');

    // What was stored matches what was sent.
    $this->answer($this->readAnswer(content: $this->sentBody(1), clientId: (string)$client->oa4mp_identifier));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);

    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains($this->tab('oa4mp-callbacks', $id));
    $this->assertResponseContains($this->tab('oa4mp-refresh-tokens', $id));

    foreach (['oa4mp-oidc-client-scopes', 'oa4mp-access-tokens', 'oa4mp-authorizations'] as $tab) {
      $this->assertResponseNotContains($this->tab($tab, $id), "the $tab tab is left out");
    }
  }

  /**
   * While a Named configuration is applied, a direct request to the Scopes,
   * Claims, Access Token, Authorization or DynamoDB configuration tab is
   * refused on GET and POST, before anything is sent or stored, and the
   * person is sent to the Named configuration page. The tabs it does not
   * replace still open.
   *
   * @return void
   */
  public function testWhileAppliedTheReplacedTabsAreRefused(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $id = $this->appliedClient(configId: $configId);
    $posts = [
      'oa4mp-oidc-client-scopes' => ['scopes' => ['profile']],
      'oa4mp-claims' => [],
      'oa4mp-claims/add' => [
        'claim_name' => 'eppn',
        'source_model' => 'Identifier',
        'source_model_claim_value_field' => 'identifier',
        'claim_value_json_format' => 'string',
        'constraints' => ['Identifier' => ['type' => 'eppn']],
      ],
      'oa4mp-dynamo-configs' => ['aws_region' => 'us-east-2', 'table_name' => 'other'],
      'oa4mp-access-tokens' => ['is_jwt' => '1'],
      'oa4mp-authorizations' => ['require_active' => '1'],
    ];

    foreach ($posts as $tab => $data) {
      $this->answer();
      $this->getPage($this->tab($tab, $id));

      $this->assertRedirectContains($this->page($id), $tab);
      $this->assertStringContainsString(
        'not available while the Named Configuration "Project configuration" is applied',
        $this->flashText(),
        $tab
      );

      $this->postForm($this->tab($tab, $id), $data + ['oa4mp_oidc_client_id' => $id]);

      $this->assertRedirectContains($this->page($id), $tab);
      $this->assertSame([], $this->transport->requests, "$tab never calls OA4MP");
    }

    $this->assertSame(
      ['scopes' => [], 'claims' => 0, 'authorization' => null, 'access_token' => null, 'dynamo' => null],
      $this->replaced($id)
    );

    foreach (['oa4mp-callbacks', 'oa4mp-refresh-tokens', 'oa4mp-access-controls'] as $tab) {
      $this->answer($this->namedInSyncRead(id: $id));
      $this->getPage($this->tab($tab, $id));
      $this->assertResponseOk($tab . ': ' . $this->flashText());
    }
  }

  /**
   * Choosing no Named configuration shows a confirmation naming the one
   * removed; once confirmed and accepted by OA4MP, the client starts over
   * with a new client's settings (the openid scope, Require Active Status
   * on, a copy of the DynamoDB Default configuration and no JWT access
   * tokens) and nothing it held before, and the stored client matches what
   * was sent.
   *
   * @return void
   */
  public function testRemovingShowsAConfirmationAndThenResetsToNewClientDefaults(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $id = $this->appliedClient(configId: $configId);
    // A client can still hold an access token setting while a Named
    // configuration is applied, as release 7.0.0 allowed.
    $this->create(alias: 'Oa4mpClient.Oa4mpAccessTokens', data: ['oa4mp_oidc_client_id' => $id, 'is_jwt' => true]);

    $this->answer();
    $this->postForm($this->page($id), ['selected_config_id' => 'none']);

    $this->assertResponseOk($this->flashText());
    $this->assertSame([], $this->transport->requests);
    $this->assertResponseContains('Remove Named Configuration &quot;Project configuration&quot;');
    $this->assertResponseContains('start over the way a newly created client does');
    $this->assertSame($configId, $this->reloadClient($id)->oa4mp_named_config_id);

    $this->answer($this->namedInSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->page($id), ['selected_config_id' => 'none', 'confirmed' => '1']);

    $this->assertRedirectContains($this->page($id));
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame('PUT', $this->transport->requests[1]['method']);

    $sent = $this->sentBody(1);
    $this->assertSame('openid', $sent['scope']);
    $this->assertArrayNotHasKey('Oa4mpClientCoNamedConfig', $sent['cfg']['metadata']['Oa4mpClient'] ?? []);
    $this->assertTrue($sent['cfg']['tokens']['identity']['qdl']['args']['require_active_status']);
    $this->assertArrayNotHasKey('access', $sent['cfg']['tokens'] ?? [], 'no JWT access tokens');

    $client = $this->reloadClient($id);
    $this->assertNull($client->oa4mp_named_config_id);
    $this->assertSame(
      [
        'scopes' => ['openid'],
        'claims' => 0,
        'authorization' => true,
        'access_token' => null,
        'dynamo' => static::$dynamoSettings['table_name'],
      ],
      $this->replaced($id)
    );

    $this->answer($this->readAnswer(content: $sent, clientId: (string)$client->oa4mp_identifier));
    $this->getPage($this->page($id));
    $this->assertResponseOk($this->flashText());
  }

  /**
   * Cancel on either confirmation is a link back to the Named configuration
   * page, which only reads the client: nothing is sent to OA4MP or stored.
   *
   * @return void
   */
  public function testCancellingEitherConfirmationChangesNothing(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $plain = $this->fullClient();
    $applied = $this->appliedClient(configId: $configId);
    $cases = [
      [$plain, (string)$configId, fn(): array => $this->inSyncRead(id: $plain)],
      [$applied, 'none', fn(): array => $this->namedInSyncRead(id: $applied)],
    ];

    foreach ($cases as [$id, $choice, $read]) {
      $before = [$this->replaced($id), $this->reloadClient($id)->oa4mp_named_config_id];

      $this->answer();
      $this->postForm($this->page($id), ['selected_config_id' => $choice]);
      $this->assertResponseOk($this->flashText());
      $body = (string)$this->_response->getBody();
      preg_match('/<a href="([^"]+)"[^>]*id="oa4mp-named-config-cancel"/', $body, $cancel);
      $this->assertSame($this->page($id), $cancel[1] ?? null, 'Cancel links back to the page');

      $this->answer($read());
      $this->getPage($cancel[1]);

      $this->assertResponseOk($this->flashText());
      $this->assertCount(1, $this->transport->requests);
      $this->assertSame('GET', $this->transport->requests[0]['method']);
      $this->assertSame($before, [$this->replaced($id), $this->reloadClient($id)->oa4mp_named_config_id]);
    }
  }

  /**
   * A public client cannot carry a cfg: its page offers no Named
   * configuration, and the Named configuration page refuses it on GET and
   * POST without calling OA4MP. A confidential client is offered one.
   *
   * @return void
   */
  public function testAPublicClientIsNotOfferedANamedConfiguration(): void
  {
    $configId = $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $confidential = $this->storedClient(adminClientId: $this->adminClient->id);
    $public = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => 'Public client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => true,
    ])->id;
    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $public,
      'mail' => 'owner@example.org',
    ]);
    $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: ['oa4mp_oidc_client_id' => $public, 'scope' => 'openid']);

    $this->answer($this->inSyncRead(id: $confidential));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $confidential);
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains($this->page($confidential));

    $this->answer($this->inSyncRead(id: $public));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public);
    $this->assertResponseOk($this->flashText());
    $this->assertResponseNotContains($this->page($public));

    $this->answer();
    $this->getPage($this->page($public));
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public);
    $this->assertStringContainsString('cannot be used with a public client', $this->flashText());

    $this->postForm($this->page($public), ['selected_config_id' => (string)$configId, 'confirmed' => '1']);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public);
    $this->assertSame([], $this->transport->requests);
    $this->assertNull($this->reloadClient($public)->oa4mp_named_config_id);
  }

  /**
   * A hand-built post naming a Named configuration of another Admin client,
   * or anything else the page did not offer, is refused even when it says it
   * was confirmed: nothing is sent to OA4MP and nothing is stored, and the
   * page is shown again.
   *
   * @return void
   */
  public function testAHandBuiltPostNamingAnotherAdminClientsNamedConfigurationIsRefused(): void
  {
    $otherAdmin = $this->configuredAdminClient(coId: $this->coId, settings: ['issuer' => 'https://other.example.org']);
    $otherConfig = $this->namedConfig(adminClientId: $otherAdmin->id, name: 'Other admin configuration');
    $this->namedConfig(adminClientId: $this->adminClient->id, name: 'Project configuration');
    $id = $this->fullClient();
    $before = $this->replaced($id);

    foreach ([(string)$otherConfig, '0', 'none ', ['none']] as $choice) {
      $this->answer($this->inSyncRead(id: $id));
      $this->postForm($this->page($id), ['selected_config_id' => $choice, 'confirmed' => '1']);

      $shown = is_array($choice) ? 'an array' : $choice;
      $this->assertResponseOk($shown . ': ' . $this->flashText());
      $this->assertStringContainsString('Choose no Named Configuration or one of', $this->flashText(), $shown);
      $this->assertCount(1, $this->transport->requests, $shown);
      $this->assertSame('GET', $this->transport->requests[0]['method'], $shown);
      $this->assertResponseNotContains('Other admin configuration', $shown);
      $this->assertNull($this->reloadClient($id)->oa4mp_named_config_id, $shown);
      $this->assertSame($before, $this->replaced($id), $shown);
    }
  }
}
