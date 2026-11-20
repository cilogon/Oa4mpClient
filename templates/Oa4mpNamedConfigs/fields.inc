<?php
/**
 * COmanage Registry Oa4mpClient Plugin Named Configurations Fields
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

// The scopes are not columns: the standard scopes are chosen from a list,
// openid always among them, and any others are entered one per line, as on
// the 7.0.0 page. The controller sets both from the stored scope rows.

$fields = [
  'config_name' => [
    'required' => true,
  ],
  'description',
  'config' => [
    'required' => true,
  ],
  'scopes' => [
    'fieldType' => 'select',
    'fieldSelectOptions' => $vv_standard_scopes,
    'fieldOptions' => [
      'multiple' => true,
      'empty' => false,
      'required' => false,
    ],
  ],
  'additional_scopes' => [
    'fieldType' => 'text',
    'fieldOptions' => [
      'required' => false,
    ],
  ],
];

if ($vv_action === 'edit') {
  $alerts = [
    [
      'type' => 'information',
      'message' => __d('oa4mp_client', 'information.Oa4mpNamedConfigs.no_auto_update'),
    ],
  ];
}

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
