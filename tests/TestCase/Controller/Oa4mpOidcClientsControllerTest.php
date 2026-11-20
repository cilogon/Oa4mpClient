<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Clients Controller Test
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

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;

/**
 * The OIDC client pages for each role, and what a new client and a deleted
 * client look like on the OA4MP server and in the Registry. Every OA4MP call
 * goes to a fake transport.
 */
class Oa4mpOidcClientsControllerTest extends TestCase
{
  use IntegrationTestTrait;
  use OidcClientPagesTrait;
  use RegistryRecordsTrait;

  /**
   * The CO the tests work in.
   */
  private int $coId;

  /**
   * An administrator of the CO.
   */
  private string $coAdmin;

  /**
   * A platform administrator.
   */
  private string $platformAdmin;

  /**
   * Set up the CO, its administrators, and the pages.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->setUpPages();

    $this->coId = $this->createCo();
    $this->coAdmin = $this->login('co-admin');
    $this->platformAdmin = $this->login('platform-admin');

    $this->createPerson(coId: $this->coId, login: $this->coAdmin, groupIds: [$this->adminsGroupId(coId: $this->coId)]);
    $comanageCoId = $this->comanageCoId();
    $this->createPerson(
      coId: $comanageCoId,
      login: $this->platformAdmin,
      groupIds: [$this->adminsGroupId(coId: $comanageCoId)]
    );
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
   * The index lists every client of the CO to its administrators; to a
   * manager, the clients of every Admin client in the CO except one whose
   * Editor group they are not in; to an editor, only their clients; and an
   * ordinary member is refused it. No client of another CO is listed.
   *
   * @return void
   */
  public function testTheIndexListsWhatEachRoleMayOpen(): void
  {
    $managers = $this->createGroup(coId: $this->coId, name: 'Managers');
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');

    $adminClient = $this->configuredAdminClient(coId: $this->coId, settings: ['manage_group_id' => $managers]);
    $secondAdminClient = $this->configuredAdminClient(coId: $this->coId);
    $this->storedClient(adminClientId: $adminClient->id, name: 'Managed client');
    $this->storedClient(adminClientId: $secondAdminClient->id, name: 'Second server client');
    $edited = $this->storedClient(adminClientId: $adminClient->id, name: 'Edited client');
    $this->setEditorGroup(clientId: $edited, groupId: $editors);

    $otherCo = $this->createCo();
    $this->storedClient(adminClientId: $this->configuredAdminClient(coId: $otherCo)->id, name: 'Other CO client');

    $manager = $this->login('manager');
    $editor = $this->login('editor');
    $member = $this->login('member');
    $this->createPerson(coId: $this->coId, login: $manager, groupIds: [$managers]);
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $this->createPerson(coId: $this->coId, login: $member);

    $expected = [
      $this->platformAdmin => ['Managed client', 'Second server client', 'Edited client'],
      $this->coAdmin => ['Managed client', 'Second server client', 'Edited client'],
      $manager => ['Managed client', 'Second server client'],
      $editor => ['Edited client'],
    ];
    $all = ['Managed client', 'Second server client', 'Edited client', 'Other CO client'];

    foreach ($expected as $login => $names) {
      $this->signIn($login);
      $this->getPage('/oa4mp-client/oa4mp-oidc-clients/index?co_id=' . $this->coId);
      $this->assertResponseOk($login);

      foreach ($all as $name) {
        if (in_array($name, $names, true)) {
          $this->assertResponseContains($name, "$login sees $name");
        } else {
          $this->assertResponseNotContains($name, "$login does not see $name");
        }
      }
    }

    $this->signIn($member);
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/index?co_id=' . $this->coId);
    $this->assertRedirectNotContains('/oa4mp-client/');

    foreach ($all as $name) {
      $this->assertResponseNotContains($name);
    }

    $this->assertSame([], $this->transport->requests, 'listing clients never calls OA4MP');
  }

  /**
   * The add page offers only the CO's configured Admin clients and starts
   * with the person's own email address; a manager opens it. An editor opens
   * their client's page and its Callbacks once the client is in sync. A CO
   * with no configured Admin client gets a message instead of a form.
   *
   * @return void
   */
  public function testTheClientPagesRenderForTheirRoles(): void
  {
    $managers = $this->createGroup(coId: $this->coId, name: 'Managers');
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $adminClient = $this->configuredAdminClient(coId: $this->coId, settings: ['manage_group_id' => $managers]);
    $unconfigured = $this->createAdminClient(coId: $this->coId);
    $id = $this->storedClient(adminClientId: $adminClient->id, name: 'Editor client');
    $this->setEditorGroup(clientId: $id, groupId: $editors);
    $callback = $this->create(alias: 'Oa4mpClient.Oa4mpCallbacks', data: [
      'oa4mp_oidc_client_id' => $id,
      'url' => 'https://app.example.org/stored-callback',
    ]);

    $manager = $this->login('manager');
    $editor = $this->login('editor');
    $managerId = $this->createPerson(coId: $this->coId, login: $manager, groupIds: [$managers]);
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $this->create(alias: 'EmailAddresses', data: [
      'person_id' => $managerId,
      'mail' => 'manager-own@example.org',
      'type_id' => $this->getTableLocator()->get('Types')
        ->getTypeId(coId: $this->coId, attribute: 'EmailAddresses.type', value: 'official'),
    ]);

    $this->signIn($manager);
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $this->coId);
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="' . $adminClient->id . '"');
    $this->assertResponseNotContains('value="' . $unconfigured->id . '"');
    $this->assertResponseContains('manager-own@example.org');

    $this->signIn($editor);

    foreach (
      [
        '/oa4mp-client/oa4mp-oidc-clients/edit/' . $id => 'Editor client',
        '/oa4mp-client/oa4mp-callbacks/index?oa4mp_oidc_client_id=' . $id => 'stored-callback',
        '/oa4mp-client/oa4mp-callbacks/add?oa4mp_oidc_client_id=' . $id => 'Editor client',
        '/oa4mp-client/oa4mp-callbacks/edit/' . $callback->id => 'stored-callback',
      ] as $url => $expected
    ) {
      $this->answer($this->inSyncRead(id: $id));
      $this->getPage($url);
      $this->assertResponseOk($url . ' ' . $this->flashText());
      $this->assertResponseContains($expected, $url);
      $this->assertCount(1, $this->transport->requests, "$url checks the client is in sync");
    }

    $otherCo = $this->createCo();
    $otherAdmin = $this->login('other-co-admin');
    $this->createPerson(coId: $otherCo, login: $otherAdmin, groupIds: [$this->adminsGroupId(coId: $otherCo)]);
    $this->createAdminClient(coId: $otherCo);
    $this->signIn($otherAdmin);
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $otherCo);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $otherCo);
    $this->assertStringContainsString('No OAuth2 server is configured', $this->flashText());
  }

  /**
   * An ordinary member who opens a client's edit or delete address is
   * refused, and nothing reaches OA4MP.
   *
   * @return void
   */
  public function testAnOrdinaryMemberIsRefusedAClientsPages(): void
  {
    $adminClient = $this->configuredAdminClient(coId: $this->coId);
    $id = $this->storedClient(adminClientId: $adminClient->id);

    $member = $this->login('member');
    $this->createPerson(coId: $this->coId, login: $member);
    $this->signIn($member);

    foreach (
      [
        '/oa4mp-client/oa4mp-oidc-clients/edit/' . $id,
        '/oa4mp-client/oa4mp-oidc-clients/view/' . $id,
        '/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $this->coId,
        '/oa4mp-client/oa4mp-callbacks/index?oa4mp_oidc_client_id=' . $id,
      ] as $url
    ) {
      $this->getPage($url);
      $this->assertRedirectNotContains('/oa4mp-client/', $url);
      $this->assertResponseNotContains('Stored client', $url);
    }

    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id, ['name' => 'Renamed by member']);
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/delete/' . $id);

    $this->assertSame('Stored client', $this->reloadClient($id)->name);
    $this->assertSame([], $this->transport->requests);
  }

  /**
   * A new confidential client is stored with Require Active Status on, the
   * openid scope and its own copy of the DynamoDB Default configuration, and
   * the create call carries the matching cfg. The page that follows shows
   * the secret, which is stored nowhere.
   *
   * @return void
   */
  public function testANewConfidentialClientRequiresActiveStatus(): void
  {
    $adminClient = $this->configuredAdminClient(coId: $this->coId);

    $this->answer(FakeTransport::answer(
      status: 201,
      body: '{"client_id":"cilogon:/client_id/new-confidential","client_secret":"placeholder-issued-secret"}'
    ));

    $this->signIn($this->coAdmin);
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $this->coId, [
      'oa4mp_admin_client_id' => $adminClient->id,
      'name' => 'New confidential client',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
      'public_client' => '0',
    ]);

    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('cilogon:/client_id/new-confidential');
    $this->assertResponseContains('placeholder-issued-secret');

    $clients = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->all()
      ->toList();
    $this->assertCount(1, $clients);

    $client = $this->reloadClient($clients[0]->id);
    $this->assertSame('cilogon:/client_id/new-confidential', $client->oa4mp_identifier);
    $this->assertTrue($client->oa4mp_authorization->require_active);
    $this->assertSame(['openid'], array_map(fn($s) => $s->scope, $client->oa4mp_scopes));
    $this->assertSame('placeholder-table', $client->oa4mp_dynamo_config->table_name);
    $this->assertFalse($client->proxy_limited);

    $sent = $this->sentBody(0);
    $this->assertSame('client_secret_basic', $sent['token_endpoint_auth_method']);
    $this->assertTrue($sent['cfg']['tokens']['identity']['qdl']['args']['require_active_status']);

    // The secret is shown once and kept nowhere.
    $this->assertStringNotContainsString(
      'placeholder-issued-secret',
      (string)json_encode($client->toArray()) . implode("\n", $this->logLines())
    );
  }

  /**
   * A public client is created with no cfg in the create call, and stored
   * with no authorization record.
   *
   * @return void
   */
  public function testAPublicClientIsCreatedWithoutACfg(): void
  {
    $adminClient = $this->configuredAdminClient(coId: $this->coId);

    $this->answer(FakeTransport::answer(status: 201, body: '{"client_id":"cilogon:/client_id/new-public"}'));

    $this->signIn($this->coAdmin);
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $this->coId, [
      'oa4mp_admin_client_id' => $adminClient->id,
      'name' => 'New public client',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
      'public_client' => '1',
    ]);

    $this->assertResponseOk($this->flashText());
    $this->assertCount(1, $this->transport->requests);

    $sent = $this->sentBody(0);
    $this->assertSame('none', $sent['token_endpoint_auth_method']);
    $this->assertArrayNotHasKey('cfg', $sent);

    $clients = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->find()
      ->where(['oa4mp_admin_client_id' => $adminClient->id])
      ->all()
      ->toList();
    $this->assertCount(1, $clients);
    $client = $this->reloadClient($clients[0]->id);
    $this->assertSame('cilogon:/client_id/new-public', $client->oa4mp_identifier);
    $this->assertTrue($client->public_client);
    $this->assertNull($client->oa4mp_authorization);
  }

  /**
   * Delete asks OA4MP first and removes the client only after OA4MP answers
   * 204.
   *
   * @return void
   */
  public function testDeleteCallsOa4mpFirstAndRemovesTheClientAfterA204(): void
  {
    $adminClient = $this->configuredAdminClient(coId: $this->coId);
    $id = $this->storedClient(adminClientId: $adminClient->id);
    $identifier = $this->reloadClient($id)->oa4mp_identifier;

    $this->answer(FakeTransport::answer(status: 204));

    $this->signIn($this->coAdmin);
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/delete/' . $id);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);
    $this->assertCount(1, $this->transport->requests);
    $this->assertSame('DELETE', $this->transport->requests[0]['method']);
    $this->assertSame($identifier, $this->transport->requests[0]['uri']['query']['client_id']);

    $this->getTableLocator()->clear();
    $this->assertSame(
      0,
      $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->find()->where(['id' => $id])->count()
    );
  }

  /**
   * When OA4MP refuses the delete, or answers anything but 204, the client
   * stays.
   *
   * @return void
   */
  public function testWhenOa4mpRefusesTheDeleteTheClientStays(): void
  {
    $adminClient = $this->configuredAdminClient(coId: $this->coId);
    $id = $this->storedClient(adminClientId: $adminClient->id);

    $this->signIn($this->coAdmin);

    foreach ([403, 200] as $status) {
      $this->answer(FakeTransport::answer(status: $status, body: '{}'));
      $this->postForm('/oa4mp-client/oa4mp-oidc-clients/delete/' . $id);

      $this->assertCount(1, $this->transport->requests, "status $status");
      $this->assertStringContainsString('Unable to delete OIDC client', $this->flashText(), "status $status");
      $this->assertSame('Stored client', $this->reloadClient($id)->name, "status $status");
    }
  }
}
