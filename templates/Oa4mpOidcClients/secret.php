<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Created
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

// The page that follows the creation of an OIDC client. It shows the client
// ID and, for a confidential client, the client secret the OA4MP server
// issued. The secret is in this response only: it is not stored, logged or
// shown again, so the page says to record it now. The copy buttons use the
// plugin's own script.

$editUrl = $this->Url->build([
  'plugin' => 'Oa4mpClient',
  'controller' => 'Oa4mpOidcClients',
  'action' => 'edit',
  (int)$vv_new_client->get('id'),
]);
?>

<div class="page-title-container">
  <div class="page-title">
    <h1><?= __d('oa4mp_client', 'information.Oa4mpOidcClients.created.title') ?></h1>
  </div>
</div>

<?= $this->element('flash', [
  'vv_alerts' => [
    [
      'type' => empty($vv_client_secret) ? 'information' : 'warning',
      'message' => empty($vv_client_secret)
        ? __d('oa4mp_client', 'information.Oa4mpOidcClients.created.public')
        : __d('oa4mp_client', 'information.Oa4mpOidcClients.created.secret'),
    ],
  ],
]) ?>

<ul id="secret_Oa4mpOidcClients" class="fields form-list">
  <li>
    <div class="field">
      <div class="field-name">
        <div class="field-title">
          <label for="oa4mp-client-identifier"><?= __d('oa4mp_client', 'field.Oa4mpOidcClients.oa4mp_identifier') ?></label>
        </div>
      </div>
      <div class="field-info">
        <input type="text" id="oa4mp-client-identifier" readonly="readonly" value="<?= h($vv_client_identifier) ?>">
        <button type="button" class="btn btn-primary oa4mp-copy" data-oa4mp-copy="oa4mp-client-identifier"
          data-oa4mp-copied="<?= h(__d('oa4mp_client', 'operation.copied')) ?>"><?= __d('oa4mp_client', 'operation.copy') ?></button>
      </div>
    </div>
  </li>
  <?php if (!empty($vv_client_secret)) : ?>
  <li>
    <div class="field">
      <div class="field-name">
        <div class="field-title">
          <label for="oa4mp-client-secret"><?= __d('oa4mp_client', 'field.Oa4mpOidcClients.secret') ?></label>
        </div>
      </div>
      <div class="field-info">
        <input type="text" id="oa4mp-client-secret" readonly="readonly" autocomplete="off" value="<?= h($vv_client_secret) ?>">
        <button type="button" class="btn btn-primary oa4mp-copy" data-oa4mp-copy="oa4mp-client-secret"
          data-oa4mp-copied="<?= h(__d('oa4mp_client', 'operation.copied')) ?>"><?= __d('oa4mp_client', 'operation.copy') ?></button>
      </div>
    </div>
  </li>
  <?php endif; ?>
  <li class="fields-submit">
    <div class="field">
      <div class="field-name"></div>
      <div class="field-info">
        <a href="<?= h($editUrl) ?>" class="btn btn-primary" id="oa4mp-client-continue"><?= __d('oa4mp_client', 'operation.continue') ?></a>
      </div>
    </div>
  </li>
</ul>

<?= $this->Html->script('Oa4mpClient.oa4mp-client', ['nonce' => $vv_js_nonce]) ?>
