<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Scopes Controller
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
use Oa4mpClient\Lib\Enum\ScopeEnum;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;

/**
 * The Scopes tab of an OIDC client. Ported from
 * Oa4mpClientCoScopesController::edit_scopes() in release 7.0.0.
 *
 * The page offers openid, which is always on, and profile, email and
 * org.cilogon.userinfo. A scope the page does not offer cannot be added
 * from it, and a stored scope it does not offer (a getcert scope, which
 * 7.0.0 no longer offered) is kept as it is. A public client may only use
 * the openid scope, so its page is read-only and a save is refused, as on
 * the 7.0.0 page. While a Named configuration is applied it supplies the
 * scopes, so the tab is hidden and refused, as in 7.0.0. Release 7.0.0
 * matched posted rows to stored ones by the ids the form carried; here the
 * stored rows are the client's own and only the chosen scopes are taken
 * from the form.
 */
class Oa4mpOidcClientScopesController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * The scopes the page offers, in the order it lists them.
   */
  public const OFFERED = [
    ScopeEnum::OPENID,
    ScopeEnum::PROFILE,
    ScopeEnum::EMAIL,
    ScopeEnum::ORG_CILOGON_USERINFO,
  ];

  /**
   * Show and save a client's scopes.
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

    $refused = $this->refuseWhileNamedConfigApplied(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $this->set('vv_scope_options', array_combine(self::OFFERED, self::OFFERED));

    $stored = $client->get('oa4mp_scopes') ?? [];
    $public = (bool)$client->get('public_client');
    $form = $this->Oa4mpOidcClientScopes->newEmptyEntity();
    $form->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $this->setScopes(entity: $form, scopes: array_map(fn(EntityInterface $s): string => $s->get('scope'), $stored));

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderTab(entity: $form, editable: !$public);
    }

    if ($public) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClientScopes.public_client'));

      return $this->redirectToTab(clientId: (int)$client->get('id'));
    }

    $chosen = $this->postedScopes();

    if ($chosen === null) {
      $form->setError('scopes', [__d('oa4mp_client', 'error.Oa4mpOidcClientScopes.offered')]);
      $this->flashErrors($form);

      return $this->renderTab(entity: $form, editable: true);
    }

    // The stored scopes the page does not offer are kept; of the ones it
    // offers, those not chosen are removed and those chosen and not stored
    // are added, after the ones kept.
    $table = $this->Oa4mpOidcClientScopes;
    $kept = [];
    $removed = [];

    foreach ($stored as $scope) {
      if (in_array($scope->get('scope'), self::OFFERED, true) && !in_array($scope->get('scope'), $chosen, true)) {
        $removed[] = $scope;
      } else {
        $kept[] = $scope;
      }
    }

    $have = array_map(fn(EntityInterface $s): string => $s->get('scope'), $kept);
    $added = [];

    foreach (array_diff($chosen, $have) as $scope) {
      $row = $table->newEntity(['scope' => $scope]);
      $row->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
      $added[] = $row;
    }

    $edited = clone $client;
    $edited->set('oa4mp_scopes', array_merge($kept, $added));

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: function () use ($table, $removed, $added): bool {
        foreach ($removed as $scope) {
          if (!$table->delete($table->get($scope->get('id')), ['atomic' => false])) {
            return false;
          }
        }

        foreach ($added as $scope) {
          if (!$table->save($scope, ['atomic' => false])) {
            return false;
          }
        }

        return true;
      },
      success: 'result.Oa4mpOidcClientScopes.saved',
      repair: 'error.Oa4mpOidcClientScopes.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $form, editable: true),
      // A client with no Callback yet is taken to add one, as in 7.0.0.
      next: empty($client->get('oa4mp_callbacks'))
        ? fn(): ?Response => $this->redirect([
          'controller' => 'Oa4mpCallbacks',
          'action' => 'add',
          '?' => ['oa4mp_oidc_client_id' => (int)$client->get('id')],
        ])
        : null
    );
  }

  /**
   * The scopes the form chose: openid and each offered scope chosen, in the
   * order the page lists them, or null when the form named a scope the page
   * does not offer.
   *
   * @return array<int, string>|null
   */
  private function postedScopes(): ?array
  {
    $posted = $this->request->getData('scopes');

    if ($posted === null || $posted === '') {
      $posted = [];
    }

    if (!is_array($posted)) {
      $posted = [$posted];
    }

    $posted = array_values(array_filter($posted, fn($s): bool => $s !== ''));

    foreach ($posted as $scope) {
      if (!is_string($scope) || !in_array($scope, self::OFFERED, true)) {
        $this->llog('error', 'Oa4mpClient: a post to the Scopes of OIDC client '
          . (int)$this->getPrimaryLink(true)->value . ' named a scope the page did not offer');

        return null;
      }
    }

    return array_values(array_filter(
      self::OFFERED,
      fn(string $scope): bool => $scope === ScopeEnum::OPENID || in_array($scope, $posted, true)
    ));
  }

  /**
   * Set the form's scopes field, the offered scopes among those given. It is
   * not a column and is never saved with the entity.
   *
   * @param EntityInterface    $entity The form's entity
   * @param array<int, string> $scopes The scopes
   * @return void
   */
  private function setScopes(EntityInterface $entity, array $scopes): void
  {
    $entity->set('scopes', array_values(array_intersect(self::OFFERED, $scopes)), ['guard' => false]);
    $entity->setDirty('scopes', false);
  }
}
