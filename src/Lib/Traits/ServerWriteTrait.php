<?php
/**
 * COmanage Registry Oa4mpClient Plugin Server Write Trait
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

use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Routing\Router;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\Marshaller;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Oa4mpClient\Lib\Oa4mp\TransportSeam;
use Throwable;

/**
 * What the pages that write an OIDC client to the OA4MP server share.
 *
 * Every such write runs in the order release 7.0.0 settled on: trim,
 * validate locally, call OA4MP, save locally. Nothing is sent until the
 * input has passed the checks the local save runs, the server call happens
 * outside any database transaction, and a local save that fails after the
 * server accepted is reported with the text that says how to repair it,
 * never as success.
 *
 * Every page that edits a client, or shows a form that will, first checks
 * that the stored client still matches the server's copy (Sync
 * verification), as in 7.0.0. A check that could not run is reported as
 * such, never as a client changed outside the Registry.
 *
 * The controller using this trait extends Registry's StandardController.
 */
trait ServerWriteTrait
{
  /**
   * The client that makes the OA4MP server calls, logging to Registry's
   * debug log. Nothing it logs carries a secret.
   *
   * @return ServerClient
   */
  protected function serverClient(): ServerClient
  {
    $contract = CfgContract::shipped();
    $log = function (string $message): void {
      $this->llog('debug', 'Oa4mpClient: ' . $message);
    };
    $qdlDefault = getenv('COMANAGE_REGISTRY_OA4MP_QDL_CLAIM_DEFAULT');

    return new ServerClient(
      transport: TransportSeam::transport(),
      contract: $contract,
      log: $log,
      marshaller: new Marshaller(
        contract: $contract,
        log: $log,
        qdlClaimDefault: ($qdlDefault === false || $qdlDefault === '') ? null : $qdlDefault
      )
    );
  }

  /**
   * The address of a CO's OIDC client list, written into the comment the
   * server stores with each client.
   *
   * @param int $coId CO ID
   * @return string
   */
  protected function clientIndexAddress(int $coId): string
  {
    return Router::url([
      'plugin' => 'Oa4mpClient',
      'controller' => 'Oa4mpOidcClients',
      'action' => 'index',
      '?' => ['co_id' => $coId],
    ], true);
  }

  /**
   * The address of the Named configuration a client uses, or null.
   *
   * @param array<string, mixed> $data Client data, in the Registry 4 shape
   * @return string|null
   */
  protected function namedConfigAddress(array $data): ?string
  {
    $id = $data['Oa4mpClientCoOidcClient']['named_config_id'] ?? null;

    if (empty($id)) {
      return null;
    }

    return Router::url([
      'plugin' => 'Oa4mpClient',
      'controller' => 'Oa4mpNamedConfigs',
      'action' => 'view',
      (int)$id,
    ], true);
  }

  /**
   * A redirect to the CO's OIDC client list.
   *
   * @param int|null $coId CO ID
   * @return Response|null
   */
  protected function redirectToClientIndex(?int $coId): ?Response
  {
    return $this->redirect([
      'plugin' => 'Oa4mpClient',
      'controller' => 'Oa4mpOidcClients',
      'action' => 'index',
      '?' => ['co_id' => $coId],
    ]);
  }

  /**
   * Check that a stored client still matches the server's copy before a page
   * that edits it is shown. Settings the server holds that the plugin does
   * not model are stored when they changed, so they are sent back with the
   * next update.
   *
   * @param EntityInterface $client      The client, loaded by getForServer()
   * @param EntityInterface $adminClient Its Admin client, loaded by getForServer()
   * @return Response|null               A redirect to the client list when the
   *                                     client is out of sync or the check failed;
   *                                     null when the page may be shown
   */
  protected function requireInSync(EntityInterface $client, EntityInterface $adminClient): ?Response
  {
    $coId = $adminClient->get('server')->get('co_id');
    $verdict = $this->serverClient()->verifyClient(
      adminClient: EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true),
      curClient: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
    );

    if ($verdict->checkFailed()) {
      $this->llog('error', 'Oa4mpClient: the synchronization check for OIDC client '
        . ($client->get('oa4mp_identifier') ?? '?') . ' did not complete in '
        . $this->getName() . '::' . $this->getRequest()->getParam('action') . ': ' . $verdict->reason);
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.verify_failed'));

      return $this->redirectToClientIndex(coId: (int)$coId);
    }

    if (!$verdict->isInSync()) {
      $this->llog('error', 'Oa4mpClient: OIDC client ' . ($client->get('oa4mp_identifier') ?? '?')
        . ' is out of sync with the OA4MP server: ' . $verdict->reason);
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.bad_client'));

      return $this->redirectToClientIndex(coId: (int)$coId);
    }

    if ($verdict->serverExtra !== $client->get('oa4mp_server_extra')) {
      $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');
      $stored = $clients->get($client->get('id'));
      $stored->set('oa4mp_server_extra', $verdict->serverExtra, ['guard' => false]);
      $clients->saveOrFail($stored);
      $client->set('oa4mp_server_extra', $verdict->serverExtra, ['guard' => false]);
      $client->setDirty('oa4mp_server_extra', false);
    }

    return null;
  }

  /**
   * Send an edited client to the server, after it checks that its copy still
   * matches the stored one. A refusal is flashed with 7.0.0's text.
   *
   * @param EntityInterface      $client      The stored client, loaded by getForServer()
   * @param EntityInterface      $adminClient Its Admin client, loaded by getForServer()
   * @param array<string, mixed> $curData     The stored client, in the Registry 4 shape
   * @param array<string, mixed> $newData     The client as edited, in the Registry 4 shape
   * @return int                              ServerClient::EDIT_OK, EDIT_FAILED or EDIT_OUT_OF_SYNC
   */
  protected function editOnServer(
    EntityInterface $client,
    EntityInterface $adminClient,
    array $curData,
    array $newData
  ): int {
    $result = $this->serverClient()->editClient(
      adminClient: EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true),
      curData: $curData,
      data: $newData,
      clientIndexAddress: $this->clientIndexAddress(coId: (int)$adminClient->get('server')->get('co_id')),
      namedConfigAddress: $this->namedConfigAddress(data: $newData)
    );

    if ($result === ServerClient::EDIT_OUT_OF_SYNC) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.bad_client'));
    } elseif ($result !== ServerClient::EDIT_OK) {
      $this->llog('error', 'Oa4mpClient: the OA4MP server did not accept an edit of OIDC client '
        . ($client->get('oa4mp_identifier') ?? '?'));
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.edit_error'));
    }

    return $result;
  }

  /**
   * How the plugin names the Named configuration a client uses: its name, or
   * its id when it is no longer found, as in 7.0.0. The value is unescaped.
   *
   * @param EntityInterface $client The client, loaded by getForServer()
   * @return string
   */
  protected function namedConfigLabel(EntityInterface $client): string
  {
    $config = $client->get('oa4mp_named_config');

    if ($config instanceof EntityInterface && !empty($config->get('config_name'))) {
      return (string)$config->get('config_name');
    }

    return '#' . $client->get('oa4mp_named_config_id');
  }

  /**
   * Send an edited client to the server and, once it accepted, write the
   * records locally. A local write that fails after the server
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
   * @param callable|null        $next        Where to go after a successful save, or null for the client's records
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
   * A redirect to this controller's records of a client: a tab, or the
   * Callbacks.
   *
   * @param int $clientId OIDC client ID
   * @return Response|null
   */
  protected function redirectToTab(int $clientId): ?Response
  {
    return $this->redirect(['action' => 'index', '?' => ['oa4mp_oidc_client_id' => $clientId]]);
  }
}
