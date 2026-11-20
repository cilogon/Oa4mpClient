<?php
/**
 * COmanage Registry Oa4mpClient Plugin Rule Builder Event Listener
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

namespace Oa4mpClient\Lib\Events;

use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\RulesChecker;
use Oa4mpClient\Model\Table\Oa4mpAdminClientsTable;

/**
 * Adds the plugin's delete rules to core tables when their rules are built,
 * the way core's own RuleBuilderEventListener adds its rules.
 *
 * Registry 5.3.0 deletes an entry point only through its Server row, and its
 * soft delete ignores a refusal raised further down the cascade, so a rule on
 * the plugin's own tables would be discarded. The rules therefore sit on
 * core's Servers and Groups tables, where every page and REST API delete
 * checks them before anything is deleted.
 *
 * Known gap, accepted for now: core's StandardController::delete() skips all
 * rules when the posted form carries hard-delete=1, for any model, although
 * core added that flag for Person records. A hand-built request to
 * /servers/delete/<id> with that flag therefore removes an Admin client and
 * its OIDC client records without deleting the clients on OA4MP, and one to
 * /groups/delete/<id> removes a group an Admin client or OIDC client still
 * uses.
 */
class RuleBuilderEventListener implements EventListenerInterface
{
  use LocatorAwareTrait;

  /**
   * Define the list of implemented events.
   *
   * @return array<string, mixed>
   */
  public function implementedEvents(): array
  {
    return [
      'Model.buildRules' => 'buildRules',
    ];
  }

  /**
   * Add the plugin's rules to a core table's rules checker.
   *
   * @param EventInterface $event Cake Event, whose subject is the table
   * @param RulesChecker   $rules The table's rules checker
   * @return void
   */
  public function buildRules(EventInterface $event, RulesChecker $rules): void
  {
    $alias = $event->getSubject()->getRegistryAlias();

    if ($alias === 'Groups') {
      // AR-Oa4mpAdminClient-4 A group an Admin client uses as its
      // management group cannot be deleted. AR-Oa4mpAccessControl-2 A group
      // an OIDC client uses as its Editor group cannot be deleted.
      // AR-Oa4mpAuthorization-2 A group an OIDC client uses as its
      // Authorized User Group cannot be deleted.
      $rules->addDelete(
        [$this, 'ruleGroupInUseDelete'],
        'oa4mpGroupInUseDelete',
        ['errorField' => 'id']
      );

      return;
    }

    if ($alias !== 'Servers') {
      return;
    }

    // AR-Oa4mpAdminClient-2 The Server row of an Admin client that still
    // manages OIDC clients cannot be deleted. AR-Oa4mpAdminClient-3 The
    // Server row of an Admin client is deleted only by the plugin's own
    // delete action, which the role resolver guards, so core's Servers page
    // and REST API cannot delete it.
    $rules->addDelete(
      [$this, 'ruleAdminClientServerDelete'],
      'oa4mpAdminClientServerDelete',
      ['errorField' => 'id']
    );
  }

  /**
   * Application rule: a Server row may be deleted unless it carries an Admin
   * client that has OIDC clients, or that the plugin is not deleting.
   *
   * The Admin client is found by its link to the Server row, not by the
   * row's plugin field, which core's Servers edit accepts from posted data.
   *
   * @param EntityInterface      $entity  The Server being deleted
   * @param array<string, mixed> $options Delete options
   * @return bool|string                  true, or the reason the delete is refused
   */
  public function ruleAdminClientServerDelete(EntityInterface $entity, array $options): bool|string
  {
    $adminClients = $this->fetchTable('Oa4mpClient.Oa4mpAdminClients');

    $adminClient = $adminClients->find()
      ->where(['server_id' => $entity->get('id')])
      ->first();

    if ($adminClient === null) {
      return true;
    }

    $count = $adminClients->oidcClientCount((int)$adminClient->id);

    if ($count > 0) {
      return __d('oa4mp_client', 'error.Oa4mpAdminClients.delete.clients', [$count]);
    }

    if (empty($options[Oa4mpAdminClientsTable::DELETE_OPTION])) {
      return __d('oa4mp_client', 'error.Oa4mpAdminClients.delete.server');
    }

    return true;
  }

  /**
   * Application rule: a group may be deleted unless an Admin client uses it
   * as its management group, or an OIDC client as its Editor group or
   * Authorized User Group. The reason names each use.
   *
   * @param EntityInterface      $entity  The Group being deleted
   * @param array<string, mixed> $options Delete options
   * @return bool|string                  true, or the reason the delete is refused
   */
  public function ruleGroupInUseDelete(EntityInterface $entity, array $options): bool|string
  {
    $groupId = (int)$entity->get('id');
    $uses = [];

    $adminClients = $this->fetchTable('Oa4mpClient.Oa4mpAdminClients')->find()
      ->contain(['Servers'])
      ->where(['Oa4mpAdminClients.manage_group_id' => $groupId])
      ->orderBy(['Oa4mpAdminClients.id' => 'ASC'])
      ->all();

    foreach ($adminClients as $adminClient) {
      $uses[] = __d(
        'oa4mp_client',
        'error.Groups.in_use.manage',
        [$adminClient->server->description ?? $adminClient->id]
      );
    }

    $clientUses = [
      'Oa4mpClient.Oa4mpAccessControls' => ['group_id', 'error.Groups.in_use.editor'],
      'Oa4mpClient.Oa4mpAuthorizations' => ['authz_group_id', 'error.Groups.in_use.authz'],
    ];

    foreach ($clientUses as $tableAlias => [$column, $message]) {
      $table = $this->fetchTable($tableAlias);
      $rows = $table->find()
        ->contain(['Oa4mpOidcClients'])
        ->where([$table->aliasField($column) => $groupId])
        ->orderBy([$table->aliasField('id') => 'ASC'])
        ->all();

      foreach ($rows as $row) {
        $uses[] = __d('oa4mp_client', $message, [$row->oa4mp_oidc_client->name ?? $row->oa4mp_oidc_client_id]);
      }
    }

    if (empty($uses)) {
      return true;
    }

    return __d('oa4mp_client', 'error.Groups.in_use', [implode('; ', $uses)]);
  }
}
