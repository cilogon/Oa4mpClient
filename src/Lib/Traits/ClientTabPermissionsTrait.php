<?php
/**
 * COmanage Registry Oa4mpClient Plugin Client Tab Permissions Trait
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

namespace Oa4mpClient\Lib\Traits;

use App\Controller\Component\RegistryAuthComponent;
use Cake\Http\ServerRequest;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * Permissions for a table edited on one tab of an OIDC client: scopes,
 * access and refresh token settings, authorization settings and the Editor
 * group.
 *
 * Each such tab is one page, its table's index, which shows the client's
 * settings and saves them. Whoever may manage the client may use it, as in
 * release 7.0.0; the role resolver answers. Registry's standard add, edit,
 * view and delete pages save every posted column, so they are refused: every
 * write goes through the tab's own action. The REST API gets no permissions
 * at all.
 *
 * The table using this trait uses Registry's PermissionsTrait.
 */
trait ClientTabPermissionsTrait
{
  /**
   * Give the table the permissions of an OIDC client tab.
   *
   * @param array<int, string> $tableActions Further actions of the tab's
   *        page, allowed to whoever may use the tab
   * @return void
   */
  protected function setClientTabPermissions(array $tableActions = []): void
  {
    $this->setPermissions(function (
      ServerRequest $request,
      RegistryAuthComponent $auth,
      ?int $id,
      string $context
    ) use ($tableActions): array {
      if ($context !== 'ui') {
        return ['entity' => [], 'table' => []];
      }

      // Only a request for this table names its client in the primary link.
      try {
        $link = $auth->getController()->getPrimaryLink(true);
      } catch (\RuntimeException) {
        $link = new \stdClass();
      }

      $clientId = ($link->attr ?? null) === 'oa4mp_oidc_client_id' && !empty($link->value)
        ? (int)$link->value
        : null;

      $mayManage = $clientId !== null
        && (new RoleResolver(auth: $auth))->allows(
          subject: RoleResolver::OIDC_CLIENT,
          action: 'manage',
          id: $clientId
        );

      return [
        'entity' => [
          'delete' => false,
          'edit' => false,
          'view' => false,
        ],
        'table' => [
          'add' => false,
          'index' => $mayManage,
        ] + array_fill_keys($tableActions, $mayManage),
      ];
    });
  }
}
