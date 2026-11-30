<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Named Configuration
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

// The choice of a confidential client's Named configuration: none, or one of
// its Admin client's, each with its description, as on the 7.0.0 page.
// Saving shows a confirmation first (named_config_confirm.php); the
// controller checks the choice again, whatever the form says.

include __DIR__ . '/tabs.inc';

$formUrl = [
  'plugin' => 'Oa4mpClient',
  'controller' => 'Oa4mpOidcClients',
  'action' => 'namedConfig',
  (int)$vv_obj->get('id'),
];

// One radio button per choice, all under one name. The label is the
// choice's title, beside it.
$radio = function (string $value) use ($vv_selected_config_id): string {
  return $this->Form->radio('selected_config_id', [$value => ''], [
    'value' => $vv_selected_config_id,
    'hiddenField' => false,
    'label' => false,
  ]);
};

$choices = [
  [
    'value' => 'none',
    'title' => __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.none'),
    'desc' => __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.none.desc'),
  ],
];

foreach ($vv_named_configs as $id => $config) {
  $choices[] = [
    'value' => (string)$id,
    'title' => (string)$config->get('config_name'),
    'desc' => empty($config->get('description'))
      ? __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.no_description')
      : (string)$config->get('description'),
  ];
}
?>

<?= $this->element('subnavigation/navBar', ['subNavAttributes' => $subnav]) ?>

<div class="page-title-container">
  <div class="page-title">
    <h2><?= h($vv_title) ?></h2>
  </div>
</div>

<?= $this->element('flash') ?>

<?= $this->Form->create(null, ['url' => $formUrl, 'id' => 'oa4mp-named-config']) ?>

<ul id="namedConfig_Oa4mpOidcClients" class="fields form-list">
  <?php foreach ($choices as $choice) : ?>
  <li>
    <div class="field">
      <div class="field-name">
        <div class="field-title">
          <label for="selected-config-id-<?= h($choice['value']) ?>"><?= h($choice['title']) ?></label>
        </div>
        <div class="field-desc"><?= h($choice['desc']) ?></div>
      </div>
      <div class="field-info">
        <?= $radio($choice['value']) ?>
      </div>
    </div>
  </li>
  <?php endforeach; ?>
  <?php if (empty($vv_named_configs)) : ?>
  <li>
    <div class="field">
      <div class="field-name">
        <div class="field-title"><?= __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.unavailable') ?></div>
        <div class="field-desc"><?= __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.unavailable.desc') ?></div>
      </div>
      <div class="field-info">
        <em><?= __d('oa4mp_client', 'field.Oa4mpOidcClients.namedConfig.contact_admin') ?></em>
      </div>
    </div>
  </li>
  <?php endif; ?>
  <li class="fields-submit">
    <div class="field">
      <div class="field-name"></div>
      <div class="field-info">
        <?= $this->Form->submit(__d('operation', 'save')) ?>
      </div>
    </div>
  </li>
</ul>

<?= $this->Form->end() ?>
