<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Default Configurations Index Columns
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

// An Admin client has at most one Default configuration; this tab lists it,
// or offers to add it.

$indexColumns = [
  'table_name' => [
    'type' => 'link',
    'label' => __d('oa4mp_client', 'field.Oa4mpDefaultDynamoConfigs.table_name'),
  ],
  'aws_region' => [
    'type' => 'echo',
    'label' => __d('oa4mp_client', 'field.Oa4mpDefaultDynamoConfigs.aws_region'),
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
