<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Clients Columns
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

// The CO's OIDC clients that the person viewing the page may open. The CO is
// not a primary link here, so the add link carries it explicitly.

$indexColumns = [
  'name' => [
    'type' => 'link',
    'label' => __d('oa4mp_client', 'field.Oa4mpOidcClients.name'),
  ],
  'oa4mp_identifier' => [
    'type' => 'echo',
    'label' => __d('oa4mp_client', 'field.Oa4mpOidcClients.oa4mp_identifier'),
  ],
  'oa4mp_admin_client_id' => [
    'type' => 'echo',
    'model' => 'oa4mp_admin_client',
    'submodel' => 'server',
    'field' => 'description',
    'label' => __d('oa4mp_client', 'field.Oa4mpOidcClients.oa4mp_admin_client_id'),
  ],
  'public_client' => [
    'type' => 'closure',
    'function' => fn($entity): string => $entity->get('public_client')
      ? __d('oa4mp_client', 'field.Oa4mpOidcClients.public_client.yes')
      : __d('oa4mp_client', 'field.Oa4mpOidcClients.public_client.no'),
    'label' => __d('oa4mp_client', 'field.Oa4mpOidcClients.public_client'),
  ],
];

$suppressAddLink = true;

if (!empty($vv_cur_co)) {
  $topLinks = [
    [
      'icon' => 'Add',
      'order' => 'Add',
      'label' => __d('operation', 'add.a', [__d('oa4mp_client', 'controller.Oa4mpOidcClients', [1])]),
      'link' => [
        'action' => 'add',
        '?' => ['co_id' => $vv_cur_co->id],
      ],
    ],
  ];
}
