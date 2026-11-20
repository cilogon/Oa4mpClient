<?php
/**
 * COmanage Registry Oa4mpClient Plugin Admin Clients Fields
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

// The Admin client's display name is its Server's description, edited on
// the Servers tab. The management group is set on the delegate page.

$qdlClaimSource = [];

if (!empty($vv_qdl_claim_default)) {
  $qdlClaimSource['default'] = $vv_qdl_claim_default;
}

$fields = [
  'mail' => [
    'required' => true,
  ],
  'serverurl',
  'issuer',
  'admin_identifier',
  // Write-only: the stored secret is never sent to the browser, and a secret
  // left blank keeps the stored one.
  'secret' => [
    'type' => 'password',
    'value' => '',
    'required' => empty($vv_obj->getOriginal('secret')),
  ],
  'qdl_claim_source' => $qdlClaimSource,
];

$alerts = [
  [
    'type' => 'information',
    'message' => $vv_obj->isConfigured()
      ? __d('oa4mp_client', 'information.Oa4mpAdminClients.configured')
      : __d('oa4mp_client', 'information.Oa4mpAdminClients.not_configured'),
  ],
];

$topLinks = [
  [
    'icon' => 'group',
    'order' => 'Default',
    'label' => __d('oa4mp_client', 'operation.Oa4mpAdminClients.delegate'),
    'link' => [
      'action' => 'delegate',
      $vv_obj->id,
    ],
    'class' => '',
  ],
];

$subnav = [
  'tabs' => [
    'Servers',
    'Oa4mpClient.Oa4mpAdminClients',
    'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
    'Oa4mpClient.Oa4mpNamedConfigs',
  ],
  'action' => [
    'Servers' => ['edit'],
    'Oa4mpClient.Oa4mpAdminClients' => ['edit'],
    'Oa4mpClient.Oa4mpDefaultDynamoConfigs' => ['index'],
    'Oa4mpClient.Oa4mpNamedConfigs' => ['index'],
  ],
];
