<?php
/**
 * COmanage Registry Oa4mpClient Plugin Authorizations Controller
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

/**
 * The Authorization tab of an OIDC client: Require Active Status, the
 * Authorized User Group, and where to send a person they refuse. Ported
 * from Oa4mpClientAuthorizationsController::manage() in release 7.0.0.
 *
 * The settings travel only in the cfg, which a public client cannot carry,
 * so for a public client the tab is not shown and its address is refused.
 * Release 7.0.0 showed the tab read-only and refused only the save. While
 * a Named configuration is applied it supplies the settings, so the tab is
 * hidden and refused, as in 7.0.0.
 *
 * The Authorized User Group must be one of the active groups of the client's
 * CO that the page offered. A redirect URL whose gate is off is cleared, as
 * the 7.0.0 page's script cleared it; the no-record redirect URL is kept
 * whatever the gates, as in 7.0.0. Release 7.0.0 saved the row id and client
 * id the form posted; here the row is the client's own.
 */
class Oa4mpAuthorizationsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * The settings the page takes from the form, besides the group.
   */
  private const FIELDS = [
    'require_active',
    'authz_group_redirect_url',
    'require_active_redirect_url',
    'no_record_redirect_url',
  ];

  /**
   * Show and save a client's authorization settings.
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

    $refused = $this->refusePublicClient(client: $client, message: 'error.Oa4mpAuthorizations.public_client');

    if ($refused !== null) {
      return $refused;
    }

    $refused = $this->refuseWhileNamedConfigApplied(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $groups = $this->activeGroups(coId: (int)$adminClient->get('server')->get('co_id'));
    $this->set('vv_groups', $groups);

    $table = $this->Oa4mpAuthorizations;
    $stored = $client->get('oa4mp_authorization');
    $authz = $stored instanceof EntityInterface ? $table->get($stored->get('id')) : $table->newEmptyEntity();
    $authz->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $authz->setDirty('oa4mp_oidc_client_id', $authz->isNew());

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderTab(entity: $authz, editable: true);
    }

    $this->logPostedRowId(storedId: $stored instanceof EntityInterface ? (int)$stored->get('id') : null);

    [$offered, $groupId] = $this->postedGroup(field: 'authz_group_id', offered: $groups);
    $authz = $table->patchEntity($authz, $this->postedSettings(groupId: $groupId), [
      'accessibleFields' => array_fill_keys(array_merge(self::FIELDS, ['authz_group_id']), true),
    ]);

    if (!$offered) {
      $authz->setError('authz_group_id', [__d('oa4mp_client', 'error.group.offered')]);
    }

    if ($authz->hasErrors()) {
      $this->flashErrors($authz);

      return $this->renderTab(entity: $authz, editable: true);
    }

    $edited = clone $client;
    $edited->set('oa4mp_authorization', $authz);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->save($authz, ['atomic' => false]),
      success: 'result.Oa4mpAuthorizations.saved',
      repair: 'error.Oa4mpAuthorizations.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $authz, editable: true)
    );
  }

  /**
   * The settings the form posted, with a redirect URL cleared when its gate
   * is off: the group redirect without a group, and the Active Status
   * redirect without Require Active Status.
   *
   * @param int|null $groupId The posted group, once checked, or null
   * @return array<string, string>
   */
  private function postedSettings(?int $groupId): array
  {
    $data = [];

    foreach (self::FIELDS as $field) {
      $value = $this->request->getData($field);
      $data[$field] = is_scalar($value) ? (string)$value : '';
    }

    $data['authz_group_id'] = $groupId === null ? '' : (string)$groupId;

    if ($groupId === null) {
      $data['authz_group_redirect_url'] = '';
    }

    if (!in_array($data['require_active'], ['1', 'true'], true)) {
      $data['require_active_redirect_url'] = '';
    }

    return $data;
  }
}
