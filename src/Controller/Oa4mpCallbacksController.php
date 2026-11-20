<?php
/**
 * COmanage Registry Oa4mpClient Plugin Callbacks Controller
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
use Cake\Http\Response;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Throwable;

/**
 * The Callbacks tab of an OIDC client: list, add, edit and delete its
 * Callback URLs. Ported from Oa4mpClientCoCallbacksController in release
 * 7.0.0.
 *
 * A Callback's client is the one the stored Callback belongs to, or for the
 * list and add pages the client the request names; only the URL is taken
 * from the form. Every write follows ServerWriteTrait: trim, validate
 * locally, call OA4MP, save locally.
 */
class Oa4mpCallbacksController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * Pagination for the index.
   *
   * @var array<string, mixed>
   */
  protected array $paginate = [
    'order' => [
      'Oa4mpCallbacks.id' => 'asc',
    ],
  ];

  /**
   * Callback run prior to the request render: name the client in the
   * breadcrumbs and title the pages after it.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);
    $client = null;

    if (!empty($link->value)) {
      $clients = $this->Oa4mpCallbacks->Oa4mpOidcClients;
      $client = $clients->get((int)$link->value);

      $this->set('vv_bc_parent_obj', $client);
      $this->set('vv_bc_parent_displayfield', $clients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $clients->getPrimaryKey());
      // The tab bar leaves out the tabs a public client cannot use, and those
      // an applied Named configuration replaces.
      $this->set('vv_tab_public_client', (bool)$client->get('public_client'));
      $this->set('vv_tab_named_config_applied', !empty($client->get('oa4mp_named_config_id')));
    }

    $response = parent::beforeRender($event);

    if ($client !== null) {
      $titles = [
        'add' => __d('oa4mp_client', 'operation.Oa4mpCallbacks.add', [$client->get('name')]),
        'edit' => __d('oa4mp_client', 'operation.Oa4mpCallbacks.edit', [$client->get('name')]),
        'index' => __d('oa4mp_client', 'operation.Oa4mpCallbacks.index', [$client->get('name')]),
      ];

      if (isset($titles[$this->request->getParam('action')])) {
        $this->set('vv_title', $titles[$this->request->getParam('action')]);
      }
    }

    return $response;
  }

  /**
   * List a client's Callbacks, once the client is known to match the
   * server's copy.
   *
   * @return Response|null
   */
  public function index(): ?Response
  {
    [$client, $adminClient] = $this->linkedClient();

    $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

    if ($redirect !== null) {
      return $redirect;
    }

    parent::index();

    return null;
  }

  /**
   * Add a Callback to a client.
   *
   * @return Response|null
   */
  public function add(): ?Response
  {
    [$client, $adminClient] = $this->linkedClient();

    if (!$this->request->is('post')) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      if ($redirect !== null) {
        return $redirect;
      }

      $obj = $this->Oa4mpCallbacks->newEmptyEntity();
      $obj->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);

      return $this->renderForm($obj, 'add');
    }

    $callback = $this->Oa4mpCallbacks->newEmptyEntity();
    $callback->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $callback = $this->patchUrl(callback: $callback);

    if ($callback->hasErrors()) {
      $this->flashErrors($callback);

      return $this->renderForm($callback, 'add');
    }

    $curData = EntityAdapter::clientData(client: $client, adminClient: $adminClient);
    $newData = $curData;
    $newData['Oa4mpClientCoCallback'][] = [
      'client_id' => (int)$client->get('id'),
      'url' => $callback->get('url'),
    ];

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: $curData,
      newData: $newData,
      write: fn(): bool => (bool)$this->Oa4mpCallbacks->save($callback),
      success: 'result.Oa4mpCallbacks.added',
      repair: 'error.Oa4mpCallbacks.add.save',
      form: fn(): ?Response => $this->renderForm($callback, 'add')
    );
  }

  /**
   * Delete one of a client's Callbacks.
   *
   * @param string $id Callback ID
   * @return Response|null
   */
  public function delete($id): ?Response
  {
    $this->request->allowMethod(['post', 'delete']);

    [$callback, $client, $adminClient] = $this->storedCallback(id: (int)$id);

    $curData = EntityAdapter::clientData(client: $client, adminClient: $adminClient);
    $newData = $curData;
    $newData['Oa4mpClientCoCallback'] = array_values(array_filter(
      $curData['Oa4mpClientCoCallback'],
      fn(array $row): bool => (int)$row['id'] !== (int)$callback->get('id')
    ));

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: $curData,
      newData: $newData,
      write: fn(): bool => (bool)$this->Oa4mpCallbacks->delete($callback),
      success: 'result.Oa4mpCallbacks.deleted',
      repair: 'error.Oa4mpCallbacks.delete.save',
      form: fn(): ?Response => $this->redirectToCallbacks(clientId: (int)$client->get('id'))
    );
  }

  /**
   * Edit one of a client's Callbacks.
   *
   * @param string $id Callback ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    [$callback, $client, $adminClient] = $this->storedCallback(id: (int)$id);

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      if ($redirect !== null) {
        return $redirect;
      }

      return $this->renderForm($callback, 'edit');
    }

    $callback = $this->patchUrl(callback: $callback);

    if ($callback->hasErrors()) {
      $this->flashErrors($callback);

      return $this->renderForm($callback, 'edit');
    }

    $curData = EntityAdapter::clientData(client: $client, adminClient: $adminClient);
    $newData = $curData;

    foreach ($newData['Oa4mpClientCoCallback'] as $i => $row) {
      if ((int)$row['id'] === (int)$callback->get('id')) {
        $newData['Oa4mpClientCoCallback'][$i]['url'] = $callback->get('url');
      }
    }

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: $curData,
      newData: $newData,
      write: fn(): bool => (bool)$this->Oa4mpCallbacks->save($callback),
      success: 'result.Oa4mpCallbacks.updated',
      repair: 'error.Oa4mpCallbacks.edit.save',
      form: fn(): ?Response => $this->renderForm($callback, 'edit')
    );
  }

  /**
   * The client the request names, and its Admin client, both loaded for the
   * OA4MP server.
   *
   * @return array{0: EntityInterface, 1: EntityInterface}
   */
  private function linkedClient(): array
  {
    $clients = $this->Oa4mpCallbacks->Oa4mpOidcClients;
    $client = $clients->getForServer((int)$this->getPrimaryLink(true)->value);

    return [$client, $clients->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id'))];
  }

  /**
   * A stored Callback, the client it belongs to, and that client's Admin
   * client.
   *
   * @param int $id Callback ID
   * @return array{0: EntityInterface, 1: EntityInterface, 2: EntityInterface}
   */
  private function storedCallback(int $id): array
  {
    $callback = $this->Oa4mpCallbacks->get($id);
    $clients = $this->Oa4mpCallbacks->Oa4mpOidcClients;
    $client = $clients->getForServer((int)$callback->get('oa4mp_oidc_client_id'));

    return [
      $callback,
      $client,
      $clients->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id')),
    ];
  }

  /**
   * Copy the posted URL onto a Callback, trimmed, and check it, including
   * the rule that a client has each URL once, before anything is sent to
   * the server.
   *
   * @param EntityInterface $callback The Callback
   * @return EntityInterface          The patched Callback
   */
  private function patchUrl(EntityInterface $callback): EntityInterface
  {
    $callback = $this->patchSettings(entity: $callback, fields: ['url'], secrets: []);

    if (!$callback->hasErrors()) {
      $this->Oa4mpCallbacks->checkRules($callback, $callback->isNew() ? 'create' : 'update');
    }

    return $callback;
  }

  /**
   * Send an edited client to the server and, once it accepted, write the
   * Callback locally. A local write that fails after the server accepted is
   * reported with the text that says how to repair it, never as success.
   *
   * @param EntityInterface      $client      The client, loaded for the server
   * @param EntityInterface      $adminClient Its Admin client
   * @param array<string, mixed> $curData     The stored client, in the Registry 4 shape
   * @param array<string, mixed> $newData     The client as edited, in the Registry 4 shape
   * @param callable             $write       Writes the Callback locally
   * @param string               $success     The message on success
   * @param string               $repair      The message when the local write fails
   * @param callable             $form        Shows the page again when the server refused
   * @return Response|null
   */
  private function writeAfterServer(
    EntityInterface $client,
    EntityInterface $adminClient,
    array $curData,
    array $newData,
    callable $write,
    string $success,
    string $repair,
    callable $form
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
      $written = $write();
    } catch (Throwable $e) {
      $this->llog('error', 'Oa4mpClient: writing a Callback of OIDC client ' . $client->get('oa4mp_identifier')
        . ' failed: ' . get_class($e) . ': ' . $e->getMessage());
    }

    if (!$written) {
      $this->llog('error', 'Oa4mpClient: the OA4MP server accepted a Callback change for OIDC client '
        . $client->get('oa4mp_identifier') . ' but it could not be saved by Registry');
      $this->Flash->error(__d('oa4mp_client', $repair));
    } else {
      $this->Flash->success(__d('oa4mp_client', $success));
    }

    return $this->redirectToCallbacks(clientId: (int)$client->get('id'));
  }

  /**
   * A redirect to a client's Callbacks.
   *
   * @param int $clientId OIDC client ID
   * @return Response|null
   */
  private function redirectToCallbacks(int $clientId): ?Response
  {
    return $this->redirect(['action' => 'index', '?' => ['oa4mp_oidc_client_id' => $clientId]]);
  }
}
