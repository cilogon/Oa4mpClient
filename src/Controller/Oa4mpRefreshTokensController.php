<?php
/**
 * COmanage Registry Oa4mpClient Plugin Refresh Tokens Controller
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
 * The Refresh Token tab of an OIDC client: the lifetime of its refresh
 * tokens, in seconds. A lifetime of zero issues none. Ported from
 * Oa4mpClientRefreshTokensController::manage() in release 7.0.0.
 *
 * The lifetime is sent outside the cfg, so the tab applies to public clients
 * too, as in 7.0.0.
 *
 * Release 7.0.0 saved the row id and client id the form posted; here the
 * row is the client's own, and only the lifetime is taken from the form.
 */
class Oa4mpRefreshTokensController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * Show and save a client's refresh token settings.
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

    $table = $this->Oa4mpRefreshTokens;
    $stored = $client->get('oa4mp_refresh_token');
    $token = $stored instanceof EntityInterface ? $table->get($stored->get('id')) : $table->newEmptyEntity();
    $token->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $token->setDirty('oa4mp_oidc_client_id', $token->isNew());

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderTab(entity: $token, editable: true);
    }

    $this->logPostedRowId(storedId: $stored instanceof EntityInterface ? (int)$stored->get('id') : null);

    $token = $this->patchSettings(entity: $token, fields: ['token_lifetime'], secrets: []);

    if ($token->hasErrors()) {
      $this->flashErrors($token);

      return $this->renderTab(entity: $token, editable: true);
    }

    $edited = clone $client;
    $edited->set('oa4mp_refresh_token', $token);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->save($token, ['atomic' => false]),
      success: 'result.Oa4mpRefreshTokens.saved',
      repair: 'error.Oa4mpRefreshTokens.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $token, editable: true)
    );
  }
}
