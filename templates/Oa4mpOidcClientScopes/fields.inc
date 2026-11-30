<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Scopes Fields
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

// The scopes of an OIDC client. The scopes field is not a column: the
// controller sets it from the client's stored scopes. openid is always on.
// A public client's page is read-only.

$fields = [
  'scopes' => [
    'fieldType' => 'select',
    'fieldSelectOptions' => $vv_scope_options,
    'fieldOptions' => [
      'multiple' => true,
      'empty' => false,
      'required' => false,
    ],
  ],
];

if (!empty($vv_tab_public_client)) {
  $alerts = [
    [
      'type' => 'information',
      'message' => __d('oa4mp_client', 'information.Oa4mpOidcClientScopes.public_client'),
    ],
  ];
}

$suppress_submit = empty($vv_is_editable);

include __DIR__ . '/../Oa4mpOidcClients/tabs.inc';
