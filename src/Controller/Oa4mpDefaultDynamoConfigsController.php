<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Default Configurations Controller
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
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Lib\Enum\AwsRegionEnum;
use Oa4mpClient\Model\Table\Oa4mpDefaultDynamoConfigsTable;

/**
 * An Admin client's DynamoDB Default configuration, on a tab of the Admin
 * client's page. An allowed platform administrator adds it once and edits it
 * afterwards. Every write is an explicit action: the record's id and Admin
 * client link never come from the form, and an AWS secret key left blank
 * keeps its stored value.
 */
class Oa4mpDefaultDynamoConfigsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;

  /**
   * The write-only settings.
   */
  private const SECRETS = ['aws_secret_access_key'];

  /**
   * Callback run prior to the request render: name the parent Admin client
   * in the breadcrumbs and tabs, and offer the AWS regions.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $adminClients = $this->Oa4mpDefaultDynamoConfigs->Oa4mpAdminClients;

      $this->set('vv_bc_parent_obj', $adminClients->get($link->value));
      $this->set('vv_bc_parent_displayfield', $adminClients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $adminClients->getPrimaryKey());
    }

    $this->set('vv_aws_regions', AwsRegionEnum::ALL);

    $response = parent::beforeRender($event);

    // Core titles pages from its own domain, which does not hold the
    // plugin's names.
    $titles = [
      'add' => __d('operation', 'add.a', [__d('oa4mp_client', 'controller.Oa4mpDefaultDynamoConfigs', [1])]),
      'index' => __d('oa4mp_client', 'controller.Oa4mpDefaultDynamoConfigs', [99]),
    ];

    if (isset($titles[$this->request->getParam('action')])) {
      $this->set('vv_title', $titles[$this->request->getParam('action')]);
    }

    return $response;
  }

  /**
   * Add the Default configuration of an Admin client. The Admin client is
   * the primary link Registry resolved for the request, and the person must
   * be allowed to edit that Admin client.
   *
   * @return Response|null
   */
  public function add(): ?Response
  {
    if (!$this->request->is('post')) {
      return parent::add();
    }

    $table = $this->Oa4mpDefaultDynamoConfigs;
    $adminClientId = (int)$this->getPrimaryLink(true)->value;

    $resolver = new RoleResolver(auth: $this->RegistryAuth);

    if (!$resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'edit', id: $adminClientId)) {
      throw new ForbiddenException(__d('error', 'perm'));
    }

    $obj = $table->newEmptyEntity();
    $obj->set('oa4mp_admin_client_id', $adminClientId, ['guard' => false]);

    return $this->saveSettings(entity: $obj, action: 'add');
  }

  /**
   * Edit the Default configuration.
   *
   * @param string $id Default configuration ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    if (!$this->request->is(['post', 'put'])) {
      return parent::edit($id);
    }

    return $this->saveSettings(entity: $this->Oa4mpDefaultDynamoConfigs->get((int)$id), action: 'edit');
  }

  /**
   * Patch the posted settings into a Default configuration and save it.
   *
   * @param EntityInterface $entity The Default configuration
   * @param string          $action add or edit, the form to show again on errors
   * @return Response|null
   */
  private function saveSettings(EntityInterface $entity, string $action): ?Response
  {
    $obj = $this->patchSettings(
      entity: $entity,
      fields: Oa4mpDefaultDynamoConfigsTable::SETTINGS_FIELDS,
      secrets: self::SECRETS
    );

    if ($this->Oa4mpDefaultDynamoConfigs->save($obj)) {
      $this->Flash->success(__d('result', 'saved'));

      return $this->redirect(['action' => 'edit', $obj->id]);
    }

    $this->flashErrors($obj);

    return $this->renderForm($obj, $action);
  }
}
