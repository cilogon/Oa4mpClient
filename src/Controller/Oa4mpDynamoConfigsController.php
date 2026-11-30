<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Configurations Controller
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
use Oa4mpClient\Lib\Enum\AwsRegionEnum;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Model\Table\Oa4mpDynamoConfigsTable;

/**
 * The DynamoDB configuration tab of an OIDC client: give the client its own
 * DynamoDB configuration, used in its cfg in place of the Admin client's
 * Default configuration, or return it to the Default.
 *
 * Release 7.0.0 had no such page: every client held a copy of the Default
 * taken when it was created, which an edit of the client brought forward
 * from the Default. Such a copy still follows the Default here. A
 * configuration saved on this tab is the client's own, and nothing
 * overwrites it from the Default; returning to the Default deletes it, so
 * the client's cfg carries the Default again.
 *
 * The page never shows the Default's settings, and an AWS secret key is
 * write-only: a key left blank keeps the client's own stored key, never the
 * Default's. The row a save writes is the client's own, never one the form
 * names, so a client keeps one configuration row. Every write follows
 * ServerWriteTrait: trim, validate locally, call OA4MP, save locally.
 *
 * The configuration travels only in the cfg, which a public client cannot
 * carry, and a Named configuration takes its place, so for either the tab
 * is hidden and refused.
 */
class Oa4mpDynamoConfigsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * The write-only settings.
   */
  private const SECRETS = ['aws_secret_access_key'];

  /**
   * Show the client's DynamoDB configuration and save one of its own.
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

    $refused = $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $table = $this->Oa4mpDynamoConfigs;
    $stored = $client->get('oa4mp_dynamo_config');
    $own = $stored instanceof EntityInterface && !empty($stored->get('own_configuration'));

    $this->set('vv_aws_regions', AwsRegionEnum::ALL);
    $this->set('vv_own_configuration', $own);
    $this->set('vv_has_default', $adminClient->get('oa4mp_default_dynamo_config') instanceof EntityInterface);

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      // A copy of the Default is not shown: the page shows only what was
      // entered for this client.
      $shown = $own ? $table->get($stored->get('id')) : $table->newEmptyEntity();
      $shown->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);

      return $redirect ?? $this->renderTab(entity: $shown, editable: true);
    }

    $this->logPostedRowId(storedId: $stored instanceof EntityInterface ? (int)$stored->get('id') : null);

    // The client's row is updated in place, whether it is its own or a copy
    // of the Default, so the client never gains a second row.
    $config = $stored instanceof EntityInterface ? $table->get($stored->get('id')) : $table->newEmptyEntity();
    $config->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $config->setDirty('oa4mp_oidc_client_id', $config->isNew());
    $config = $this->patchSettings(
      entity: $config,
      fields: Oa4mpDynamoConfigsTable::SETTINGS_FIELDS,
      secrets: $own ? self::SECRETS : []
    );
    $config->set('own_configuration', true, ['guard' => false]);

    if ($config->hasErrors()) {
      $this->flashErrors($config);

      return $this->renderTab(entity: $config, editable: true);
    }

    $edited = clone $client;
    $edited->set('oa4mp_dynamo_config', $config);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->save($config, ['atomic' => false]),
      success: 'result.Oa4mpDynamoConfigs.saved',
      repair: 'error.Oa4mpDynamoConfigs.edit.save',
      form: fn(): ?Response => $this->renderTab(entity: $config, editable: true)
    );
  }

  /**
   * Return a client with its own DynamoDB configuration to the Admin
   * client's Default configuration: its own configuration is deleted, and
   * its cfg carries the Default again.
   *
   * @return Response|null
   */
  public function useDefault(): ?Response
  {
    $this->request->allowMethod(['post']);

    [$client, $adminClient] = $this->tabClient();

    $refused = $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $stored = $client->get('oa4mp_dynamo_config');

    if (!$stored instanceof EntityInterface || empty($stored->get('own_configuration'))) {
      $this->Flash->information(__d('oa4mp_client', 'information.Oa4mpDynamoConfigs.uses_default'));

      return $this->redirectToTab(clientId: (int)$client->get('id'));
    }

    if (!$adminClient->get('oa4mp_default_dynamo_config') instanceof EntityInterface) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpDynamoConfigs.no_default'));

      return $this->redirectToTab(clientId: (int)$client->get('id'));
    }

    $table = $this->Oa4mpDynamoConfigs;
    $config = $table->get($stored->get('id'));

    $edited = clone $client;
    $edited->set('oa4mp_dynamo_config', null);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$table->delete($config, ['atomic' => false]),
      success: 'result.Oa4mpDynamoConfigs.default',
      repair: 'error.Oa4mpDynamoConfigs.default.save',
      form: fn(): ?Response => $this->redirectToTab(clientId: (int)$client->get('id'))
    );
  }

  /**
   * Refuse a client the tab does not apply to: a public client, which
   * cannot carry a cfg, and one with a Named configuration applied, which
   * takes the place of its DynamoDB configuration. Nothing is sent or saved.
   *
   * @param EntityInterface $client The client
   * @return Response|null          A redirect when the client is refused, otherwise null
   */
  private function refuseClient(EntityInterface $client): ?Response
  {
    return $this->refusePublicClient(client: $client, message: 'error.Oa4mpDynamoConfigs.public_client')
      ?? $this->refuseWhileNamedConfigApplied(client: $client);
  }
}
