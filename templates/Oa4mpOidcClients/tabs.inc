<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Tabs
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

// The tab bar of an OIDC client, included by the fields.inc or columns.inc
// of every page that shows it. A public client cannot carry a cfg, so the
// Claims, Access Token, Authorization and DynamoDB configuration tabs, whose
// settings travel only in the cfg, are left out for it. While a Named
// configuration is applied it supplies the client's scopes, Claims, access
// token and authorization settings and takes the place of its DynamoDB
// configuration, so the Scopes, Claims, Access Token, Authorization and
// DynamoDB configuration tabs are left out, as in release 7.0.0. Their
// pages refuse such a client as well. An unset $vv_tab_public_client or
// $vv_tab_named_config_applied shows every tab.

$namedConfigApplied = !empty($vv_tab_named_config_applied);

$subnav = [
  'tabs' => [
    'Oa4mpClient.Oa4mpOidcClients',
  ],
  'action' => [
    'Oa4mpClient.Oa4mpOidcClients' => ['edit', 'view'],
  ],
];

if (!$namedConfigApplied) {
  $subnav['tabs'][] = 'Oa4mpClient.Oa4mpOidcClientScopes';
  $subnav['action']['Oa4mpClient.Oa4mpOidcClientScopes'] = ['index'];
}

$cfgTabs = empty($vv_tab_public_client) && !$namedConfigApplied;

$subnav['tabs'][] = 'Oa4mpClient.Oa4mpCallbacks';
$subnav['action']['Oa4mpClient.Oa4mpCallbacks'] = ['index'];

if ($cfgTabs) {
  $subnav['tabs'][] = 'Oa4mpClient.Oa4mpClaims';
  $subnav['action']['Oa4mpClient.Oa4mpClaims'] = ['index'];
}

$subnav['tabs'][] = 'Oa4mpClient.Oa4mpRefreshTokens';
$subnav['action']['Oa4mpClient.Oa4mpRefreshTokens'] = ['index'];

if ($cfgTabs) {
  $subnav['tabs'][] = 'Oa4mpClient.Oa4mpAccessTokens';
  $subnav['tabs'][] = 'Oa4mpClient.Oa4mpAuthorizations';
  $subnav['tabs'][] = 'Oa4mpClient.Oa4mpDynamoConfigs';
  $subnav['action']['Oa4mpClient.Oa4mpAccessTokens'] = ['index'];
  $subnav['action']['Oa4mpClient.Oa4mpAuthorizations'] = ['index'];
  $subnav['action']['Oa4mpClient.Oa4mpDynamoConfigs'] = ['index'];
}

$subnav['tabs'][] = 'Oa4mpClient.Oa4mpAccessControls';
$subnav['action']['Oa4mpClient.Oa4mpAccessControls'] = ['index'];
