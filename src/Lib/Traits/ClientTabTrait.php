<?php
/**
 * COmanage Registry Oa4mpClient Plugin Client Tab Trait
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

namespace Oa4mpClient\Lib\Traits;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * What the one-page tabs of an OIDC client share: scopes, access and refresh
 * token settings, authorization settings and the Editor group. Ported from
 * the manage() actions of release 7.0.0.
 *
 * Each tab is its table's index, addressed by the client it belongs to
 * (?oa4mp_oidc_client_id=). A GET checks that the client matches the
 * server's copy and shows the client's settings; a POST to the same address
 * saves them. The client is the one the request names and the permission
 * check authorized; the row a save writes is the client's own stored row,
 * never one the form names, and only the fields the page shows are taken
 * from the form. Every save follows ServerWriteTrait: trim, validate
 * locally, call OA4MP, save locally.
 *
 * The controller using this trait extends Registry's StandardPluginController
 * and uses ServerWriteTrait.
 */
trait ClientTabTrait
{
  /**
   * Callback run prior to the request render: name the client in the
   * breadcrumbs, tell the tab bar whether the client is public and whether
   * it uses a Named configuration, and title the page after the client.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);
    $client = null;

    if (($link->attr ?? null) === 'oa4mp_oidc_client_id' && !empty($link->value)) {
      $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');
      $client = $clients->get((int)$link->value);

      $this->set('vv_bc_parent_obj', $client);
      $this->set('vv_bc_parent_displayfield', $clients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $clients->getPrimaryKey());
      $this->set('vv_tab_public_client', (bool)$client->get('public_client'));
      $this->set('vv_tab_named_config_applied', !empty($client->get('oa4mp_named_config_id')));
    }

    $response = parent::beforeRender($event);

    $titleAction = $this->tabTitleAction(action: (string)$this->request->getParam('action'));

    if ($client !== null && $titleAction !== null) {
      $this->set(
        'vv_title',
        __d('oa4mp_client', 'operation.' . $this->getName() . '.' . $titleAction, [$client->get('name')])
      );
    }

    return $response;
  }

  /**
   * The action whose title names the page, or null to keep core's title.
   * A tab has one page, titled as its index whatever the action.
   *
   * @param string $action The requested action
   * @return string|null
   */
  protected function tabTitleAction(string $action): ?string
  {
    return 'index';
  }

  /**
   * The client the request names, and its Admin client, both loaded for the
   * OA4MP server.
   *
   * @return array{0: EntityInterface, 1: EntityInterface}
   * @throws NotFoundException When the request names no OIDC client
   */
  protected function tabClient(): array
  {
    $link = $this->getPrimaryLink(true);

    if (($link->attr ?? null) !== 'oa4mp_oidc_client_id' || empty($link->value)) {
      throw new NotFoundException(__d('oa4mp_client', 'error.tab.client'));
    }

    $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');
    $client = $clients->getForServer((int)$link->value);

    return [$client, $clients->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id'))];
  }

  /**
   * Refuse a post whose form names a different client than the address it
   * was posted to. The permission check authorized the client the form
   * names, so neither is changed: the post was not made from the page.
   *
   * @return Response|null A redirect when the post is refused, otherwise null
   */
  protected function refuseOtherClient(): ?Response
  {
    if (!$this->request->is(['post', 'put'])) {
      return null;
    }

    $addressed = $this->request->getQuery('oa4mp_oidc_client_id');
    $posted = $this->request->getData('oa4mp_oidc_client_id');

    if ($addressed === null || (is_scalar($posted) && (string)$posted === (string)$addressed)) {
      return null;
    }

    $this->llog('error', 'Oa4mpClient: a post to ' . $this->getName() . ' for OIDC client '
      . (is_scalar($addressed) ? substr((string)$addressed, 0, 32) : '?') . ' named client '
      . (is_scalar($posted) ? substr((string)$posted, 0, 32) : '?') . '; nothing was changed');
    $this->Flash->error(__d('oa4mp_client', 'error.tab.other_client'));

    return $this->redirectToClientIndex(coId: $this->getCOID());
  }

  /**
   * Refuse a tab that does not apply to a public client: OA4MP rejects a
   * custom configuration (cfg) on a public client, and the tab's settings
   * travel only in the cfg. Nothing is sent or saved; the person is sent to
   * the client's own page.
   *
   * @param EntityInterface $client  The client
   * @param string          $message The message that says why
   * @return Response|null           A redirect for a public client, otherwise null
   */
  protected function refusePublicClient(EntityInterface $client, string $message): ?Response
  {
    if (!$client->get('public_client')) {
      return null;
    }

    $this->Flash->error(__d('oa4mp_client', $message));

    return $this->redirect([
      'plugin' => 'Oa4mpClient',
      'controller' => 'Oa4mpOidcClients',
      'action' => 'edit',
      (int)$client->get('id'),
    ]);
  }

  /**
   * Refuse a tab whose settings a Named configuration supplies while one is
   * applied to the client: Scopes, Access Token and Authorization (and
   * Claims). Called on GET and POST alike, before anything is sent or
   * saved, as in release 7.0.0. A confidential client is sent to its Named
   * configuration page, where the Named configuration can be removed; a
   * public client cannot open that page, so it is sent to its own page.
   *
   * @param EntityInterface $client The client
   * @return Response|null          A redirect while a Named configuration is applied, otherwise null
   */
  protected function refuseWhileNamedConfigApplied(EntityInterface $client): ?Response
  {
    if (empty($client->get('oa4mp_named_config_id'))) {
      return null;
    }

    $this->Flash->error(__d('oa4mp_client', 'error.tab.namedConfig', [$this->namedConfigLabel(client: $client)]));

    return $this->redirect([
      'plugin' => 'Oa4mpClient',
      'controller' => 'Oa4mpOidcClients',
      'action' => $client->get('public_client') ? 'edit' : 'namedConfig',
      (int)$client->get('id'),
    ]);
  }

  /**
   * Render the tab: Registry's standard form for the client's settings.
   *
   * @param EntityInterface $entity   The settings record, stored or new
   * @param bool            $editable Whether the page may change them
   * @return Response|null
   */
  protected function renderTab(EntityInterface $entity, bool $editable): ?Response
  {
    // Registry's form posts a stored record as a PUT, and core finds the
    // primary link of a PUT from a record id in the address, which a tab's
    // address does not carry. The tab always saves the client's own row,
    // whatever the form says, so its form is drawn as a new record's, which
    // posts as a POST naming the client.
    if (!$entity->isNew()) {
      $entity = clone $entity;
      $entity->setNew(true);
    }

    $this->set('vv_obj', $entity);
    $this->set('vv_is_editable', $editable);
    $this->getPrimaryLink(true);
    $this->populateAutoViewVars($entity);

    return $this->render('/Standard/add-edit-view');
  }

  /**
   * Log a row id the form posted when it is not the client's stored row. The
   * id is never used.
   *
   * @param int|null $storedId The client's stored row, or null when it has none
   * @return void
   */
  protected function logPostedRowId(?int $storedId): void
  {
    $postedId = $this->request->getData('id');

    if ($postedId === null || $postedId === '' || (string)$postedId === (string)$storedId) {
      return;
    }

    $shown = (is_string($postedId) && ctype_digit($postedId)) || is_int($postedId)
      ? (string)$postedId
      : '(not an id)';

    $this->llog('error', 'Oa4mpClient: a post to ' . $this->getName() . ' named row ' . $shown
      . ' instead of the client\'s own row ' . ($storedId ?? '(none)') . '; it was ignored');
  }

  /**
   * The active groups of a CO, by id, as the Authorization and Editors pages
   * offer them in release 7.0.0.
   *
   * @param int $coId CO ID
   * @return array<int, string>
   */
  protected function activeGroups(int $coId): array
  {
    return $this->fetchTable('Groups')->find('list')
      ->where([
        'Groups.co_id' => $coId,
        'Groups.status' => SuspendableStatusEnum::Active,
      ])
      ->orderBy(['Groups.name' => 'ASC'])
      ->toArray();
  }

  /**
   * The group a form posted, when it is one the page offered or blank.
   *
   * @param string             $field   The form field
   * @param array<int, string> $offered The groups the page offered, by id
   * @return array{0: bool, 1: int|null} Whether the post may be saved, and the group or null
   */
  protected function postedGroup(string $field, array $offered): array
  {
    $posted = $this->request->getData($field);

    if ($posted === null || $posted === '') {
      return [true, null];
    }

    if (is_scalar($posted) && ctype_digit((string)$posted) && array_key_exists((int)$posted, $offered)) {
      return [true, (int)$posted];
    }

    $this->llog('error', 'Oa4mpClient: a post to ' . $this->getName() . ' named group '
      . (is_scalar($posted) ? substr((string)$posted, 0, 32) : gettype($posted))
      . ', which the page did not offer');

    return [false, null];
  }
}
