<?php
/**
 * COmanage Registry Oa4mpClient Plugin Role Resolver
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

namespace Oa4mpClient\Lib\Authz;

use App\Controller\Component\RegistryAuthComponent;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\Locator\LocatorAwareTrait;
use InvalidArgumentException;

/**
 * Says what the logged-in person may do to the plugin's records. Every
 * permission question the plugin asks, from a table's permission closure or
 * a menu item, is answered here, so a link and the page behind it cannot
 * disagree.
 *
 * Ported from three places in the Registry 4 edition at 7.0.0:
 * permissionSet() in Controller/Component/Oa4mpClientAuthzComponent.php for
 * OIDC clients and everything below them; isAuthorized() in
 * Controller/Oa4mpClientCoAdminClientsController.php for Admin clients and
 * delegation; and isAuthorized() in
 * Controller/Oa4mpClientCoNamedConfigsController.php for Named configuration
 * definitions. RULES below is those three, side by side, as one table of
 * action against role.
 *
 * The roles keep their 7.0.0 meaning:
 *
 * - Platform and CO administrators are core's answer, from Registry's own
 *   RegistryAuthComponent, so the plugin never disagrees with core about who
 *   is an administrator.
 * - A manager is a current member of the delegated management group of any
 *   Admin client in the CO, and so a manager for every Admin client in that
 *   CO, as in 7.0.0.
 * - An editor is a current member of one OIDC client's Editor group. Once a
 *   client has an Editor group, a manager who is not in it loses edit rights
 *   on that client, as in 7.0.0.
 *
 * Registry 5 has no group-membership role, so manager and editor are worked
 * out here. A person counts only while their Person record in the CO is
 * active (Active or Grace Period), and a membership counts only while it is
 * valid, nested memberships included: the memberships DynamoProvisioner
 * writes to DynamoDB for that person.
 *
 * When COMANAGE_REGISTRY_OA4MP_ADMIN_USERS holds a comma-separated list, only
 * the platform administrators whose login identifier is exactly one of its
 * entries may configure Admin clients, delegate them, and configure Named
 * configurations. The
 * comparison is strict, so "00" never matches "0" and no entry is trimmed or
 * case-folded. Unset or empty, any platform administrator may, as in 7.0.0.
 */
class RoleResolver
{
  use LocatorAwareTrait;

  /**
   * The environment variable that holds the Admin client allowlist.
   */
  public const ALLOWLIST_ENV = 'COMANAGE_REGISTRY_OA4MP_ADMIN_USERS';

  /**
   * Admin clients: their settings, the DynamoDB Default configuration, the
   * contact email address, and delegation to a management group.
   */
  public const ADMIN_CLIENT = 'adminClient';

  /**
   * Named configuration definitions, which belong to an Admin client.
   */
  public const NAMED_CONFIG = 'namedConfig';

  /**
   * OIDC clients and every setting below one. "manage" covers the settings
   * edited on a client's own tabs (Callbacks, scopes, tokens, authorization,
   * Editor group, Claims, DynamoDB configuration, email addresses and applying
   * a Named configuration).
   */
  public const OIDC_CLIENT = 'oidcClient';

  /**
   * The links the plugin offers Registry's menus. Each action is a
   * placement: "main" for the CO main menu, "configuration" for the CO
   * configuration page, and "platform" for the platform menu.
   */
  public const MENU = 'menu';

  /**
   * A platform administrator whom the allowlist, when set, names.
   */
  private const OA4MP_ADMIN = 'oa4mpAdmin';

  /**
   * A platform administrator, allowlist or not.
   */
  private const PLATFORM_ADMIN = 'platformAdmin';

  /**
   * An administrator of the CO.
   */
  private const CO_ADMIN = 'coAdmin';

  /**
   * An administrator of a CO that has an Admin client.
   */
  private const CO_ADMIN_WITH_ADMIN_CLIENT = 'coAdminWithAdminClient';

  /**
   * A member of the management group of any Admin client in the CO.
   */
  private const MANAGER = 'manager';

  /**
   * A manager, on an OIDC client that has no Editor group.
   */
  private const MANAGER_OF_CLIENT = 'managerOfClient';

  /**
   * A member of this OIDC client's Editor group.
   */
  private const EDITOR_OF_CLIENT = 'editorOfClient';

  /**
   * A member of the Editor group of any OIDC client in the CO.
   */
  private const EDITOR_OF_ANY_CLIENT = 'editorOfAnyClient';

  /**
   * Which roles may perform each action. An action on a record (it needs the
   * record's id) is listed in ENTITY_ACTIONS; the others act on a table.
   */
  private const RULES = [
    self::ADMIN_CLIENT => [
      'add' => [self::OA4MP_ADMIN],
      'delete' => [self::OA4MP_ADMIN],
      'edit' => [self::OA4MP_ADMIN],
      'index' => [self::OA4MP_ADMIN],
      'view' => [self::OA4MP_ADMIN],
      // CO administrators may delegate, as in 7.0.0. 7.0.0 checked delegation
      // before the allowlist, so any platform administrator could delegate;
      // here the allowlist covers delegation like every other Admin client
      // action.
      'delegate' => [self::OA4MP_ADMIN, self::CO_ADMIN],
    ],
    self::NAMED_CONFIG => [
      'add' => [self::OA4MP_ADMIN],
      'delete' => [self::OA4MP_ADMIN],
      'edit' => [self::OA4MP_ADMIN],
      'index' => [self::OA4MP_ADMIN],
      'view' => [self::OA4MP_ADMIN],
    ],
    self::OIDC_CLIENT => [
      'add' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER],
      'index' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER, self::EDITOR_OF_ANY_CLIENT],
      'delete' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER_OF_CLIENT, self::EDITOR_OF_CLIENT],
      'edit' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER_OF_CLIENT, self::EDITOR_OF_CLIENT],
      'manage' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER_OF_CLIENT, self::EDITOR_OF_CLIENT],
      'view' => [self::PLATFORM_ADMIN, self::CO_ADMIN, self::MANAGER_OF_CLIENT, self::EDITOR_OF_CLIENT],
    ],
    // Who sees each link, as cmPluginMenus() and menusFor() in
    // Model/Oa4mpClient.php decided in 7.0.0. Each audience is a subset of
    // those its page lets in, so a link never leads to a refusal.
    self::MENU => [
      // The OIDC clients index. Platform administrators get it in every CO;
      // a CO administrator only where the CO has an Admin client, and has the
      // configuration link everywhere.
      'main' => [self::PLATFORM_ADMIN, self::CO_ADMIN_WITH_ADMIN_CLIENT, self::MANAGER, self::EDITOR_OF_ANY_CLIENT],
      // The OIDC clients index, for those core shows the configuration page.
      'configuration' => [self::PLATFORM_ADMIN, self::CO_ADMIN],
      // The Admin client index. 7.0.0 showed it to every platform
      // administrator and refused the page to one the allowlist leaves out;
      // here the link follows the page.
      'platform' => [self::OA4MP_ADMIN],
    ],
  ];

  /**
   * The actions that act on one record.
   */
  private const ENTITY_ACTIONS = [
    self::ADMIN_CLIENT => ['delete', 'delegate', 'edit', 'view'],
    self::NAMED_CONFIG => ['delete', 'edit', 'view'],
    self::OIDC_CLIENT => ['delete', 'edit', 'manage', 'view'],
    self::MENU => [],
  ];

  /**
   * The table each subject's records are in.
   */
  private const TABLES = [
    self::ADMIN_CLIENT => 'Oa4mpClient.Oa4mpAdminClients',
    self::NAMED_CONFIG => 'Oa4mpClient.Oa4mpNamedConfigs',
    self::OIDC_CLIENT => 'Oa4mpClient.Oa4mpOidcClients',
  ];

  /**
   * The allowlist entries, or null when no allowlist is set.
   *
   * @var array<int, string>|null
   */
  private ?array $allowlist;

  /**
   * Answers already worked out, keyed by question.
   *
   * @var array<string, mixed>
   */
  private array $cache = [];

  /**
   * @param RegistryAuthComponent $auth      Registry's authorization component
   *                                         for the current request.
   * @param string|false|null     $allowlist The allowlist as the environment
   *                                         holds it: a comma-separated list,
   *                                         or false or '' for none. Null reads
   *                                         COMANAGE_REGISTRY_OA4MP_ADMIN_USERS.
   */
  public function __construct(
    private RegistryAuthComponent $auth,
    string|false|null $allowlist = null
  ) {
    $raw = $allowlist ?? getenv(self::ALLOWLIST_ENV);

    $this->allowlist = ($raw === false || $raw === '') ? null : explode(',', $raw);
  }

  /**
   * Whether the logged-in person may perform an action.
   *
   * An action on a record is judged in the record's own CO. When the caller
   * also names a CO, a record from any other CO is refused.
   *
   * @param string   $subject ADMIN_CLIENT, NAMED_CONFIG, OIDC_CLIENT or MENU
   * @param string   $action  An action RULES lists for the subject
   * @param int|null $coId    The CO of the request, if any
   * @param int|null $id      The record's id, for an action on a record
   * @return bool             true if the action is permitted
   * @throws InvalidArgumentException for a subject or action RULES does not list
   */
  public function allows(string $subject, string $action, ?int $coId = null, ?int $id = null): bool
  {
    if (!isset(self::RULES[$subject][$action])) {
      throw new InvalidArgumentException("Unknown permission $subject.$action");
    }

    // There are no plugin actions for anonymous requests or API users.
    if (!$this->auth->isAuthenticatedUser() || $this->auth->isApiUser()) {
      return false;
    }

    if (in_array($action, self::ENTITY_ACTIONS[$subject], true)) {
      if ($id === null) {
        return false;
      }

      $recordCoId = $this->recordCoId(subject: $subject, id: $id);

      if ($recordCoId === null || ($coId !== null && $coId !== $recordCoId)) {
        return false;
      }

      $coId = $recordCoId;
    }

    foreach (self::RULES[$subject][$action] as $role) {
      if ($this->hasRole(role: $role, coId: $coId, subject: $subject, id: $id)) {
        return true;
      }
    }

    return false;
  }

  /**
   * Whether the logged-in person holds a role.
   *
   * @param string   $role    One of the role constants
   * @param int|null $coId    CO ID
   * @param string   $subject The subject asked about
   * @param int|null $id      The record's id, if any
   * @return bool
   */
  private function hasRole(string $role, ?int $coId, string $subject, ?int $id): bool
  {
    switch ($role) {
      case self::OA4MP_ADMIN:
        return $this->auth->isPlatformAdmin() && $this->isOnAllowlist();
      case self::PLATFORM_ADMIN:
        return $this->auth->isPlatformAdmin();
      case self::CO_ADMIN:
        return $this->auth->isCoAdmin($coId);
      case self::CO_ADMIN_WITH_ADMIN_CLIENT:
        return $coId !== null && !empty($this->adminClientIds(coId: $coId)) && $this->auth->isCoAdmin($coId);
      case self::MANAGER:
        return $coId !== null && $this->isManager(coId: $coId);
      case self::MANAGER_OF_CLIENT:
        return $subject === self::OIDC_CLIENT
          && $id !== null
          && $this->editorGroupId(clientId: $id) === null
          && $this->isManager(coId: (int)$coId);
      case self::EDITOR_OF_CLIENT:
        if ($subject !== self::OIDC_CLIENT || $id === null) {
          return false;
        }
        $groupId = $this->editorGroupId(clientId: $id);

        return $groupId !== null && $this->isMember(coId: (int)$coId, groupId: $groupId);
      case self::EDITOR_OF_ANY_CLIENT:
        return $coId !== null && $this->isEditorOfAnyClient(coId: $coId);
    }

    return false;
  }

  /**
   * Whether the login identifier is on the allowlist, or no allowlist is set.
   *
   * @return bool
   */
  private function isOnAllowlist(): bool
  {
    if ($this->allowlist === null) {
      return true;
    }

    // Strict, so a username that only loosely equals an entry ("00" and "0")
    // never matches.
    return in_array($this->auth->getAuthenticatedUser(), $this->allowlist, true);
  }

  /**
   * The CO of a record, or null when it does not exist.
   *
   * @param string $subject The subject
   * @param int    $id      Record ID
   * @return int|null
   */
  private function recordCoId(string $subject, int $id): ?int
  {
    $key = "recordCo.$subject.$id";

    if (!array_key_exists($key, $this->cache)) {
      try {
        $coId = $this->fetchTable(self::TABLES[$subject])->findCoForRecord($id);
        $this->cache[$key] = $coId === null ? null : (int)$coId;
      } catch (RecordNotFoundException) {
        $this->cache[$key] = null;
      }
    }

    return $this->cache[$key];
  }

  /**
   * The id of the logged-in person in a CO, when that person is active.
   *
   * @param int $coId CO ID
   * @return int|null Person ID, or null for no active Person in the CO
   */
  private function activePersonId(int $coId): ?int
  {
    $key = "person.$coId";

    if (!array_key_exists($key, $this->cache)) {
      $this->cache[$key] = null;

      try {
        $personId = $this->fetchTable('Identifiers')->lookupPersonByLogin(
          coId: $coId,
          identifier: (string)$this->auth->getAuthenticatedUser()
        );

        if ($this->fetchTable('People')->get($personId)->isActive()) {
          $this->cache[$key] = $personId;
        }
      } catch (RecordNotFoundException) {
        // No Person in this CO has this login identifier.
      }
    }

    return $this->cache[$key];
  }

  /**
   * Whether the logged-in person is a current member of a group in a CO,
   * directly or through a nested group.
   *
   * @param int $coId    CO ID
   * @param int $groupId Group ID
   * @return bool
   */
  private function isMember(int $coId, int $groupId): bool
  {
    $personId = $this->activePersonId(coId: $coId);

    if ($personId === null) {
      return false;
    }

    $key = "member.$groupId";

    if (!array_key_exists($key, $this->cache)) {
      // Counts nested memberships, and only memberships within their
      // validity dates.
      $this->cache[$key] = $this->fetchTable('GroupMembers')->isMember(
        groupId: $groupId,
        personId: $personId
      );
    }

    return $this->cache[$key];
  }

  /**
   * The ids of the Admin clients in a CO.
   *
   * @param int $coId CO ID
   * @return array<int, int>
   */
  private function adminClientIds(int $coId): array
  {
    $key = "adminClients.$coId";

    if (!array_key_exists($key, $this->cache)) {
      $serverIds = $this->fetchTable('Servers')->find()
        ->select(['id'])
        ->where(['co_id' => $coId])
        ->all()
        ->extract('id')
        ->toList();

      $this->cache[$key] = empty($serverIds) ? [] : $this->fetchTable(self::TABLES[self::ADMIN_CLIENT])->find()
        ->select(['id'])
        ->where(['server_id IN' => $serverIds])
        ->all()
        ->extract('id')
        ->toList();
    }

    return $this->cache[$key];
  }

  /**
   * Whether the logged-in person is a manager in a CO: a member of the
   * management group of any Admin client there.
   *
   * @param int $coId CO ID
   * @return bool
   */
  private function isManager(int $coId): bool
  {
    $adminClientIds = $this->adminClientIds(coId: $coId);

    if (empty($adminClientIds) || $this->activePersonId(coId: $coId) === null) {
      return false;
    }

    $key = "manager.$coId";

    if (!array_key_exists($key, $this->cache)) {
      $groupIds = $this->fetchTable(self::TABLES[self::ADMIN_CLIENT])->find()
        ->select(['manage_group_id'])
        ->where(['id IN' => $adminClientIds, 'manage_group_id IS NOT' => null])
        ->all()
        ->extract('manage_group_id')
        ->toList();

      $this->cache[$key] = $this->isMemberOfAny(coId: $coId, groupIds: $groupIds);
    }

    return $this->cache[$key];
  }

  /**
   * The Editor group of an OIDC client, or null when it has none.
   *
   * @param int $clientId OIDC client ID
   * @return int|null
   */
  private function editorGroupId(int $clientId): ?int
  {
    $key = "editorGroup.$clientId";

    if (!array_key_exists($key, $this->cache)) {
      $control = $this->fetchTable('Oa4mpClient.Oa4mpAccessControls')->find()
        ->where(['oa4mp_oidc_client_id' => $clientId])
        ->first();

      $this->cache[$key] = empty($control->group_id) ? null : (int)$control->group_id;
    }

    return $this->cache[$key];
  }

  /**
   * Whether the logged-in person is in the Editor group of any OIDC client
   * in a CO.
   *
   * @param int $coId CO ID
   * @return bool
   */
  private function isEditorOfAnyClient(int $coId): bool
  {
    $adminClientIds = $this->adminClientIds(coId: $coId);

    if (empty($adminClientIds) || $this->activePersonId(coId: $coId) === null) {
      return false;
    }

    $key = "editorOfAny.$coId";

    if (!array_key_exists($key, $this->cache)) {
      $clientIds = $this->fetchTable(self::TABLES[self::OIDC_CLIENT])->find()
        ->select(['id'])
        ->where(['oa4mp_admin_client_id IN' => $adminClientIds])
        ->all()
        ->extract('id')
        ->toList();

      $groupIds = empty($clientIds) ? [] : $this->fetchTable('Oa4mpClient.Oa4mpAccessControls')->find()
        ->select(['group_id'])
        ->where(['oa4mp_oidc_client_id IN' => $clientIds, 'group_id IS NOT' => null])
        ->all()
        ->extract('group_id')
        ->toList();

      $this->cache[$key] = $this->isMemberOfAny(coId: $coId, groupIds: $groupIds);
    }

    return $this->cache[$key];
  }

  /**
   * Whether the logged-in person is a current member of any of some groups
   * in a CO.
   *
   * @param int               $coId     CO ID
   * @param array<int, mixed> $groupIds Group IDs, possibly repeated
   * @return bool
   */
  private function isMemberOfAny(int $coId, array $groupIds): bool
  {
    foreach (array_unique($groupIds) as $groupId) {
      if ($this->isMember(coId: $coId, groupId: (int)$groupId)) {
        return true;
      }
    }

    return false;
  }
}
