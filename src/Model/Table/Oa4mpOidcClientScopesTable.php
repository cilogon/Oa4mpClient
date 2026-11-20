<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Client Scopes Table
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

namespace Oa4mpClient\Model\Table;

/**
 * The scopes of an OIDC client, as its Scopes tab edits them: the rows of
 * oa4mp_scopes that belong to a client, with the same entity, validation and
 * rules as Oa4mpScopesTable.
 *
 * Oa4mpScopesTable has two primary links, a client and a Named
 * configuration. Registry 5.3.0's tab bar builds a tab's address from its
 * table's primary link, and for a table with more than one it keeps only a
 * link whose model the bar lists by its unqualified name, so a plugin table
 * with two links gets an address that names no client. This table offers the
 * client link alone, so the tab bar can address the Scopes tab.
 */
class Oa4mpOidcClientScopesTable extends Oa4mpScopesTable
{
  use \App\Lib\Traits\PermissionsTrait;
  use \Oa4mpClient\Lib\Traits\ClientTabPermissionsTrait;

  /**
   * Perform Cake Model initialization.
   *
   * @param array $config Configuration options passed to constructor
   */
  public function initialize(array $config): void
  {
    $this->setTable('oa4mp_scopes');
    $this->setEntityClass('Oa4mpClient.Oa4mpScope');

    parent::initialize($config);

    $this->setClientTabPermissions();
  }

  /**
   * The primary link the tab uses: the client. A row of this table always
   * belongs to a client.
   *
   * @return array<int, string>
   */
  public function getPrimaryLinks(): array
  {
    return ['oa4mp_oidc_client_id'];
  }
}
