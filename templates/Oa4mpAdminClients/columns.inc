<?php
/**
 * COmanage Registry Oa4mpClient Plugin Admin Clients Index Columns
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

// The index lists the Admin clients of every CO, for the platform menu.

$indexColumns = [
  'server_id' => [
    'type' => 'link',
    'model' => 'server',
    'field' => 'description',
    'label' => __d('oa4mp_client', 'field.Oa4mpAdminClients.name'),
  ],
  'co' => [
    'type' => 'echo',
    'model' => 'server',
    'submodel' => 'co',
    'field' => 'name',
    'label' => __d('controller', 'Cos', [1]),
  ],
  'serverurl' => [
    'type' => 'echo',
    'label' => __d('oa4mp_client', 'field.Oa4mpAdminClients.serverurl'),
  ],
  'issuer' => [
    'type' => 'echo',
    'label' => __d('oa4mp_client', 'field.Oa4mpAdminClients.issuer'),
  ],
  'configured' => [
    'type' => 'closure',
    'function' => fn($entity): string => $entity->isConfigured()
      ? __d('oa4mp_client', 'field.Oa4mpAdminClients.configured.yes')
      : __d('oa4mp_client', 'field.Oa4mpAdminClients.configured.no'),
    'label' => __d('oa4mp_client', 'field.Oa4mpAdminClients.configured'),
  ],
];
