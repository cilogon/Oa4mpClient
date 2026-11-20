<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Default Configurations Fields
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

// The defaults of the 7.0.0 page are offered while a field is empty. The AWS
// secret key is write-only: the stored key is never sent to the browser, and
// a key left blank keeps the stored one.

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
    'required' => empty($vv_obj->getOriginal('aws_secret_access_key')),
  ],
  'partition_key' => [
    'default' => 'PartitionKey',
  ],
  'partition_key_template' => [
    'default' => 'identifier#oidcsub#%%CLAIM_VALUE%%',
  ],
  'partition_key_claim_name' => [
    'default' => 'sub',
  ],
  'sort_key',
  'sort_key_template',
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
