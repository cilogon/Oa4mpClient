<?php
/**
 * COmanage Registry Oa4mpClient Plugin Named Configurations Controller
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
use Oa4mpClient\Lib\Enum\ScopeEnum;
use Oa4mpClient\Model\Table\Oa4mpNamedConfigsTable;

/**
 * The Named configuration definitions of an Admin client, on a tab of the
 * Admin client's page, for allowed platform administrators. Ported from
 * Oa4mpClientCoNamedConfigsController in release 7.0.0, whose definitions
 * belonged to an Admin client in the same way.
 *
 * Every write is an explicit action: the record's id and Admin client link
 * never come from the form. A definition's scopes are openid, any of the
 * other standard scopes ticked, and any additional scopes entered one per
 * line, as on the 7.0.0 page.
 */
class Oa4mpNamedConfigsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;

  /**
   * Callback run prior to the request render: name the parent Admin client
   * in the breadcrumbs, offer the standard scopes, and show the stored
   * scopes of the definition on the page.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $adminClients = $this->Oa4mpNamedConfigs->Oa4mpAdminClients;

      $this->set('vv_bc_parent_obj', $adminClients->get($link->value));
      $this->set('vv_bc_parent_displayfield', $adminClients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $adminClients->getPrimaryKey());
    }

    $this->set(
      'vv_standard_scopes',
      array_combine(Oa4mpNamedConfigsTable::STANDARD_SCOPES, Oa4mpNamedConfigsTable::STANDARD_SCOPES)
    );

    $obj = $this->viewBuilder()->getVar('vv_obj');

    // A form shown again after a refused save keeps the scopes as posted.
    if ($obj instanceof EntityInterface && !$obj->has('scopes')) {
      $this->setScopeFields(entity: $obj, scopes: $this->storedScopes(entity: $obj));
    }

    $response = parent::beforeRender($event);

    // Core titles pages from its own domain, which does not hold the
    // plugin's names.
    $titles = [
      'add' => __d('operation', 'add.a', [__d('oa4mp_client', 'controller.Oa4mpNamedConfigs', [1])]),
      'index' => __d('oa4mp_client', 'controller.Oa4mpNamedConfigs', [99]),
    ];

    if (isset($titles[$this->request->getParam('action')])) {
      $this->set('vv_title', $titles[$this->request->getParam('action')]);
    }

    return $response;
  }

  /**
   * Add a Named configuration to an Admin client. The Admin client is the
   * primary link Registry resolved for the request.
   *
   * @return Response|null
   */
  public function add(): ?Response
  {
    if (!$this->request->is('post')) {
      return parent::add();
    }

    $table = $this->Oa4mpNamedConfigs;
    $adminClientId = (int)$this->getPrimaryLink(true)->value;

    $resolver = new RoleResolver(auth: $this->RegistryAuth);

    // The Admin client must exist, and its CO is where the definition lives.
    if (
      !$resolver->allows(subject: RoleResolver::NAMED_CONFIG, action: 'add')
      || !$resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'edit', id: $adminClientId)
    ) {
      throw new ForbiddenException(__d('error', 'perm'));
    }

    $obj = $table->newEmptyEntity();
    $obj->set('oa4mp_admin_client_id', $adminClientId, ['guard' => false]);

    return $this->saveDefinition(entity: $obj, action: 'add');
  }

  /**
   * Edit a Named configuration. Editing one sends nothing to the OA4MP
   * server: a client using it is updated when that client is next saved, as
   * in release 7.0.0.
   *
   * @param string $id Named configuration ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    if (!$this->request->is(['post', 'put'])) {
      return parent::edit($id);
    }

    return $this->saveDefinition(entity: $this->Oa4mpNamedConfigs->get((int)$id), action: 'edit');
  }

  /**
   * Copy the posted settings and scopes onto a definition and save them, or
   * show the form again with the errors.
   *
   * @param EntityInterface $entity The definition, its id and Admin client
   *                                link already taken from the stored record
   * @param string          $action add or edit
   * @return Response|null
   */
  private function saveDefinition(EntityInterface $entity, string $action): ?Response
  {
    $table = $this->Oa4mpNamedConfigs;

    $obj = $this->patchSettings(
      entity: $entity,
      fields: Oa4mpNamedConfigsTable::SETTINGS_FIELDS,
      secrets: []
    );

    $scopes = $this->postedScopes(entity: $obj);

    if (!$obj->hasErrors() && $table->saveWithScopes(config: $obj, scopes: $scopes)) {
      $this->Flash->success(__d('result', 'saved'));

      return $this->redirect(['action' => 'edit', $obj->id]);
    }

    $this->flashErrors($obj);

    return $this->renderForm($obj, $action);
  }

  /**
   * The scopes the form posted: openid, the standard scopes ticked, and the
   * additional scopes, one per line or separated by spaces, without
   * duplicates. The form fields are set on the entity so a form shown again
   * keeps them, and an unknown standard scope is an error on the entity.
   *
   * @param EntityInterface $entity The definition being saved
   * @return array<int, string>
   */
  private function postedScopes(EntityInterface $entity): array
  {
    $posted = $this->request->getData('scopes');
    $standard = is_array($posted) ? array_values(array_filter($posted, 'is_string')) : [];
    $standard = array_values(array_filter($standard, fn(string $s): bool => $s !== ''));

    $additional = $this->request->getData('additional_scopes');
    $additional = is_string($additional) ? preg_split('/\s+/', trim($additional), -1, PREG_SPLIT_NO_EMPTY) : [];

    $scopes = [];

    foreach (Oa4mpNamedConfigsTable::STANDARD_SCOPES as $scope) {
      if ($scope === ScopeEnum::OPENID || in_array($scope, $standard, true)) {
        $scopes[] = $scope;
      }
    }

    $scopes = array_values(array_unique(array_merge($scopes, $additional)));

    // Setting a field clears its errors, so the errors come after.
    $this->setScopeFields(entity: $entity, scopes: $scopes);

    foreach (array_diff($standard, Oa4mpNamedConfigsTable::STANDARD_SCOPES) as $unknown) {
      $entity->setError('scopes', [__d('oa4mp_client', 'error.Oa4mpNamedConfigs.scopes', [$unknown])]);
    }

    return $scopes;
  }

  /**
   * The stored scopes of a definition, oldest first.
   *
   * @param EntityInterface $entity The definition
   * @return array<int, string>
   */
  private function storedScopes(EntityInterface $entity): array
  {
    if ($entity->isNew()) {
      return [ScopeEnum::OPENID];
    }

    return $this->Oa4mpNamedConfigs->Oa4mpScopes->find()
      ->where(['oa4mp_named_config_id' => $entity->get('id')])
      ->orderBy(['id' => 'ASC'])
      ->all()
      ->extract('scope')
      ->toList();
  }

  /**
   * Set the two scope fields the form shows: the standard scopes, and the
   * additional scopes one per line. Neither is a column; they are never
   * saved with the definition.
   *
   * @param EntityInterface    $entity The definition
   * @param array<int, string> $scopes Its scopes
   * @return void
   */
  private function setScopeFields(EntityInterface $entity, array $scopes): void
  {
    $standard = array_values(array_intersect($scopes, Oa4mpNamedConfigsTable::STANDARD_SCOPES));
    $additional = array_values(array_diff($scopes, Oa4mpNamedConfigsTable::STANDARD_SCOPES));

    $entity->set('scopes', $standard, ['guard' => false]);
    $entity->set('additional_scopes', implode("\n", $additional), ['guard' => false]);
    $entity->setDirty('scopes', false);
    $entity->setDirty('additional_scopes', false);
  }
}
