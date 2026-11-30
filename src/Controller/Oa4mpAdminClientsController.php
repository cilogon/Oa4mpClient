<?php
/**
 * COmanage Registry Oa4mpClient Plugin Admin Clients Controller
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

namespace Oa4mpClient\Controller;

use App\Controller\StandardPluginController;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\ORM\Exception\PersistenceFailedException;
use Oa4mpClient\Model\Table\Oa4mpAdminClientsTable;

/**
 * Admin client pages: the settings and delete for an allowed platform
 * administrator, delegation for CO administrators too, and an index of Admin
 * clients across every CO. Registry's RegistryAuthComponent checks each
 * action against the table's permissions, which the role resolver answers.
 *
 * An Admin client is created by adding a Server of this type on core's
 * Servers page, which leads to the edit page here. Every write is an explicit
 * action that takes the record's id and Server link from the stored record.
 */
class Oa4mpAdminClientsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;

  /**
   * Pagination for the index across COs.
   *
   * @var array<string, mixed>
   */
  protected array $paginate = [
    'order' => [
      'Oa4mpAdminClients.id' => 'asc',
    ],
  ];

  /**
   * Callback run prior to the request render: name the parent Server in the
   * breadcrumbs.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->Oa4mpAdminClients->Servers->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->Oa4mpAdminClients->Servers->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->Oa4mpAdminClients->Servers->getPrimaryKey());
    }

    if ($this->request->getParam('action') === 'edit') {
      // The default for the claims QDL path, offered while none is stored,
      // as in release 7.0.0.
      $this->set('vv_qdl_claim_default', getenv('COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT') ?: null);
    }

    $response = parent::beforeRender($event);

    // Core titles pages from its own domain, which does not hold the
    // plugin's names.
    $titles = [
      'delegate' => __d('oa4mp_client', 'operation.Oa4mpAdminClients.delegate'),
      'index' => __d('oa4mp_client', 'controller.Oa4mpAdminClients', [99]),
    ];

    if (isset($titles[$this->request->getParam('action')])) {
      $this->set('vv_title', $titles[$this->request->getParam('action')]);
    }

    return $response;
  }

  /**
   * Set an Admin client's management group. CO administrators may delegate
   * as well as allowed platform administrators, as in release 7.0.0. Only
   * an active group of the Admin client's own CO can be chosen.
   *
   * @param string $id Admin client ID
   * @return Response|null
   */
  public function delegate(string $id): ?Response
  {
    $table = $this->Oa4mpAdminClients;
    $obj = $table->get((int)$id);
    $coId = $table->findCoForRecord((int)$obj->id);

    $groups = $table->ManageGroups->find('list')
      ->where([
        'ManageGroups.co_id' => $coId,
        'ManageGroups.status' => SuspendableStatusEnum::Active,
      ])
      ->orderBy(['ManageGroups.name' => 'ASC'])
      ->toArray();

    $this->set('manageGroups', $groups);
    $this->set('vv_is_editable', true);

    if ($this->request->is(['post', 'put'])) {
      $groupId = $this->request->getData('manage_group_id');

      if ($groupId === null || $groupId === '') {
        $groupId = null;
      } elseif (!is_numeric($groupId) || !array_key_exists((int)$groupId, $groups)) {
        $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpAdminClients.delegate.group'));

        return $this->redirect(['action' => 'delegate', $obj->id]);
      } else {
        $groupId = (int)$groupId;
      }

      $obj = $table->patchEntity(
        $obj,
        ['manage_group_id' => $groupId],
        ['accessibleFields' => ['manage_group_id' => true]]
      );

      if ($table->save($obj)) {
        $this->Flash->success(__d('result', 'saved'));

        return $this->redirect(['action' => 'delegate', $obj->id]);
      }

      $this->flashErrors($obj);
    }

    return $this->renderForm($obj, 'delegate');
  }

  /**
   * Delete an Admin client by deleting its Server row, which removes the
   * Admin client and its DynamoDB Default configuration with it. The delete
   * rule on core's Servers table refuses while the Admin client has OIDC
   * clients, and refuses every delete that does not come from here.
   *
   * @param string $id Admin client ID
   * @return Response|null
   */
  public function delete($id): ?Response
  {
    $this->request->allowMethod(['post', 'delete']);

    $obj = $this->Oa4mpAdminClients->get((int)$id);
    $servers = $this->fetchTable('Servers');
    $server = $servers->get($obj->server_id);

    $cxn = ConnectionManager::get('default');
    $cxn->begin();

    try {
      $servers->deleteOrFail($server, [Oa4mpAdminClientsTable::DELETE_OPTION => true]);
      $cxn->commit();
    } catch (PersistenceFailedException $e) {
      $cxn->rollback();

      $errors = $server->getErrors();
      $this->Flash->error(!empty($errors['id']) ? implode(',', $errors['id']) : $e->getMessage());

      return $this->redirect(['action' => 'edit', $obj->id]);
    }

    $this->Flash->success(__d('result', 'deleted.a', [$server->description]));

    return $this->redirect(['action' => 'index']);
  }

  /**
   * Edit an Admin client's settings. Only the settings on the page are
   * saved; the record's id and Server link are never taken from the form,
   * and a secret left blank keeps its stored value.
   *
   * @param string $id Admin client ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    if (!$this->request->is(['post', 'put'])) {
      return parent::edit($id);
    }

    $table = $this->Oa4mpAdminClients;
    $obj = $this->patchSettings(
      entity: $table->get((int)$id),
      fields: Oa4mpAdminClientsTable::SETTINGS_FIELDS,
      secrets: ['secret'],
      validate: 'configure'
    );

    if ($table->save($obj)) {
      $this->Flash->success(__d('result', 'saved'));

      return $this->redirect(['action' => 'edit', $obj->id]);
    }

    $this->flashErrors($obj);

    return $this->renderForm($obj, 'edit');
  }
}
