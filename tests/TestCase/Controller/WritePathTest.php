<?php
/**
 * COmanage Registry Oa4mpClient Plugin Write Path Test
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
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;

/**
 * The write path of the OIDC client and Callback pages, as release 7.0.0's
 * write-path tests pin it: input the plugin rejects never reaches OA4MP; an
 * edit reaches OA4MP only while the client matches the server's copy, and a
 * check that could not run is not reported as drift; a local save that fails
 * after OA4MP accepted is reported with the repair text and logged without
 * secrets; and a save is bound to the record the page authorized, whatever
 * identifiers the post names.
 */
class WritePathTest extends TestCase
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
    $this->coAdmin = $this->login('co-admin');
    $this->createPerson(coId: $this->coId, login: $this->coAdmin, groupIds: [$this->adminsGroupId(coId: $this->coId)]);
    $this->adminClient = $this->configuredAdminClient(coId: $this->coId);

    $this->signIn($this->coAdmin);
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
   * The add form for a confidential client.
   *
   * @param array<string, mixed> $changes Fields to change
   * @return array<string, mixed>
   */
  private function addForm(array $changes = []): array
  {
    return $changes + [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'name' => 'Typed client name',
      'home_url' => 'https://typed.example.org/',
      'mail' => 'typed@example.org',
      'public_client' => '0',
      'refresh_token_lifetime' => '',
    ];
  }

  /**
   * The OIDC clients of the Admin client.
   *
   * @return array<int, EntityInterface>
   */
  private function clients(): array
  {
    $this->getTableLocator()->clear();

    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')->find()
      ->where(['oa4mp_admin_client_id' => $this->adminClient->id])
      ->orderBy(['id' => 'ASC'])
      ->all()
      ->toList();
  }

  /**
   * The URL of the add page.
   *
   * @return string
   */
  private function addUrl(): string
  {
    return '/oa4mp-client/oa4mp-oidc-clients/add?co_id=' . $this->coId;
  }

  /**
   * An add with a refresh token lifetime over one year is refused with an
   * error, keeps what was typed, and never reaches OA4MP.
   *
   * @return void
   */
  public function testAnAddWithARefreshTokenLifetimeOverOneYearNeverReachesOa4mp(): void
  {
    $this->postForm($this->addUrl(), $this->addForm(['refresh_token_lifetime' => '99999999']));

    $this->assertNoRedirect();
    $this->assertStringContainsString('less than one year', $this->flashText());
    $this->assertResponseContains('Typed client name');
    $this->assertResponseContains('https://typed.example.org/');
    $this->assertResponseContains('typed@example.org');
    $this->assertResponseContains('99999999');
    $this->assertSame([], $this->transport->requests, 'nothing was sent to OA4MP');
    $this->assertSame([], $this->clients());
  }

  /**
   * The corrected add makes exactly one create call, with the lifetime, and
   * stores one client with that lifetime.
   *
   * @return void
   */
  public function testTheCorrectedAddCreatesOneClient(): void
  {
    $this->answer(FakeTransport::answer(
      status: 201,
      body: '{"client_id":"cilogon:/client_id/corrected","client_secret":"placeholder-issued-secret"}'
    ));

    $this->postForm($this->addUrl(), $this->addForm(['refresh_token_lifetime' => '3600']));

    $this->assertResponseOk($this->flashText());
    $this->assertCount(1, $this->transport->requests);
    $this->assertSame('POST', $this->transport->requests[0]['method']);

    $sent = $this->sentBody(0);
    $this->assertSame('Typed client name', $sent['client_name']);
    $this->assertSame('3600', (string)$sent['rt_lifetime']);
    $this->assertSame(['authorization_code', 'refresh_token'], $sent['grant_types']);

    $clients = $this->clients();
    $this->assertCount(1, $clients);
    $client = $this->reloadClient($clients[0]->id);
    $this->assertSame('cilogon:/client_id/corrected', $client->oa4mp_identifier);
    $this->assertSame(3600, $client->oa4mp_refresh_token->token_lifetime);
    $this->assertSame('typed@example.org', $client->oa4mp_email_addresses[0]->mail);
  }

  /**
   * A client the plugin created reads back from OA4MP in sync: its edit page
   * opens, with no false drift.
   *
   * @return void
   */
  public function testAClientThePluginCreatedReadsBackInSync(): void
  {
    $this->answer(FakeTransport::answer(
      status: 201,
      body: '{"client_id":"cilogon:/client_id/round-trip","client_secret":"placeholder-issued-secret"}'
    ));
    $this->postForm($this->addUrl(), $this->addForm(['home_url' => '  https://typed.example.org/  ']));
    $this->assertResponseOk($this->flashText());

    $created = $this->sentBody(0);
    $this->assertSame('https://typed.example.org/', $created['client_uri'], 'the home URL is sent trimmed');
    $id = $this->clients()[0]->id;
    $this->assertSame('https://typed.example.org/', $this->reloadClient($id)->home_url);

    // The server holds the client as it was sent.
    $this->answer($this->readAnswer(content: $created, clientId: 'cilogon:/client_id/round-trip'));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);

    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('Typed client name');
    $this->assertCount(1, $this->transport->requests);
    $this->assertSame('GET', $this->transport->requests[0]['method']);
  }

  /**
   * Editing a client whose server copy differs is refused as out of sync,
   * on the page and on a post, and the post sends no update.
   *
   * @return void
   */
  public function testEditingAClientThatDriftedIsRefused(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    $this->answer($this->inSyncRead(id: $id, changes: ['client_name' => 'Renamed on the server']));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);
    $this->assertStringContainsString('modified outside of the Registry', $this->flashText());

    $this->answer($this->inSyncRead(id: $id, changes: ['client_name' => 'Renamed on the server']));
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id, [
      'name' => 'Renamed here',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
    ]);

    $this->assertStringContainsString('modified outside of the Registry', $this->flashText());
    $this->assertCount(1, $this->transport->requests, 'only the read was sent');
    $this->assertSame('Stored client', $this->reloadClient($id)->name);
  }

  /**
   * When the read from OA4MP fails, the edit is refused with the "check
   * failed" message, never the out-of-sync one.
   *
   * @return void
   */
  public function testWhenTheReadFailsTheEditIsRefusedAsACheckThatFailed(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    foreach (
      [
        '500' => FakeTransport::answer(status: 500, body: 'Internal Server Error', contentType: 'text/html'),
        'timeout' => FakeTransport::timeout(),
      ] as $key => $answer
    ) {
      $case = (string)$key;
      $this->answer($answer);
      $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);

      $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId, $case);
      $this->assertStringContainsString('could not verify this client', $this->flashText(), $case);
      $this->assertStringNotContainsString('modified outside', $this->flashText(), $case);

      $this->answer($answer);
      $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id, [
        'name' => 'Renamed here',
        'home_url' => 'https://app.example.org/',
        'mail' => 'owner@example.org',
      ]);

      $this->assertStringNotContainsString('modified outside', $this->flashText(), $case);
      $this->assertCount(1, $this->transport->requests, "$case: only the read was sent");
      $this->assertSame('Stored client', $this->reloadClient($id)->name, $case);
    }
  }

  /**
   * When OA4MP creates the client and the local save then fails, the page
   * shows the repair text, and the log holds the client ID and no secret.
   *
   * @return void
   */
  public function testALocalSaveThatFailsAfterOa4mpAcceptedShowsTheRepairText(): void
  {
    // The server hands back an identifier another client of this Admin
    // client already has, so the save's uniqueness rule refuses it: a failure
    // the checks before the server call cannot predict.
    $existing = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Existing client');
    $identifier = $this->reloadClient($existing)->oa4mp_identifier;

    $this->answer(FakeTransport::answer(
      status: 201,
      body: '{"client_id":"' . $identifier . '","client_secret":"placeholder-issued-secret"}'
    ));
    $this->postForm($this->addUrl(), $this->addForm());

    $this->assertCount(1, $this->transport->requests);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);
    $this->assertStringContainsString('must be removed from the OA4MP server by hand', $this->flashText());
    $this->assertSame([$existing], array_map(fn($c) => $c->id, $this->clients()));

    $log = implode("\n", $this->logLines());
    $this->assertStringContainsString('created OIDC client ' . $identifier, $log);
    $this->assertStringNotContainsString('placeholder-issued-secret', $log);
    $this->assertStringNotContainsString('placeholder-admin-secret-stored', $log);
    $this->assertStringNotContainsString('placeholder-aws-secret-stored', $log);
  }

  /**
   * When OA4MP refuses or never answers a create, the add page shows the
   * create error again with what was typed, and no client is stored.
   *
   * @return void
   */
  public function testAnAddOa4mpRefusesStoresNothing(): void
  {
    $answers = [
      '500' => FakeTransport::answer(status: 500, body: 'Internal Server Error', contentType: 'text/html'),
      'timeout' => FakeTransport::timeout(),
    ];

    foreach ($answers as $case => $answer) {
      $case = (string)$case;
      $this->answer($answer);
      $this->postForm($this->addUrl(), $this->addForm());

      $this->assertNoRedirect($case);
      $this->assertStringContainsString('unwilling to create', $this->flashText(), $case);
      $this->assertResponseContains('Typed client name', $case);
      $this->assertCount(1, $this->transport->requests, $case);
      $this->assertSame([], $this->clients(), $case);
    }
  }

  /**
   * An edit copies a changed DynamoDB Default configuration of the Admin
   * client into the client: the new settings are sent to OA4MP and saved
   * on the client's own row.
   *
   * @return void
   */
  public function testAnEditCarriesARotatedDynamoDefaultToTheClient(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $inSync = $this->inSyncRead(id: $id);

    $defaults = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDefaultDynamoConfigs');
    $default = $defaults->find()->where(['oa4mp_admin_client_id' => $this->adminClient->id])->firstOrFail();
    $default->patch(
      ['table_name' => 'rotated-table', 'aws_secret_access_key' => 'placeholder-aws-secret-rotated'],
      ['guard' => false]
    );
    $defaults->saveOrFail($default);

    $this->answer($inSync, FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id, [
      'name' => 'Stored client',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
    ]);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame('PUT', $this->transport->requests[1]['method']);
    $sent = (string)$this->transport->requests[1]['body'];
    $this->assertStringContainsString('rotated-table', $sent);
    $this->assertStringContainsString('placeholder-aws-secret-rotated', $sent);
    $this->assertStringNotContainsString('placeholder-table', $sent);

    $own = $this->reloadClient($id)->oa4mp_dynamo_config;
    $this->assertSame('rotated-table', $own->table_name);
    $this->assertSame('placeholder-aws-secret-rotated', $own->aws_secret_access_key);
  }

  /**
   * A hand-built post that names another client's id is refused: the edit
   * goes to the client in the URL on OA4MP and in the Registry, and the
   * other client is unchanged. An add naming that id creates a new client.
   *
   * @return void
   */
  public function testAHandBuiltPostNamingAnotherClientIsRefused(): void
  {
    $edited = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Edited client');
    $other = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Other client');
    $otherAdminClient = $this->configuredAdminClient(coId: $this->createCo());
    $editedIdentifier = $this->reloadClient($edited)->oa4mp_identifier;

    $this->answer($this->inSyncRead(id: $edited), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $edited, [
      'id' => $other,
      'oa4mp_admin_client_id' => $otherAdminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/forged',
      'public_client' => '1',
      'name' => 'Renamed',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
    ]);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $edited);
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame('PUT', $this->transport->requests[1]['method']);
    $this->assertSame($editedIdentifier, $this->transport->requests[1]['uri']['query']['client_id']);

    $client = $this->reloadClient($edited);
    $this->assertSame('Renamed', $client->name);
    $this->assertSame($editedIdentifier, $client->oa4mp_identifier);
    $this->assertSame($this->adminClient->id, $client->oa4mp_admin_client_id);
    $this->assertFalse($client->public_client);
    $this->assertSame('Other client', $this->reloadClient($other)->name);

    $this->answer(FakeTransport::answer(status: 201, body: '{"client_id":"cilogon:/client_id/added"}'));
    $this->postForm($this->addUrl(), $this->addForm(['id' => $other, 'name' => 'Added client']));

    $this->assertResponseOk($this->flashText());
    $this->assertSame('Other client', $this->reloadClient($other)->name);

    $clients = $this->clients();
    $this->assertCount(3, $clients);
    $this->assertSame('Added client', $clients[2]->name);
    $this->assertSame('cilogon:/client_id/added', $clients[2]->oa4mp_identifier);
    $this->assertNotSame($other, $clients[2]->id);
  }

  /**
   * A Callback is trimmed and the same value is sent and saved; a duplicate
   * or invalid Callback never reaches OA4MP; deleting one goes to OA4MP
   * first.
   *
   * @return void
   */
  public function testCallbacksFollowTheWriteOrder(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $callbacks = $this->getTableLocator()->get('Oa4mpClient.Oa4mpCallbacks');
    $url = '/oa4mp-client/oa4mp-callbacks/add?oa4mp_oidc_client_id=' . $id;

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($url, [
      'oa4mp_oidc_client_id' => $id,
      'url' => '  https://app.example.org/callback  ',
    ]);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-callbacks?oa4mp_oidc_client_id=' . $id);
    $this->assertSame(['https://app.example.org/callback'], $this->sentBody(1)['redirect_uris']);
    $stored = $this->reloadClient($id)->oa4mp_callbacks;
    $this->assertSame(['https://app.example.org/callback'], array_map(fn($c) => $c->url, $stored));

    foreach (['https://app.example.org/callback', 'https://*.example.org/callback'] as $refused) {
      $this->answer();
      $this->postForm($url, ['oa4mp_oidc_client_id' => $id, 'url' => $refused]);

      $this->assertNoRedirect($refused);
      $this->assertSame([], $this->transport->requests, "$refused never reaches OA4MP");
    }

    $this->assertSame(1, $callbacks->find()->where(['oa4mp_oidc_client_id' => $id])->count());

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm('/oa4mp-client/oa4mp-callbacks/delete/' . $stored[0]->id);

    $this->assertCount(2, $this->transport->requests);
    $this->assertArrayNotHasKey('redirect_uris', $this->sentBody(1));
    $this->assertSame([], $this->reloadClient($id)->oa4mp_callbacks);
  }
}
