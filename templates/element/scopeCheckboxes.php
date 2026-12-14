<?php
/**
 * COmanage Registry Oa4mpClient Plugin Scope Checkboxes Element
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

// One checkbox per offered scope, as on the 7.0.0 Scopes tab
// (cilogon/Oa4mpClient#100). Registry's
// FieldHelper turns a multiple select into a list box and cannot draw
// checkboxes, so the Scopes fields.inc renders this element instead. The
// form posts the chosen scopes as scopes[], as the list box did. openid is
// always checked and cannot be cleared; the controller keeps it whether or
// not it is posted. When the page is read-only every checkbox is disabled.
//
// View vars
// $vv_obj           The form's entity; its scopes field holds the chosen scopes
// $vv_scope_options The offered scopes, keyed by value
// $vv_is_editable   Whether the page may be saved

$editable = !empty($vv_is_editable);

?>
<div class="field">
  <div class="field-name">
    <div class="field-title">
      <?= $this->Form->label('scopes', __d('oa4mp_client', 'field.Oa4mpOidcClientScopes.scopes')) ?>
    </div>
    <div class="field-desc">
      <?= h(__d('oa4mp_client', 'field.Oa4mpOidcClientScopes.scopes.desc')) ?>
    </div>
  </div>
  <div class="field-info">
    <?= $this->Form->select(
      'scopes',
      $vv_scope_options,
      [
        'multiple' => 'checkbox',
        'value' => (array)$vv_obj->get('scopes'),
        'disabled' => $editable ? [\Oa4mpClient\Lib\Enum\ScopeEnum::OPENID] : true,
      ]
    ) ?>
  </div>
</div>
