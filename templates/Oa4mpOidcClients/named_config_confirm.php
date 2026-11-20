<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Named Configuration Confirmation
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

// Applying or removing a Named configuration deletes or resets the client's
// own settings, so nothing is sent until this page is confirmed, as in
// release 7.0.0. It uses core's confirmation markup (People's
// confirm_delete): a warning alert, then what the change deletes as a
// delete-info-list. Confirming posts the choice back to the Named
// configuration page, which checks it again; Cancel is only a link back, so
// it cannot change anything.

$pageUrl = [
  'plugin' => 'Oa4mpClient',
  'controller' => 'Oa4mpOidcClients',
  'action' => 'namedConfig',
  (int)$vv_obj->get('id'),
];
?>

<div class="page-title-container">
  <div class="page-title">
    <h1><?= h($vv_title) ?></h1>
  </div>
</div>

<?= $this->element('flash') ?>

<?= $this->element('notify/alert', [
  'type' => 'warning',
  'message' => h($vv_confirm_text),
]) ?>

<?php if (!empty($vv_confirm_items)) : ?>
<ul class="delete-info-list" id="oa4mp-named-config-deletes">
  <?php foreach ($vv_confirm_items as $item) : ?>
  <li>
    <em class="material-symbols-outlined" aria-hidden="true">info</em>
    <?= h($item) ?>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

<?= $this->Form->create(null, ['url' => $pageUrl, 'id' => 'oa4mp-named-config-confirm']) ?>
<?= $this->Form->hidden('selected_config_id', ['value' => $vv_selected_config_id]) ?>
<?= $this->Form->hidden('confirmed', ['value' => '1']) ?>

<ul class="fields form-list">
  <li class="fields-submit">
    <div class="field">
      <div class="field-name"></div>
      <div class="field-info">
        <?= $this->Form->submit(__d('oa4mp_client', 'operation.confirm')) ?>
        <a href="<?= h($this->Url->build($pageUrl)) ?>" class="btn btn-cancel" id="oa4mp-named-config-cancel">
          <?= __d('operation', 'cancel') ?>
        </a>
      </div>
    </div>
  </li>
</ul>

<?= $this->Form->end() ?>
