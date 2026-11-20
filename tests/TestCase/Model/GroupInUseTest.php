<?php
/**
 * COmanage Registry Oa4mpClient Plugin Group In Use Test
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

namespace Oa4mpClient\Test\TestCase\Model;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;

/**
 * Deleting a group that an Admin client uses as its management group, or an
 * OIDC client as its Editor group or Authorized User Group, is refused by
 * the delete rule the plugin adds to core's Groups table, and the refusal
 * names each use. Driven through core's own Groups page.
 */
class GroupInUseTest extends TestCase
{
  use IntegrationTestTrait;
  use OidcClientPagesTrait;
  use RegistryRecordsTrait;

  /**
   * The CO the tests work in.
   */
  private int $coId;

  /**
   * Set up the CO, sign in as its administrator, and set up the pages.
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
   * A group, unless it was deleted: Registry's Changelog behavior leaves a
   * deleted row out of every find.
   *
   * @param int $id Group ID
   * @return \Cake\Datasource\EntityInterface|null
   */
  private function liveGroup(int $id): ?\Cake\Datasource\EntityInterface
  {
    $this->getTableLocator()->clear();

    $group = $this->getTableLocator()->get('Groups')->find()
      ->where(['Groups.id' => $id])
      ->first();

    $this->assertTrue($group === null || $group->deleted !== true);

    return $group;
  }

  /**
   * Deleting a group in use on core's Groups page is refused for each of the
   * three uses, the group is not marked deleted, and the message names where
   * it is used. A group used twice names both uses.
   *
   * @return void
   */
  public function testDeletingAGroupInUseOnCoreGroupsPageIsRefused(): void
  {
    $manage = $this->createGroup(coId: $this->coId, name: 'Managers');
    $editor = $this->createGroup(coId: $this->coId, name: 'Editors');
    $authz = $this->createGroup(coId: $this->coId, name: 'Authorized');

    $adminClient = $this->configuredAdminClient(coId: $this->coId, settings: ['manage_group_id' => $manage]);
    $server = $this->getTableLocator()->get('Servers')->get($adminClient->server_id);
    $edited = $this->storedClient(adminClientId: $adminClient->id, name: 'Edited client');
    $this->setEditorGroup(clientId: $edited, groupId: $editor);
    $gated = $this->storedClient(adminClientId: $adminClient->id, name: 'Gated client');
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpAuthorizations')->updateAll(
      ['authz_group_id' => $authz],
      ['oa4mp_oidc_client_id' => $gated]
    );
    $this->setEditorGroup(clientId: $gated, groupId: $authz);

    foreach (
      [
        'management group' => [$manage, ['management group of OA4MP Admin Client ' . $server->description]],
        'Editor group' => [$editor, ['Editor group of OIDC client Edited client']],
        'Authorized User Group' => [$authz, [
          'Editor group of OIDC client Gated client',
          'Authorized User Group of OIDC client Gated client',
        ]],
      ] as $use => [$groupId, $named]
    ) {
      $this->postForm('/groups/delete/' . $groupId);

      $this->assertRedirectContains('/groups/edit/' . $groupId, $use);
      $this->assertStringContainsString('cannot be deleted while it is in use', $this->flashText(), $use);

      foreach ($named as $where) {
        $this->assertStringContainsString($where, $this->flashText(), $use);
      }

      $this->assertNotNull($this->liveGroup($groupId), "the $use is not marked deleted");
    }
  }

  /**
   * A group nothing in the plugin uses is deleted as usual, including one
   * whose OIDC client is gone.
   *
   * @return void
   */
  public function testAGroupNotInUseIsDeleted(): void
  {
    $unused = $this->createGroup(coId: $this->coId, name: 'Unused');
    $released = $this->createGroup(coId: $this->coId, name: 'Released');
    $adminClient = $this->configuredAdminClient(coId: $this->coId);
    $client = $this->storedClient(adminClientId: $adminClient->id);
    $this->setEditorGroup(clientId: $client, groupId: $released);

    $clients = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients');
    $clients->deleteOrFail($clients->get($client));

    foreach ([$unused, $released] as $groupId) {
      $this->postForm('/groups/delete/' . $groupId);

      $this->assertStringNotContainsString('in use', $this->flashText());
      $this->assertNull($this->liveGroup($groupId));
    }
  }
}
