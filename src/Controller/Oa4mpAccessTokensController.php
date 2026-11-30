<?php
/**
 * COmanage Registry Oa4mpClient Plugin Access Tokens Controller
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
 * The Access Token tab of an OIDC client: whether its access tokens are
 * JWTs. Ported from Oa4mpClientAccessTokensController::manage() in release
 * 7.0.0.
 *
 * The setting travels only in the cfg, which a public client cannot carry,
 * so for a public client the tab is not shown and its address is refused.
 * Release 7.0.0 showed the tab read-only and refused only the save. While
 * a Named configuration is applied it supplies the setting, so the tab is
 * hidden and refused, as in 7.0.0.
 *
 * Release 7.0.0 saved the row id and client id the form posted; here the
 * row is the client's own, and only the setting is taken from the form.
 */
class Oa4mpAccessTokensController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * Show and save a client's access token settings.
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

    $refused = $this->refusePublicClient(client: $client, message: 'error.Oa4mpAccessTokens.public_client');

    if ($refused !== null) {
      return $refused;
    }

    $refused = $this->refuseWhileNamedConfigApplied(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $table = $this->Oa4mpAccessTokens;
    $stored = $client->get('oa4mp_access_token');
    $token = $stored instanceof EntityInterface ? $table->get($stored->get('id')) : $table->newEmptyEntity();
    $token->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $token->setDirty('oa4mp_oidc_client_id', $token->isNew());

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderTab(entity: $token, editable: true);
    }

    $this->logPostedRowId(storedId: $stored instanceof EntityInterface ? (int)$stored->get('id') : null);

    $token = $this->patchSettings(entity: $token, fields: ['is_jwt'], secrets: []);

    if ($token->hasErrors()) {
      $this->flashErrors($token);

      return $this->renderTab(entity: $token, editable: true);
    }

    $edited = clone $client;
    $edited->set('oa4mp_access_token', $token);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->save($token, ['atomic' => false]),
      success: 'result.Oa4mpAccessTokens.saved',
      repair: 'error.Oa4mpAccessTokens.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $token, editable: true)
    );
  }
}
