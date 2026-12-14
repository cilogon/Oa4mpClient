<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Tabs Test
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
 * The tabs of an OIDC client: Scopes, Refresh Token, Access Token,
 * Authorization and Editors. Each save follows the write order of release
 * 7.0.0 (validate locally, call OA4MP, save locally), takes its row and
 * client from the stored record and the address it was posted to, and
 * accepts only the choices the page offered. Every OA4MP call goes to a fake
 * transport.
 */
class Oa4mpClientTabsTest extends TestCase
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
   * Post a tab's form as the page does: to the client's tab, naming the
   * client.
   *
   * @param string               $tab      The tab's controller, dashed
   * @param int                  $clientId OIDC client ID
   * @param array<string, mixed> $data     The settings posted
   * @return void
   */
  private function postTab(string $tab, int $clientId, array $data): void
  {
    $this->postForm($this->tab($tab, $clientId), $data + ['oa4mp_oidc_client_id' => $clientId]);
  }

  /**
   * The args of the identity token's QDL in the cfg of a request sent.
   *
   * @param int $index Request index
   * @return array<string, mixed>
   */
  private function sentArgs(int $index): array
  {
    return $this->sentBody($index)['cfg']['tokens']['identity']['qdl']['args'];
  }

  /**
   * The cfg a Parity fixture expects.
   *
   * @param string $fixture The fixture's name
   * @return array<string, mixed>
   */
  private function expectedCfg(string $fixture): array
  {
    $path = dirname(__DIR__, 2) . '/Parity/expected/' . $fixture . '/cfg.json';

    return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * The checkboxes of the last page that are marked required.
   *
   * @return array<int, string>
   */
  private function requiredCheckboxes(): array
  {
    preg_match_all('/<input\b[^>]*>/', (string)$this->_response->getBody(), $inputs);

    return array_values(array_filter(
      $inputs[0],
      fn(string $input): bool => str_contains($input, 'type="checkbox"') && str_contains($input, 'required')
    ));
  }

  /**
   * A stored public client: an OA4MP identifier, a contact email and the
   * openid scope, and no authorization record.
   *
   * @return int OIDC client ID
   */
  private function storedPublicClient(): int
  {
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => 'Public client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => true,
    ])->id;

    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $id,
      'mail' => 'owner@example.org',
    ]);
    $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: [
      'oa4mp_oidc_client_id' => $id,
      'scope' => 'openid',
    ]);

    return $id;
  }

  /**
   * Changing the scopes sends the new scope set to OA4MP and only then
   * changes the stored rows, keeping the rows of scopes left chosen. The
   * page offers each scope as a checkbox, as in 7.0.0, with openid checked
   * and disabled. A client with no Callback is then taken to add one, as in
   * 7.0.0. When
   * OA4MP refuses, or the post names a scope the page does not offer,
   * nothing is stored.
   *
   * @return void
   */
  public function testChangingScopesUpdatesOa4mpAndThenTheStoredRows(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $openidRow = $this->reloadClient($id)->oa4mp_scopes[0]->id;

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->tab('oa4mp-oidc-client-scopes', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains(
      '<input type="checkbox" name="scopes[]" value="openid" checked="checked" disabled="disabled"'
    );

    foreach (['profile', 'email', 'org.cilogon.userinfo'] as $scope) {
      $this->assertResponseContains("<input type=\"checkbox\" name=\"scopes[]\" value=\"$scope\" id=");
    }

    $this->assertResponseNotContains('<select name="scopes[]"');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-oidc-client-scopes', $id, ['scopes' => ['profile', 'email']]);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-callbacks/add?oa4mp_oidc_client_id=' . $id);
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame('PUT', $this->transport->requests[1]['method']);
    $this->assertSame('openid profile email', $this->sentBody(1)['scope']);
    $scopes = $this->reloadClient($id)->oa4mp_scopes;
    $this->assertSame(['openid', 'profile', 'email'], array_map(fn($s) => $s->scope, $scopes));
    $this->assertSame($openidRow, $scopes[0]->id, 'the openid row is kept');

    // OA4MP refuses the change: the stored scopes stay as they are.
    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 500, body: 'Internal Server Error'));
    $this->postTab('oa4mp-oidc-client-scopes', $id, ['scopes' => ['email']]);

    $this->assertCount(2, $this->transport->requests);
    $this->assertStringContainsString('Unable to edit OIDC client', $this->flashText());
    $this->assertSame(
      ['openid', 'profile', 'email'],
      array_map(fn($s) => $s->scope, $this->reloadClient($id)->oa4mp_scopes)
    );

    // A scope the page does not offer never reaches OA4MP.
    $this->answer();
    $this->postTab('oa4mp-oidc-client-scopes', $id, ['scopes' => ['email', 'edu.uiuc.ncsa.myproxy.getcert']]);

    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertStringContainsString('Choose only the scopes listed', $this->flashText());

    // Removing a scope; openid stays although the post leaves it out.
    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-oidc-client-scopes', $id, ['scopes' => ['email']]);

    $this->assertSame('openid email', $this->sentBody(1)['scope']);
    $this->assertSame(['openid', 'email'], array_map(fn($s) => $s->scope, $this->reloadClient($id)->oa4mp_scopes));
  }

  /**
   * Turning Require Active Status off removes it, and its redirect URL, from
   * the cfg; turning it on again with a redirect URL sends both as the Parity
   * fixture for that case expects, trimmed, and stores what was sent.
   *
   * @return void
   */
  public function testRequireActiveStatusOffAndOnChangesTheCfgAsTheParityFixturesExpect(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $keys = ['require_active_status' => true, 'require_active_redirect_url' => true];
    $redirect = 'https://app.example.org/inactive';

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->tab('oa4mp-authorizations', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('No Record Redirect URL');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-authorizations', $id, [
      'require_active' => '0',
      'require_active_redirect_url' => $redirect,
      'authz_group_id' => '',
      'authz_group_redirect_url' => '',
      'no_record_redirect_url' => '',
    ]);

    $this->assertRedirectContains($this->tab('oa4mp-authorizations', $id));
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame([], array_intersect_key($this->sentArgs(1), $keys));
    $stored = $this->reloadClient($id)->oa4mp_authorization;
    $this->assertNotTrue($stored->require_active);
    $this->assertEmpty($stored->require_active_redirect_url, 'a redirect URL whose gate is off is cleared');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-authorizations', $id, [
      'require_active' => '1',
      'require_active_redirect_url' => '  ' . $redirect . '  ',
      'authz_group_id' => '',
      'authz_group_redirect_url' => '',
      'no_record_redirect_url' => '',
    ]);

    $this->assertRedirectContains($this->tab('oa4mp-authorizations', $id));
    $expected = $this->expectedCfg('require-active-with-redirect')['tokens']['identity']['qdl']['args'];
    $this->assertSame(array_intersect_key($expected, $keys), array_intersect_key($this->sentArgs(1), $keys));
    $stored = $this->reloadClient($id)->oa4mp_authorization;
    $this->assertTrue($stored->require_active);
    $this->assertSame($redirect, $stored->require_active_redirect_url);
  }

  /**
   * An Authorized User Group or Editor group from another CO, or no group at
   * all, is refused before anything is sent; a group of the client's CO is
   * sent and stored.
   *
   * @return void
   */
  public function testAPostedGroupTheTabsDidNotOfferIsRefused(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $otherCoGroup = $this->createGroup(coId: $this->createCo(), name: 'Other CO group');
    $ownGroup = $this->createGroup(coId: $this->coId, name: 'Own group');

    foreach ([(string)$otherCoGroup, '999999999', 'not-a-group'] as $posted) {
      $this->answer();
      $this->postTab('oa4mp-authorizations', $id, [
        'require_active' => '1',
        'authz_group_id' => $posted,
        'authz_group_redirect_url' => 'https://app.example.org/not-in-group',
      ]);

      $this->assertNoRedirect($posted);
      $this->assertSame([], $this->transport->requests, "$posted never reaches OA4MP");
      $this->assertStringContainsString('Choose one of the groups listed', $this->flashText(), $posted);
      $this->assertNull($this->reloadClient($id)->oa4mp_authorization->authz_group_id, $posted);

      $this->answer();
      $this->postTab('oa4mp-access-controls', $id, ['group_id' => $posted]);

      $this->assertNoRedirect($posted);
      $this->assertSame([], $this->transport->requests, "$posted never reaches OA4MP");
      $this->assertNull($this->reloadClient($id)->oa4mp_access_control, $posted);
    }

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-authorizations', $id, [
      'require_active' => '1',
      'authz_group_id' => (string)$ownGroup,
      'authz_group_redirect_url' => 'https://app.example.org/not-in-group',
    ]);

    $this->assertRedirectContains($this->tab('oa4mp-authorizations', $id));
    $this->assertSame($ownGroup, $this->sentArgs(1)['authorization_group_id']);
    $this->assertSame('https://app.example.org/not-in-group', $this->sentArgs(1)['authorization_group_redirect_url']);
    $this->assertSame($ownGroup, $this->reloadClient($id)->oa4mp_authorization->authz_group_id);
  }

  /**
   * Once a CO administrator sets an Editor group, a member of it can edit
   * the client and a manager outside it can no longer, as in 7.0.0. The
   * manager is offered only the groups they belong to, so cannot choose the
   * Editor group themselves.
   *
   * @return void
   */
  public function testAfterAnEditorGroupIsSetAMemberCanEditTheClientAndAManagerOutsideItCannot(): void
  {
    $managers = $this->createGroup(coId: $this->coId, name: 'Managers');
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $adminClient = $this->configuredAdminClient(coId: $this->coId, settings: ['manage_group_id' => $managers]);
    $id = $this->storedClient(adminClientId: $adminClient->id, name: 'Shared client');

    $manager = $this->login('manager');
    $editor = $this->login('editor');
    $this->createPerson(coId: $this->coId, login: $manager, groupIds: [$managers]);
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $edit = '/oa4mp-client/oa4mp-oidc-clients/edit/' . $id;

    $this->signIn($manager);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($edit);
    $this->assertResponseOk('the manager edits the client before it has an Editor group');

    $this->answer();
    $this->postTab('oa4mp-access-controls', $id, ['group_id' => (string)$editors]);
    $this->assertSame([], $this->transport->requests, 'a manager may not choose a group they are not in');
    $this->assertNull($this->reloadClient($id)->oa4mp_access_control);

    $this->signIn($this->coAdmin);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->tab('oa4mp-access-controls', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="' . $editors . '"');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-access-controls', $id, ['group_id' => (string)$editors]);

    $this->assertRedirectContains($this->tab('oa4mp-access-controls', $id));
    $this->assertCount(2, $this->transport->requests, 'the save goes through OA4MP first');
    $this->assertSame($editors, $this->reloadClient($id)->oa4mp_access_control->group_id);

    $this->signIn($editor);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($edit);
    $this->assertResponseOk('a member of the Editor group edits the client');
    $this->assertResponseContains('Shared client');

    $this->signIn($manager);
    $this->answer();
    $this->getPage($edit);
    $this->assertRedirectNotContains('/oa4mp-client/', 'a manager outside the Editor group is refused');
    $this->assertResponseNotContains('Shared client');
    $this->postForm($edit, ['name' => 'Renamed by manager', 'home_url' => 'https://app.example.org/']);
    $this->assertSame([], $this->transport->requests);
    $this->assertSame('Shared client', $this->reloadClient($id)->name);
  }

  /**
   * A hand-built post to the Access Token tab that names another client is
   * refused, and neither client changes. A post naming another client's row
   * saves the addressed client's own row. A person who may not manage the
   * other client is refused it by the permission check.
   *
   * @return void
   */
  public function testAHandBuiltPostToTheAccessTokenTabNamingAnotherClientIsRefused(): void
  {
    $addressed = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Addressed client');
    $other = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Other client');
    $otherRow = $this->create(alias: 'Oa4mpClient.Oa4mpAccessTokens', data: [
      'oa4mp_oidc_client_id' => $other,
      'is_jwt' => false,
    ])->id;

    $this->answer();
    $this->postForm($this->tab('oa4mp-access-tokens', $addressed), [
      'oa4mp_oidc_client_id' => $other,
      'id' => $otherRow,
      'is_jwt' => '1',
    ]);

    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);
    $this->assertStringContainsString('named a different OIDC client', $this->flashText());
    $this->assertSame([], $this->transport->requests);
    $this->assertFalse($this->reloadClient($other)->oa4mp_access_token->is_jwt);
    $this->assertNull($this->reloadClient($addressed)->oa4mp_access_token);

    $identifier = $this->reloadClient($addressed)->oa4mp_identifier;
    $this->answer($this->inSyncRead(id: $addressed), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-access-tokens', $addressed, ['id' => $otherRow, 'is_jwt' => '1']);

    $this->assertRedirectContains($this->tab('oa4mp-access-tokens', $addressed));
    $this->assertSame($identifier, $this->transport->requests[1]['uri']['query']['client_id']);
    $saved = $this->reloadClient($addressed)->oa4mp_access_token;
    $this->assertTrue($saved->is_jwt);
    $this->assertNotSame($otherRow, $saved->id);
    $this->assertFalse($this->reloadClient($other)->oa4mp_access_token->is_jwt);

    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $this->setEditorGroup(clientId: $addressed, groupId: $editors);
    $editor = $this->login('editor');
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $this->signIn($editor);

    $this->answer();
    $this->postForm($this->tab('oa4mp-access-tokens', $other), ['oa4mp_oidc_client_id' => $other, 'is_jwt' => '1']);

    $this->assertRedirectNotContains('/oa4mp-client/');
    $this->assertSame([], $this->transport->requests);
    $this->assertFalse($this->reloadClient($other)->oa4mp_access_token->is_jwt);
  }

  /**
   * The JWT access token setting appears in the cfg as the Parity fixture
   * expects, and leaves it again when turned off.
   *
   * @return void
   */
  public function testTheJwtAccessTokenSettingAppearsInTheCfg(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->tab('oa4mp-access-tokens', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('JWT Format');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-access-tokens', $id, ['is_jwt' => '1']);

    $this->assertRedirectContains($this->tab('oa4mp-access-tokens', $id));
    $this->assertSame(
      $this->expectedCfg('jwt-access-token')['tokens']['access'],
      $this->sentBody(1)['cfg']['tokens']['access']
    );
    $this->assertTrue($this->reloadClient($id)->oa4mp_access_token->is_jwt);

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-access-tokens', $id, ['is_jwt' => '0']);

    $this->assertArrayNotHasKey('access', $this->sentBody(1)['cfg']['tokens']);
    $this->assertFalse($this->reloadClient($id)->oa4mp_access_token->is_jwt);
  }

  /**
   * A refresh token lifetime of a year or more never reaches OA4MP; a valid
   * one is sent outside the cfg and stored.
   *
   * @return void
   */
  public function testARefreshTokenLifetimeIsCheckedBeforeItIsSent(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    $this->answer();
    $this->postTab('oa4mp-refresh-tokens', $id, ['token_lifetime' => '31536000']);

    $this->assertNoRedirect();
    $this->assertStringContainsString('less than one year', $this->flashText());
    $this->assertSame([], $this->transport->requests);
    $this->assertNull($this->reloadClient($id)->oa4mp_refresh_token);

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postTab('oa4mp-refresh-tokens', $id, ['token_lifetime' => '86400']);

    $this->assertRedirectContains($this->tab('oa4mp-refresh-tokens', $id));
    $this->assertSame('86400', (string)$this->sentBody(1)['rt_lifetime']);
    $this->assertSame(['authorization_code', 'refresh_token'], $this->sentBody(1)['grant_types']);
    $this->assertSame(86400, $this->reloadClient($id)->oa4mp_refresh_token->token_lifetime);
  }

  /**
   * For a public client the Access Token and Authorization tabs are absent
   * from the tab bar, and their addresses are refused on GET and POST before
   * anything is sent or stored. Its Scopes tab is read-only and refuses a
   * save; its Refresh Token and Editors tabs remain. A confidential client's
   * bar shows every tab.
   *
   * @return void
   */
  public function testForAPublicClientTheAuthorizationAndTokenTabsAreAbsent(): void
  {
    $public = $this->storedPublicClient();
    $confidential = $this->storedClient(adminClientId: $this->adminClient->id);
    $tabs = [
      'oa4mp-oidc-client-scopes' => true,
      'oa4mp-callbacks' => true,
      'oa4mp-refresh-tokens' => true,
      'oa4mp-access-tokens' => false,
      'oa4mp-authorizations' => false,
      'oa4mp-access-controls' => true,
    ];

    $this->answer($this->inSyncRead(id: $confidential));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $confidential);
    $this->assertResponseOk($this->flashText());

    foreach (array_keys($tabs) as $tab) {
      $this->assertResponseContains($this->tab($tab, $confidential), "a confidential client has the $tab tab");
    }

    $this->answer($this->inSyncRead(id: $public));
    $this->getPage('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public);
    $this->assertResponseOk($this->flashText());

    foreach ($tabs as $tab => $shown) {
      if ($shown) {
        $this->assertResponseContains($this->tab($tab, $public), "a public client has the $tab tab");
      } else {
        $this->assertResponseNotContains($this->tab($tab, $public), "a public client has no $tab tab");
      }
    }

    $refusals = ['oa4mp-access-tokens' => 'JWT Format', 'oa4mp-authorizations' => 'Authorization settings'];

    foreach ($refusals as $tab => $why) {
      $this->answer();
      $this->getPage($this->tab($tab, $public));

      $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public, $tab);
      $this->assertStringContainsString($why, $this->flashText(), $tab);

      $this->postTab($tab, $public, ['is_jwt' => '1', 'require_active' => '1']);

      $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $public, $tab);
      $this->assertSame([], $this->transport->requests, "$tab never calls OA4MP for a public client");
    }

    $client = $this->reloadClient($public);
    $this->assertNull($client->oa4mp_access_token);
    $this->assertNull($client->oa4mp_authorization);

    $this->answer($this->inSyncRead(id: $public));
    $this->getPage($this->tab('oa4mp-oidc-client-scopes', $public));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('Public clients may only use the openid scope');
    $this->assertResponseContains('value="profile" disabled="disabled"');

    $this->answer();
    $this->postTab('oa4mp-oidc-client-scopes', $public, ['scopes' => ['profile']]);
    $this->assertSame([], $this->transport->requests);
    $this->assertSame(['openid'], array_map(fn($s) => $s->scope, $this->reloadClient($public)->oa4mp_scopes));

    $this->answer($this->inSyncRead(id: $public));
    $this->getPage($this->tab('oa4mp-refresh-tokens', $public));
    $this->assertResponseOk($this->flashText());
  }

  /**
   * Every tab opens for an editor of the client once it is in sync, with the
   * tab bar linking each tab; an ordinary member is refused every tab and
   * Registry's standard pages for the tabs' records are refused to everyone.
   *
   * @return void
   */
  public function testEveryTabOpensForAnEditorAndIsRefusedToAMember(): void
  {
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $id = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Edited client');
    $this->setEditorGroup(clientId: $id, groupId: $editors);
    $authzRow = $this->reloadClient($id)->oa4mp_authorization->id;

    $editor = $this->login('editor');
    $member = $this->login('member');
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $this->createPerson(coId: $this->coId, login: $member);
    $tabs = [
      'oa4mp-oidc-client-scopes' => 'org.cilogon.userinfo',
      'oa4mp-refresh-tokens' => 'Token Lifetime',
      'oa4mp-access-tokens' => 'JWT Format',
      'oa4mp-authorizations' => 'Require Active Status',
      'oa4mp-access-controls' => 'Editor Group',
    ];

    $this->signIn($editor);

    foreach ($tabs as $tab => $expected) {
      $this->answer($this->inSyncRead(id: $id));
      $this->getPage($this->tab($tab, $id));

      $this->assertResponseOk($tab . ' ' . $this->flashText());
      $this->assertResponseContains($expected, $tab);
      $this->assertResponseContains('Edited client', $tab);
      $this->assertCount(1, $this->transport->requests, "$tab checks the client is in sync");
      // Core cannot find the client of a PUT to a tab's address, so the
      // form of a stored row must post as a POST.
      $this->assertResponseNotContains('name="_method" value="PUT"', $tab);
      // A browser will not submit a form with a required checkbox unticked.
      $this->assertSame([], $this->requiredCheckboxes(), $tab);

      foreach (array_keys($tabs) as $linked) {
        $this->assertResponseContains($this->tab($linked, $id), "$tab links the $linked tab");
      }
    }

    $this->signIn($member);

    foreach (array_keys($tabs) as $tab) {
      $this->answer();
      $this->getPage($this->tab($tab, $id));
      $this->assertRedirectNotContains('/oa4mp-client/', $tab);
      $this->assertResponseNotContains('Edited client', $tab);
      $this->assertSame([], $this->transport->requests, $tab);
    }

    foreach ([$this->coAdmin, $editor] as $login) {
      $this->signIn($login);
      $this->getPage('/oa4mp-client/oa4mp-authorizations/edit/' . $authzRow);
      $this->assertRedirectNotContains('/oa4mp-client/', $login);
      $this->postForm('/oa4mp-client/oa4mp-authorizations/edit/' . $authzRow, [
        'require_active' => '0',
        'oa4mp_oidc_client_id' => $id,
      ]);
      $this->assertTrue($this->reloadClient($id)->oa4mp_authorization->require_active, $login);
    }
  }
}
