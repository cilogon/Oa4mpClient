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
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Throwable;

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

    if ($client !== null) {
      $this->set('vv_title', __d('oa4mp_client', 'operation.' . $this->getName() . '.index', [$client->get('name')]));
    }

    return $response;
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

    $config = $client->get('oa4mp_named_config');
    $label = $config instanceof EntityInterface && !empty($config->get('config_name'))
      ? (string)$config->get('config_name')
      : '#' . $client->get('oa4mp_named_config_id');

    $this->Flash->error(__d('oa4mp_client', 'error.tab.namedConfig', [$label]));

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

  /**
   * Send an edited client to the server and, once it accepted, write the
   * tab's records locally. A local write that fails after the server
   * accepted is reported with the text that says how to repair it, never as
   * success.
   *
   * @param EntityInterface      $client      The client, loaded for the server
   * @param EntityInterface      $adminClient Its Admin client
   * @param array<string, mixed> $curData     The stored client, in the Registry 4 shape
   * @param array<string, mixed> $newData     The client as edited, in the Registry 4 shape
   * @param callable             $write       Writes the records locally; returns whether it did
   * @param string               $success     The message on success
   * @param string               $repair      The message when the local write fails
   * @param callable             $form        Shows the page again when the server refused
   * @param callable|null        $next        Where to go after a successful save, or null for the tab
   * @return Response|null
   */
  protected function writeAfterServer(
    EntityInterface $client,
    EntityInterface $adminClient,
    array $curData,
    array $newData,
    callable $write,
    string $success,
    string $repair,
    callable $form,
    ?callable $next = null
  ): ?Response {
    $result = $this->editOnServer(
      client: $client,
      adminClient: $adminClient,
      curData: $curData,
      newData: $newData
    );

    if ($result === ServerClient::EDIT_OUT_OF_SYNC) {
      return $this->redirectToClientIndex(coId: (int)$adminClient->get('server')->get('co_id'));
    }

    if ($result !== ServerClient::EDIT_OK) {
      return $form();
    }

    $written = false;

    try {
      $written = (bool)$this->getCurrentTable()->getConnection()->transactional(fn(): bool => (bool)$write());
    } catch (Throwable $e) {
      $this->llog('error', 'Oa4mpClient: writing ' . $this->getName() . ' of OIDC client '
        . $client->get('oa4mp_identifier') . ' failed: ' . get_class($e) . ': ' . $e->getMessage());
    }

    if (!$written) {
      $this->llog('error', 'Oa4mpClient: the OA4MP server accepted a ' . $this->getName() . ' change for OIDC client '
        . $client->get('oa4mp_identifier') . ' but it could not be saved by Registry');
      $this->Flash->error(__d('oa4mp_client', $repair));

      return $this->redirectToTab(clientId: (int)$client->get('id'));
    }

    $this->Flash->success(__d('oa4mp_client', $success));

    return $next !== null ? $next() : $this->redirectToTab(clientId: (int)$client->get('id'));
  }

  /**
   * A redirect to this tab of a client.
   *
   * @param int $clientId OIDC client ID
   * @return Response|null
   */
  protected function redirectToTab(int $clientId): ?Response
  {
    return $this->redirect(['action' => 'index', '?' => ['oa4mp_oidc_client_id' => $clientId]]);
  }
}
