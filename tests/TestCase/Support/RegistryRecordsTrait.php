<?php
/**
 * COmanage Registry Oa4mpClient Plugin Test Records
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

namespace Oa4mpClient\Test\TestCase\Support;

use App\Lib\Enum\GroupTypeEnum;
use App\Lib\Enum\StatusEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\EntityInterface;

/**
 * Builds COs, people, groups and plugin records in the test database, the
 * way RoleResolverTest does, for tests that drive pages.
 *
 * The test using this trait extends Cake's TestCase.
 */
trait RegistryRecordsTrait
{
  /**
   * Save a new record, setting every field directly.
   *
   * @param string               $alias Table alias
   * @param array<string, mixed> $data  Fields
   * @return EntityInterface
   */
  protected function create(string $alias, array $data): EntityInterface
  {
    $table = $this->getTableLocator()->get($alias);
    $entity = $table->newEntity([], ['validate' => false]);
    $entity->patch($data, ['guard' => false]);

    return $table->saveOrFail($entity);
  }

  /**
   * A new CO, set up by Registry with its admins group, and with its default
   * normalizations suspended (see RoleResolverTest::createCo()).
   *
   * @return int CO ID
   */
  protected function createCo(): int
  {
    $coId = $this->create(alias: 'Cos', data: [
      'name' => 'OA4MP pages ' . bin2hex(random_bytes(4)),
      'description' => 'Oa4mpClient page test',
      'status' => StatusEnum::Active,
    ])->id;

    $this->getTableLocator()->get('Normalizations')->updateAll(
      ['status' => SuspendableStatusEnum::Suspended],
      ['co_id' => $coId]
    );

    return $coId;
  }

  /**
   * The COmanage CO, which Registry's setup created.
   *
   * @return int CO ID
   */
  protected function comanageCoId(): int
  {
    return $this->getTableLocator()->get('Cos')->find('COmanageCO')->firstOrFail()->id;
  }

  /**
   * The admins group of a CO.
   *
   * @param int $coId CO ID
   * @return int      Group ID
   */
  protected function adminsGroupId(int $coId): int
  {
    return $this->getTableLocator()->get('Groups')->find('adminGroup', co_id: $coId)->firstOrFail()->id;
  }

  /**
   * A new standard group.
   *
   * @param int    $coId CO ID
   * @param string $name Group name
   * @return int         Group ID
   */
  protected function createGroup(int $coId, string $name): int
  {
    $groups = $this->getTableLocator()->get('Groups');
    $groups->setCurCoId($coId);

    return $this->create(alias: 'Groups', data: [
      'co_id' => $coId,
      'name' => $name . ' ' . bin2hex(random_bytes(3)),
      'group_type' => GroupTypeEnum::Standard,
      'open' => false,
      'status' => SuspendableStatusEnum::Active,
    ])->id;
  }

  /**
   * A new active person with a login identifier and memberships in the
   * given groups.
   *
   * @param int             $coId     CO ID
   * @param string          $login    Login identifier
   * @param array<int, int> $groupIds Groups to join
   * @return int                      Person ID
   */
  protected function createPerson(int $coId, string $login, array $groupIds = []): int
  {
    $cos = $this->getTableLocator()->get('Cos');
    $people = $cos->People;
    $noValidation = ['validate' => false, 'skipNormalization' => true];

    $people->Names->setCurCoId($coId);
    $people->Identifiers->setCurCoId($coId);
    $people->GroupMembers->setCurCoId($coId);

    $person = $people->newEntity(['co_id' => $coId, 'status' => StatusEnum::Active], $noValidation);
    $person->names = [$people->Names->newEntity([
      'type_id' => $cos->Types->getTypeId(coId: $coId, attribute: 'Names.type', value: 'official'),
      'given' => 'Page',
      'family' => $login,
      'primary_name' => true,
    ], $noValidation)];
    $person->identifiers = [$people->Identifiers->newEntity([
      'type_id' => $cos->Types->getTypeId(coId: $coId, attribute: 'Identifiers.type', value: 'network'),
      'identifier' => $login,
      'login' => true,
      'status' => SuspendableStatusEnum::Active,
    ], $noValidation)];
    $people->saveOrFail($person);

    foreach ($groupIds as $groupId) {
      $people->GroupMembers->saveOrFail($people->GroupMembers->newEntity(
        ['person_id' => $person->id, 'group_id' => $groupId],
        $noValidation
      ));
    }

    return $person->id;
  }

  /**
   * A new Server of the Admin client type in a CO, with its Admin client.
   *
   * @param int                  $coId     CO ID
   * @param array<string, mixed> $settings Admin client settings
   * @return EntityInterface               The Admin client
   */
  protected function createAdminClient(int $coId, array $settings = []): EntityInterface
  {
    $server = $this->create(alias: 'Servers', data: [
      'co_id' => $coId,
      'description' => 'Page test admin client ' . bin2hex(random_bytes(3)),
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => SuspendableStatusEnum::Active,
    ]);

    return $this->create(
      alias: 'Oa4mpClient.Oa4mpAdminClients',
      data: ['server_id' => $server->id] + $settings
    );
  }

  /**
   * A new OIDC client of an Admin client.
   *
   * @param int $adminClientId Admin client ID
   * @return int               OIDC client ID
   */
  protected function createClient(int $adminClientId): int
  {
    return $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'name' => 'Page test client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => false,
    ])->id;
  }

  /**
   * A unique login identifier.
   *
   * @param string $name Readable part
   * @return string
   */
  protected function login(string $name): string
  {
    return $name . '-' . bin2hex(random_bytes(4));
  }
}
