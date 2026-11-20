<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Clients Controller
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
use Cake\Utility\Hash;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Lib\Enum\ScopeEnum;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Oa4mpClient\Model\Table\Oa4mpOidcClientsTable;
use Throwable;

/**
 * The OIDC client pages: the index every role lands on, and add, edit and
 * delete. Ported from Oa4mpClientCoOidcClientsController in release 7.0.0.
 *
 * Every write is an explicit action. The client's id, Admin client and OA4MP
 * identifier come from the stored record, never from the form, and the form
 * may change only the fields it shows. Each write runs in the order
 * ServerWriteTrait describes: trim, validate locally, call OA4MP, save
 * locally.
 */
class Oa4mpOidcClientsController extends StandardPluginController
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
      'Oa4mpOidcClients.name' => 'asc',
    ],
  ];

  /**
   * Callback run prior to the request render: offer the configured Admin
   * clients on the add page, and title the pages.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $action = $this->request->getParam('action');

    if ($action === 'add' && $this->getCOID() !== null) {
      $this->set(
        'vv_admin_client_options',
        $this->Oa4mpOidcClients->Oa4mpAdminClients->configuredOptions(coId: $this->getCOID())
      );
    }

    $obj = $this->viewBuilder()->getVar('vv_obj');

    // The client's own tabs are titled after the client.
    if ($obj instanceof EntityInterface && !$obj->isNew()) {
      $this->set('vv_bc_parent_obj', $obj);
      $this->set('vv_bc_parent_displayfield', $this->Oa4mpOidcClients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->Oa4mpOidcClients->getPrimaryKey());
      // The tab bar leaves out the tabs a public client cannot use.
      $this->set('vv_tab_public_client', (bool)$obj->get('public_client'));
    }

    $response = parent::beforeRender($event);

    // Core titles pages from its own domain, which does not hold the
    // plugin's names.
    $titles = [
      'add' => __d('operation', 'add.a', [__d('oa4mp_client', 'controller.Oa4mpOidcClients', [1])]),
      'index' => __d('oa4mp_client', 'controller.Oa4mpOidcClients', [99]),
    ];

    if ($obj instanceof EntityInterface && !$obj->isNew()) {
      $titles['edit'] = __d('operation', 'edit.a', [$obj->get('name')]);
      $titles['view'] = __d('operation', 'view.a', [$obj->get('name')]);
    }

    if (isset($titles[$action])) {
      $this->set('vv_title', $titles[$action]);
    }

    return $response;
  }

  /**
   * List the CO's OIDC clients that the person viewing the page may open:
   * every client to an administrator, the clients a manager manages, and an
   * editor's own clients, as in release 7.0.0.
   *
   * @return Response|null
   */
  public function index(): ?Response
  {
    $table = $this->Oa4mpOidcClients;
    $coId = (int)$this->getCOID();
    $resolver = new RoleResolver(auth: $this->RegistryAuth);
    $ids = [];

    foreach ($table->clientIdsInCo(coId: $coId) as $id) {
      if ($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'view', coId: $coId, id: $id)) {
        $ids[] = $id;
      }
    }

    $table->setIndexClientIds(ids: $ids);

    parent::index();

    return null;
  }

  /**
   * Add an OIDC client under one of the CO's configured Admin clients.
   *
   * The new client starts with release 7.0.0's defaults: the openid scope
   * only, a copy of the Admin client's DynamoDB Default configuration, and,
   * for a confidential client, Require Active Status on. The whole client is
   * checked before the server is asked to create it. The client secret the
   * server issues is shown once, on the page this action renders, and is
   * never stored or logged.
   *
   * @return Response|null
   */
  public function add(): ?Response
  {
    $coId = (int)$this->getCOID();
    $adminClients = $this->Oa4mpOidcClients->Oa4mpAdminClients;
    $options = $adminClients->configuredOptions(coId: $coId);

    if (empty($options)) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.no_admin_client'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    $linkId = (int)($this->getPrimaryLink(true)->value ?? 0);

    // An Admin client named in the request must be one this page offers.
    if ($linkId !== 0 && !array_key_exists($linkId, $options)) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.bad_admin_id'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    $adminClientId = $linkId !== 0 ? $linkId : (int)array_key_first($options);

    if (!$this->request->is('post')) {
      $obj = $this->Oa4mpOidcClients->newEmptyEntity();
      $obj->set('oa4mp_admin_client_id', $adminClientId, ['guard' => false]);
      $obj->set('public_client', false);
      $this->setVirtualField(
        entity: $obj,
        field: 'mail',
        value: $this->defaultContactEmail(coId: $coId, adminClientId: $adminClientId)
      );

      return $this->renderForm($obj, 'add');
    }

    if ($linkId === 0) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.bad_admin_id'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    $posted = $this->request->getData();
    $this->logPostedId(posted: $posted, storedId: null);

    $adminClient = $adminClients->getForServer($adminClientId);
    $client = $this->newClient(adminClient: $adminClient, posted: $posted);

    // Nothing is sent to the server until the whole new client passes the
    // checks its save runs.
    if ($this->hasNewClientErrors(client: $client)) {
      $this->flashErrors($client, skip: array_keys(self::FORM_RECORDS));

      return $this->renderForm($client, 'add');
    }

    try {
      $created = $this->serverClient()->newClient(
        adminClient: EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true),
        data: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
        clientIndexAddress: $this->clientIndexAddress(coId: $coId)
      );
    } catch (Throwable $e) {
      // Building the request can fail before anything is sent, for example
      // on an unreadable cfg contract. The message carries no secret.
      $this->llog('error', 'Oa4mpClient: creating a new OIDC client failed: ' . get_class($e)
        . ': ' . $e->getMessage());
      $created = [];
    }

    if (empty($created['clientId'])) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.create_error'));

      return $this->renderForm($client, 'add');
    }

    $client->set('oa4mp_identifier', $created['clientId'], ['guard' => false]);

    if (!$this->saveNewClient(client: $client)) {
      // The input passed the checks above, so this is not a field error. The
      // server has already created the client, so the failure is reported,
      // not undone. The client ID, never the secret, is logged so the client
      // left on the server can be found and removed there. The form is not
      // shown again: another try would create another client on the server.
      $this->llog('error', 'Oa4mpClient: the OA4MP server created OIDC client ' . $created['clientId']
        . ' but it could not be saved by Registry, so it exists only on the server: '
        . json_encode(Hash::flatten($client->getErrors())));
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.add.save'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    $this->set('vv_new_client', $client);
    $this->set('vv_client_identifier', $created['clientId']);
    $this->set('vv_client_secret', $created['secret'] ?? null);
    $this->set('vv_obj', $client);
    $this->getPrimaryLink(true);

    return $this->render('secret');
  }

  /**
   * Delete an OIDC client: from the OA4MP server first, and from the
   * Registry only after the server answers that it deleted it, as in
   * release 7.0.0. As there, no Sync verification runs first, so a client
   * that drifted from the server can still be deleted.
   *
   * @param string $id OIDC client ID
   * @return Response|null
   */
  public function delete($id): ?Response
  {
    $this->request->allowMethod(['post', 'delete']);

    $table = $this->Oa4mpOidcClients;
    $client = $table->getForServer((int)$id);
    $adminClient = $table->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id'));
    $coId = (int)$adminClient->get('server')->get('co_id');

    $deleted = $this->serverClient()->deleteClient(
      adminClient: EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true),
      oidcClient: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
    );

    if (!$deleted) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.delete_error'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    try {
      $table->getConnection()->transactional(function () use ($table, $id): bool {
        $table->deleteOrFail($table->get((int)$id));

        return true;
      });
    } catch (Throwable $e) {
      $this->llog('error', 'Oa4mpClient: the OA4MP server deleted OIDC client ' . $client->get('oa4mp_identifier')
        . ' but Registry could not delete its record: ' . get_class($e) . ': ' . $e->getMessage());
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.delete.save'));

      return $this->redirectToClientIndex(coId: $coId);
    }

    $this->Flash->success(__d('result', 'deleted.a', [$client->get('name')]));

    return $this->redirectToClientIndex(coId: $coId);
  }

  /**
   * Edit an OIDC client's name, home URL and contact email address.
   *
   * The page is shown only while the stored client matches the server's
   * copy. A post is checked locally first; only then is the edited client
   * sent to the server, which checks its copy again, and only after the
   * server accepted is anything saved.
   *
   * @param string $id OIDC client ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    $table = $this->Oa4mpOidcClients;
    $client = $table->getForServer((int)$id);
    $adminClient = $table->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id'));

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      if ($redirect !== null) {
        return $redirect;
      }

      $this->setVirtualField(entity: $client, field: 'mail', value: $this->storedMail(client: $client));

      return $this->renderForm($client, 'edit');
    }

    $posted = $this->request->getData();
    $this->logPostedId(posted: $posted, storedId: (int)$client->get('id'));

    // The stored client as the server should hold it, taken before the form
    // changes anything.
    $curData = EntityAdapter::clientData(client: $client, adminClient: $adminClient);

    $client = $this->patchSettings(
      entity: $client,
      fields: Oa4mpOidcClientsTable::SETTINGS_FIELDS,
      secrets: []
    );
    $email = $this->patchedEmail(client: $client, posted: $posted);
    $this->setVirtualField(entity: $client, field: 'mail', value: $email->get('mail'));

    foreach ($email->getErrors() as $field => $errors) {
      $client->setError($field === 'mail' ? 'mail' : 'mail.' . $field, $errors);
    }

    if ($client->hasErrors()) {
      $this->flashErrors($client);

      return $this->renderForm($client, 'edit');
    }

    // The client's own DynamoDB configuration is a copy of the Admin
    // client's Default configuration, taken when the client was created.
    // Bring it forward so a credential rotated on the Admin client reaches
    // this client's cfg, as release 7.0.0 does.
    $dynamo = $this->refreshedDynamoConfig(client: $client, adminClient: $adminClient);

    $newData = $curData;
    $newData['Oa4mpClientCoOidcClient']['name'] = $client->get('name');
    $newData['Oa4mpClientCoOidcClient']['home_url'] = $client->get('home_url');
    $newData['Oa4mpClientCoEmailAddress'][0] = ($newData['Oa4mpClientCoEmailAddress'][0] ?? [])
      + ['mail' => null];
    $newData['Oa4mpClientCoEmailAddress'][0]['mail'] = $email->get('mail');

    if ($dynamo !== null) {
      foreach (EntityAdapter::dynamoSettingsMap() as $key => $field) {
        $newData['Oa4mpClientDynamoConfig'][$key] = $dynamo->get($field);
      }
    }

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
      return $this->renderForm($client, 'edit');
    }

    $client->set('proxy_limited', false);

    $saved = false;

    try {
      $saved = (bool)$table->getConnection()->transactional(
        function () use ($table, $client, $email, $dynamo): bool {
          if (!$table->save($client, ['atomic' => false, 'associated' => false])) {
            return false;
          }

          if ($email->isNew()) {
            $email->set('oa4mp_oidc_client_id', $client->get('id'), ['guard' => false]);
          }

          if (!$table->Oa4mpEmailAddresses->save($email, ['atomic' => false])) {
            return false;
          }

          return $dynamo === null || (bool)$table->Oa4mpDynamoConfigs->save($dynamo, ['atomic' => false]);
        }
      );
    } catch (Throwable $e) {
      $this->llog('error', 'Oa4mpClient: saving OIDC client ' . $client->get('oa4mp_identifier')
        . ' failed: ' . get_class($e) . ': ' . $e->getMessage());
    }

    if (!$saved) {
      // The server has already accepted the edit, so the two sides now
      // disagree. That is reported, not undone.
      $this->llog('error', 'Oa4mpClient: the OA4MP server accepted an edit of OIDC client '
        . $client->get('oa4mp_identifier') . ' but it could not be saved by Registry');
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpOidcClients.edit.save'));

      return $this->redirect(['action' => 'edit', (int)$client->get('id')]);
    }

    $this->Flash->success(__d('result', 'saved'));

    return $this->redirect(['action' => 'edit', (int)$client->get('id')]);
  }

  /**
   * Build a new client from the add form: only the settings the form shows
   * are taken from the post, and the Admin client is the one the request
   * resolved and this page offered. The new client gets release 7.0.0's
   * defaults. Each record is validated as it is built.
   *
   * @param EntityInterface      $adminClient The Admin client, loaded by getForServer()
   * @param array<string, mixed> $posted      The posted form
   * @return EntityInterface                  The new client, with its records
   */
  private function newClient(EntityInterface $adminClient, array $posted): EntityInterface
  {
    $table = $this->Oa4mpOidcClients;
    $data = [];

    foreach (Oa4mpOidcClientsTable::ADD_FIELDS as $field) {
      $value = $posted[$field] ?? '';
      $data[$field] = is_scalar($value) ? (string)$value : '';
    }

    $data['public_client'] = !empty($data['public_client']) ? '1' : '0';
    // Proxy certificates are never issued, as in release 7.0.0.
    $data['proxy_limited'] = '0';

    $client = $table->newEntity($data, [
      'accessibleFields' => array_fill_keys(array_merge(Oa4mpOidcClientsTable::ADD_FIELDS, ['proxy_limited']), true),
    ]);
    $client->set('oa4mp_admin_client_id', (int)$adminClient->get('id'), ['guard' => false]);

    $mail = is_scalar($posted['mail'] ?? null) ? (string)$posted['mail'] : '';
    $this->setVirtualField(entity: $client, field: 'mail', value: $mail);
    $client->set('oa4mp_email_addresses', [$table->Oa4mpEmailAddresses->newEntity(['mail' => $mail])]);

    // The only scope a new client has is openid. OA4MP does not require it,
    // but without it what OA4MP returns does not tell a public client apart.
    $client->set('oa4mp_scopes', [$table->Oa4mpScopes->newEntity(['scope' => ScopeEnum::OPENID])]);

    // The client's own DynamoDB configuration starts as a copy of the Admin
    // client's Default configuration. An Admin client without one gives an
    // empty copy, which fails its checks, as in release 7.0.0.
    $default = $adminClient->get('oa4mp_default_dynamo_config');
    $dynamo = [];

    if ($default instanceof EntityInterface) {
      foreach (EntityAdapter::dynamoSettingsMap() as $field) {
        $dynamo[$field] = $default->get($field);
      }
    }

    $client->set('oa4mp_dynamo_config', $table->Oa4mpDynamoConfigs->newEntity($dynamo));

    // A confidential client requires Active Status from creation. A public
    // client cannot carry a cfg, so it gets no authorization record.
    if (!$client->get('public_client')) {
      $client->set('oa4mp_authorization', $table->Oa4mpAuthorizations->newEntity(['require_active' => true]));
    }

    $lifetime = is_scalar($posted['refresh_token_lifetime'] ?? null)
      ? trim((string)$posted['refresh_token_lifetime'])
      : '';
    $this->setVirtualField(entity: $client, field: 'refresh_token_lifetime', value: $lifetime);

    if ($lifetime !== '') {
      $client->set(
        'oa4mp_refresh_token',
        $table->Oa4mpRefreshTokens->newEntity(['token_lifetime' => $lifetime])
      );
    }

    return $client;
  }

  /**
   * The records of a new client whose errors belong to a form field: their
   * errors are shown on that field, and flashed once.
   */
  private const FORM_RECORDS = [
    'oa4mp_email_addresses' => 'mail',
    'oa4mp_refresh_token' => 'refresh_token_lifetime',
  ];

  /**
   * Whether a new client or any record built with it failed its checks.
   * The errors of a record the form shows as one field are copied to that
   * field; those of the defaults stay on their records and are flashed from
   * there.
   *
   * @param EntityInterface $client The new client
   * @return bool
   */
  private function hasNewClientErrors(EntityInterface $client): bool
  {
    foreach (self::FORM_RECORDS as $property => $field) {
      $records = $client->get($property);

      foreach (is_array($records) ? $records : [$records] as $record) {
        if ($record instanceof EntityInterface) {
          foreach ($record->getErrors() as $errors) {
            $client->setError($field, $errors);
          }
        }
      }
    }

    return $client->hasErrors();
  }

  /**
   * Save a new client and its records in one transaction, after the server
   * created it.
   *
   * @param EntityInterface $client The new client, with its OA4MP identifier
   * @return bool                   Whether everything was saved
   */
  private function saveNewClient(EntityInterface $client): bool
  {
    $table = $this->Oa4mpOidcClients;

    try {
      return (bool)$table->save($client, [
        'associated' => [
          'Oa4mpEmailAddresses',
          'Oa4mpScopes',
          'Oa4mpDynamoConfigs',
          'Oa4mpAuthorizations',
          'Oa4mpRefreshTokens',
        ],
      ]);
    } catch (Throwable $e) {
      $this->llog('error', 'Oa4mpClient: saving a new OIDC client failed: ' . get_class($e) . ': ' . $e->getMessage());

      return false;
    }
  }

  /**
   * The client's contact email record with the posted address: its stored
   * first record, or a new one for this client when it has none. The
   * record's id and client link never come from the form.
   *
   * @param EntityInterface      $client The stored client
   * @param array<string, mixed> $posted The posted form
   * @return EntityInterface
   */
  private function patchedEmail(EntityInterface $client, array $posted): EntityInterface
  {
    $emails = $this->Oa4mpOidcClients->Oa4mpEmailAddresses;
    $stored = $client->get('oa4mp_email_addresses')[0] ?? null;
    $mail = is_scalar($posted['mail'] ?? null) ? (string)$posted['mail'] : '';

    if ($stored instanceof EntityInterface) {
      return $emails->patchEntity($emails->get($stored->get('id')), ['mail' => $mail], [
        'accessibleFields' => ['mail' => true],
      ]);
    }

    return $emails->newEntity(['mail' => $mail], ['accessibleFields' => ['mail' => true]]);
  }

  /**
   * The client's own DynamoDB configuration with the Admin client's Default
   * values, or null when there is nothing to bring forward: the client has
   * no configuration of its own, the Admin client has no Default
   * configuration, or the values already match. Ported from
   * refreshedFromAdminDefault() in release 7.0.0.
   *
   * @param EntityInterface $client      The stored client
   * @param EntityInterface $adminClient Its Admin client
   * @return EntityInterface|null        The patched configuration, not yet saved
   */
  private function refreshedDynamoConfig(EntityInterface $client, EntityInterface $adminClient): ?EntityInterface
  {
    $own = $client->get('oa4mp_dynamo_config');
    $default = $adminClient->get('oa4mp_default_dynamo_config');

    if (
      !$own instanceof EntityInterface
      || empty($own->get('aws_region'))
      || !$default instanceof EntityInterface
      || empty($default->get('aws_region'))
    ) {
      return null;
    }

    $values = [];
    $changed = false;

    foreach (EntityAdapter::dynamoSettingsMap() as $field) {
      $values[$field] = $default->get($field);

      if ($values[$field] !== $own->get($field)) {
        $changed = true;
      }
    }

    if (!$changed) {
      return null;
    }

    $configs = $this->Oa4mpOidcClients->Oa4mpDynamoConfigs;

    return $configs->patchEntity($configs->get($own->get('id')), $values, [
      'accessibleFields' => array_fill_keys(array_keys($values), true),
    ]);
  }

  /**
   * The stored contact email address of a client, or null.
   *
   * @param EntityInterface $client The stored client
   * @return string|null
   */
  private function storedMail(EntityInterface $client): ?string
  {
    $stored = $client->get('oa4mp_email_addresses')[0] ?? null;

    return $stored instanceof EntityInterface ? $stored->get('mail') : null;
  }

  /**
   * The contact email address the add form starts with, as release 7.0.0
   * chooses it: the address of the person adding the client in this CO,
   * official first; otherwise the first address of an administrator of the
   * CO; otherwise the Admin client's contact email address.
   *
   * @param int $coId          CO ID
   * @param int $adminClientId Admin client ID
   * @return string|null
   */
  private function defaultContactEmail(int $coId, int $adminClientId): ?string
  {
    $emails = $this->fetchTable('EmailAddresses');
    $personId = null;

    try {
      $personId = $this->RegistryAuth->getPersonID($coId);
    } catch (Throwable) {
      // No authenticated person in this CO.
    }

    if (!empty($personId)) {
      $official = $this->fetchTable('Types')->find()
        ->select(['id'])
        ->where(['co_id' => $coId, 'attribute' => 'EmailAddresses.type', 'value' => 'official'])
        ->all()
        ->extract('id')
        ->toList();

      $found = $emails->find()
        ->where(['person_id' => $personId])
        ->orderBy(['id' => 'ASC'])
        ->all()
        ->toList();

      foreach ($found as $email) {
        if (in_array($email->get('type_id'), $official, true)) {
          return $email->get('mail');
        }
      }

      if (!empty($found)) {
        return $found[0]->get('mail');
      }
    }

    $groups = $this->fetchTable('Groups');
    $adminGroup = $groups->find('adminGroup', co_id: $coId)->first();

    if ($adminGroup !== null) {
      $members = $groups->GroupMembers->find()
        ->where(['group_id' => $adminGroup->id])
        ->orderBy(['id' => 'ASC'])
        ->all();

      foreach ($members as $member) {
        if (!$groups->GroupMembers->isMember(groupId: (int)$adminGroup->id, personId: (int)$member->person_id)) {
          continue;
        }

        $email = $emails->find()
          ->where(['person_id' => $member->person_id])
          ->orderBy(['id' => 'ASC'])
          ->first();

        if ($email !== null) {
          return $email->get('mail');
        }
      }
    }

    $mail = $this->Oa4mpOidcClients->Oa4mpAdminClients->get($adminClientId)->get('mail');

    return empty($mail) ? null : $mail;
  }

  /**
   * Log a client id the form posted when it is not the stored one. The id is
   * never used.
   *
   * @param array<string, mixed> $posted   The posted form
   * @param int|null             $storedId The stored client's id, or null on add
   * @return void
   */
  private function logPostedId(array $posted, ?int $storedId): void
  {
    $postedId = $posted['id'] ?? null;

    if ($postedId === null || $postedId === '' || (string)$postedId === (string)$storedId) {
      return;
    }

    $shown = (is_string($postedId) && ctype_digit($postedId)) || is_int($postedId)
      ? (string)$postedId
      : '(not an id)';

    $this->llog('error', 'Oa4mpClient: an OIDC client ' . $this->request->getParam('action')
      . ($storedId === null ? '' : ' of client ' . $storedId)
      . ' posted client id ' . $shown . '; it was ignored');
  }

  /**
   * Set a form field that is not a column on an entity, so a form shown
   * again keeps it. It is never saved with the entity.
   *
   * @param EntityInterface $entity The entity
   * @param string          $field  The form field
   * @param mixed           $value  Its value
   * @return void
   */
  private function setVirtualField(EntityInterface $entity, string $field, mixed $value): void
  {
    $entity->set($field, $value, ['guard' => false]);
    $entity->setDirty($field, false);
  }
}
