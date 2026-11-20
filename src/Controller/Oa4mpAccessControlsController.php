<?php
/**
 * COmanage Registry Oa4mpClient Plugin Access Controls Controller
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
use Cake\Http\Response;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Throwable;

/**
 * The Editors tab of an OIDC client: the group whose members may edit it.
 * Once a client has an Editor group, a manager outside it can no longer
 * edit the client. Ported from Oa4mpClientAccessControlsController::manage()
 * in release 7.0.0.
 *
 * The group must be one the page offered: an active group of the client's
 * CO and, unless the person is a platform or CO administrator, one they are
 * a member of, as in 7.0.0. The Editor group is not sent to OA4MP, but the
 * save still goes through the server first, as in 7.0.0, so it is refused
 * while the client is out of sync.
 */
class Oa4mpAccessControlsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * Show and save a client's Editor group.
   *
   * @return Response|null
   */
  public function index(): ?Response
  {
    $refused = $this->refuseOtherClient();

    if ($refused !== null) {
      return $refused;
    }

    [$client, $adminClient] = $this->tabClient();

    $groups = $this->offeredGroups(coId: (int)$adminClient->get('server')->get('co_id'));
    $this->set('vv_groups', $groups);

    $table = $this->Oa4mpAccessControls;
    $stored = $client->get('oa4mp_access_control');
    $control = $stored instanceof EntityInterface ? $table->get($stored->get('id')) : $table->newEmptyEntity();
    $control->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $control->setDirty('oa4mp_oidc_client_id', $control->isNew());

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderTab(entity: $control, editable: true);
    }

    $this->logPostedRowId(storedId: $stored instanceof EntityInterface ? (int)$stored->get('id') : null);

    [$offered, $groupId] = $this->postedGroup(field: 'group_id', offered: $groups);
    $control = $table->patchEntity(
      $control,
      ['group_id' => $groupId === null ? '' : (string)$groupId],
      ['accessibleFields' => ['group_id' => true]]
    );

    if (!$offered) {
      $control->setError('group_id', [__d('oa4mp_client', 'error.group.offered')]);
    }

    if ($control->hasErrors()) {
      $this->flashErrors($control);

      return $this->renderTab(entity: $control, editable: true);
    }

    $edited = clone $client;
    $edited->set('oa4mp_access_control', $control);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->save($control, ['atomic' => false]),
      success: 'result.Oa4mpAccessControls.saved',
      repair: 'error.Oa4mpAccessControls.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $control, editable: true)
    );
  }

  /**
   * The groups the page offers: the active groups of the CO, and for anyone
   * but a platform or CO administrator only those they are a member of.
   *
   * @param int $coId CO ID
   * @return array<int, string>
   */
  private function offeredGroups(int $coId): array
  {
    $groups = $this->activeGroups(coId: $coId);

    if ($this->RegistryAuth->isPlatformAdmin() || $this->RegistryAuth->isCoAdmin($coId)) {
      return $groups;
    }

    $personId = null;

    try {
      $personId = $this->RegistryAuth->getPersonID($coId);
    } catch (Throwable) {
      // No authenticated person in this CO.
    }

    if (empty($personId)) {
      return [];
    }

    $members = $this->fetchTable('GroupMembers');

    return array_filter(
      $groups,
      fn(int $groupId): bool => $members->isMember(groupId: $groupId, personId: (int)$personId),
      ARRAY_FILTER_USE_KEY
    );
  }
}
