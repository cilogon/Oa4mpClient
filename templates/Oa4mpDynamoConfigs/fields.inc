<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Configurations Fields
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

// An OIDC client's own DynamoDB configuration, in place of its Admin
// client's Default configuration. The Default's settings are never shown
// here. The AWS secret key is write-only: the stored key is never sent to
// the browser, and a key left blank keeps the client's own stored key.

$fields = [
  'aws_region' => [
    'fieldType' => 'select',
    'fieldSelectOptions' => $vv_aws_regions,
  ],
  'table_name',
  'aws_access_key_identifier',
  'aws_secret_access_key' => [
    'type' => 'password',
    'value' => '',
    'required' => empty($vv_own_configuration),
  ],
  'partition_key',
  'partition_key_template',
  'partition_key_claim_name',
  'sort_key',
  'sort_key_template',
];

$alerts = [
  [
    'type' => 'information',
    'message' => empty($vv_own_configuration)
      ? __d('oa4mp_client', 'information.Oa4mpDynamoConfigs.uses_default')
      : __d('oa4mp_client', 'information.Oa4mpDynamoConfigs.own'),
  ],
];

if (!empty($vv_own_configuration) && !empty($vv_has_default)) {
  $topLinks = [
    [
      'icon' => 'undo',
      'order' => 'Default',
      'label' => __d('oa4mp_client', 'operation.Oa4mpDynamoConfigs.useDefault'),
      'link' => [
        'action' => 'useDefault',
      ],
      'class' => '',
      'confirm' => [
        'method' => 'post',
        'dg_title' => __d('oa4mp_client', 'operation.Oa4mpDynamoConfigs.useDefault'),
        'dg_body_txt' => __d('oa4mp_client', 'information.Oa4mpDynamoConfigs.useDefault.confirm'),
        'dg_confirm_btn' => __d('oa4mp_client', 'operation.Oa4mpDynamoConfigs.useDefault'),
      ],
    ],
  ];
}

include __DIR__ . '/../Oa4mpOidcClients/tabs.inc';
