<?php
/**
 * COmanage Registry Oa4mpClient Plugin Authorizations Fields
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

// Who may log in to an OIDC client, and where a person who may not is sent.
// The group is one of the active groups of the client's CO. The client is
// never taken from the form.

$fields = [
  'authz_group_id' => [
    'fieldType' => 'select',
    'fieldSelectOptions' => $vv_groups,
    'empty' => __d('oa4mp_client', 'field.Oa4mpAuthorizations.authz_group_id.empty'),
    'required' => false,
  ],
  'authz_group_redirect_url' => [
    'required' => false,
  ],
  'require_active' => [
    'required' => false,
  ],
  'require_active_redirect_url' => [
    'required' => false,
  ],
  'no_record_redirect_url' => [
    'required' => false,
  ],
];

include __DIR__ . '/../Oa4mpOidcClients/tabs.inc';
