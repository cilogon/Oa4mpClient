<?php
/**
 * COmanage Registry Oa4mpClient Plugin Role Resolver Test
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

namespace Oa4mpClient\Test\TestCase\Authz;

use App\Controller\Component\RegistryAuthComponent;
use App\Lib\Enum\GroupTypeEnum;
use App\Lib\Enum\StatusEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * The role resolver against people and plugin records saved to the test
 * database, with Registry's own RegistryAuthComponent answering who is a
 * platform or CO administrator.
 *
 * The expected answers are those of the Registry 4 edition at 7.0.0:
 * permissionSet() in Oa4mpClientAuthzComponent for OIDC clients, and the
 * isAuthorized() checks of the Admin client and Named configuration
 * controllers.
 */
class RoleResolverTest extends TestCase
{
  /**
   * Every action of each subject, with whether it acts on a record.
   */
  private const ACTIONS = [
    RoleResolver::ADMIN_CLIENT => [
      'add' => false, 'index' => false, 'view' => true, 'edit' => true, 'delete' => true, 'delegate' => true,
    ],
    RoleResolver::NAMED_CONFIG => [
      'add' => false, 'index' => false, 'view' => true, 'edit' => true, 'delete' => true,
    ],
    RoleResolver::OIDC_CLIENT => [
      'add' => false, 'index' => false, 'view' => true, 'edit' => true, 'delete' => true, 'manage' => true,
    ],
  ];

  /**
   * Use Registry's own connection name for these tests, as
   * OwnershipChainTest explains: the test alias makes creating a CO fail.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();

    ConnectionManager::dropAlias('default');
    $this->getTableLocator()->clear();
  }

  /**
   * Restore the test alias.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    ConnectionManager::alias('test', 'default');
    $this->getTableLocator()->clear();

    parent::tearDown();
  }

  /**
   * A resolver for a login, with Registry's RegistryAuthComponent signed in
   * as that login the way a page request signs it in.
   *
   * @param string|null  $login     Login identifier, or null for none
   * @param string|false $allowlist The allowlist, or false for none
   * @return RoleResolver
   */
  private function resolver(?string $login, string|false $allowlist = false): RoleResolver
  {
    $registry = new ComponentRegistry(new Controller(new ServerRequest()));

    $auth = new class ($registry) extends RegistryAuthComponent {
      /**
       * Sign in as a login identifier.
       *
       * @param string|null $login Login identifier
       * @return void
       */
      public function signIn(?string $login): void
      {
        $this->authenticatedUser = $login;
      }
    };
    $auth->signIn(login: $login);

    return new RoleResolver(auth: $auth, allowlist: $allowlist);
  }

  /**
   * Save a new record, setting every field directly.
   *
   * @param string               $alias Table alias
   * @param array<string, mixed> $data  Fields
   * @return EntityInterface
   */
  private function create(string $alias, array $data): EntityInterface
  {
    $table = $this->getTableLocator()->get($alias);
    $entity = $table->newEntity([], ['validate' => false]);
    $entity->patch($data, ['guard' => false]);

    return $table->saveOrFail($entity);
  }

  /**
   * A new CO, set up by Registry with its admins group, and with its default
   * normalizations suspended.
   *
   * Saving a group makes Registry 5.3.0 create its owners group, and the
   * case-mixing normalizer then calls a table method CakePHP deprecates. That
   * deprecation is core's and would fail the run, so the test COs normalize
   * nothing.
   *
   * @return int CO ID
   */
  private function createCo(): int
  {
    $coId = $this->create(alias: 'Cos', data: [
      'name' => 'OA4MP roles ' . bin2hex(random_bytes(4)),
      'description' => 'Oa4mpClient role resolver test',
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
  private function comanageCoId(): int
  {
    return $this->getTableLocator()->get('Cos')->find('COmanageCO')->firstOrFail()->id;
  }

  /**
   * The admins group of a CO.
   *
   * @param int $coId CO ID
   * @return int      Group ID
   */
  private function adminsGroupId(int $coId): int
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
  private function createGroup(int $coId, string $name): int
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
   * A new person with a login identifier, built as the workbench seed builds
   * its people, and memberships in the given groups.
   *
   * @param int                                $coId        CO ID
   * @param string                             $login       Login identifier
   * @param string                             $status      Person status
   * @param array<int, array<string, mixed>>   $memberships Extra membership fields, keyed by group ID
   * @return int                                            Person ID
   */
  private function createPerson(
    int $coId,
    string $login,
    string $status = StatusEnum::Active,
    array $memberships = []
  ): int {
    $cos = $this->getTableLocator()->get('Cos');
    $people = $cos->People;
    $noValidation = ['validate' => false, 'skipNormalization' => true];

    $people->Names->setCurCoId($coId);
    $people->Identifiers->setCurCoId($coId);
    $people->GroupMembers->setCurCoId($coId);

    $person = $people->newEntity(['co_id' => $coId, 'status' => $status], $noValidation);
    $person->names = [$people->Names->newEntity([
      'type_id' => $cos->Types->getTypeId(coId: $coId, attribute: 'Names.type', value: 'official'),
      'given' => 'Role',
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

    foreach ($memberships as $groupId => $fields) {
      $member = $people->GroupMembers->newEntity(
        ['person_id' => $person->id, 'group_id' => $groupId] + $fields,
        $noValidation
      );
      $people->GroupMembers->saveOrFail($member);
    }

    return $person->id;
  }

  /**
   * A new Admin client on a new Server in a CO.
   *
   * @param int      $coId          CO ID
   * @param int|null $manageGroupId Delegated management group
   * @return int                    Admin client ID
   */
  private function createAdminClient(int $coId, ?int $manageGroupId = null): int
  {
    $server = $this->create(alias: 'Servers', data: [
      'co_id' => $coId,
      'description' => 'Role resolver admin client',
      'plugin' => 'Oa4mpClient.Oa4mpAdminClients',
      'status' => 'A',
    ]);

    return $this->create(alias: 'Oa4mpClient.Oa4mpAdminClients', data: [
      'server_id' => $server->id,
      'manage_group_id' => $manageGroupId,
    ])->id;
  }

  /**
   * A new OIDC client, with an Editor group when one is given.
   *
   * @param int      $adminClientId Admin client ID
   * @param int|null $editorGroupId Editor group
   * @return int                    OIDC client ID
   */
  private function createClient(int $adminClientId, ?int $editorGroupId = null): int
  {
    $client = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'name' => 'Role resolver client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => false,
    ]);

    if ($editorGroupId !== null) {
      $this->create(alias: 'Oa4mpClient.Oa4mpAccessControls', data: [
        'oa4mp_oidc_client_id' => $client->id,
        'group_id' => $editorGroupId,
      ]);
    }

    return $client->id;
  }

  /**
   * A unique login identifier.
   *
   * @param string $name Readable part
   * @return string
   */
  private function login(string $name): string
  {
    return $name . '-' . bin2hex(random_bytes(4));
  }

  /**
   * Every answer the resolver gives one person for one set of records, as
   * "subject.action[.record]" => bool.
   *
   * @param RoleResolver       $resolver Resolver
   * @param int                $coId     CO ID
   * @param array<string, int> $records  Record IDs: adminClient, namedConfig, and OIDC clients by label
   * @return array<string, bool>
   */
  private function answers(RoleResolver $resolver, int $coId, array $records): array
  {
    $answers = [];

    foreach (self::ACTIONS as $subject => $actions) {
      foreach ($actions as $action => $onRecord) {
        if (!$onRecord) {
          $answers["$subject.$action"] = $resolver->allows(subject: $subject, action: $action, coId: $coId);
          continue;
        }

        foreach ($records as $label => $id) {
          $recordSubject = str_starts_with($label, RoleResolver::OIDC_CLIENT) ? RoleResolver::OIDC_CLIENT : $label;

          if ($recordSubject === $subject) {
            $answers["$label.$action"] = $resolver->allows(
              subject: $subject,
              action: $action,
              coId: $coId,
              id: $id
            );
          }
        }
      }
    }

    return $answers;
  }

  /**
   * For each person the workbench seeds, and a login with no Registry
   * record, every answer equals the 7.0.0 answer.
   *
   * The people are built as workbench/bin/seed builds them, with the same
   * logins, statuses and groups, in a CO of their own; wb-platform-admin,
   * whom Registry's setup creates in the workbench, is added in the COmanage
   * CO beside wb-platform-admin-unlisted. The allowlist names
   * wb-platform-admin, as the workbench's does. The CO gets an Admin client
   * delegated to the managers group, a Named configuration, an OIDC client
   * with no Editor group ("open") and one whose Editor group is the editors
   * group ("locked").
   *
   * One answer departs from 7.0.0 on purpose: a platform administrator the
   * allowlist leaves out may not delegate. 7.0.0 checked delegation before
   * the allowlist; the allowlist now covers every Admin client action,
   * delegation included.
   */
  public function testEachSeededPersonGetsThe700Answers(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Workbench OIDC Client Managers');
    $editors = $this->createGroup(coId: $coId, name: 'Workbench OIDC Client Editors');
    $authorized = $this->createGroup(coId: $coId, name: 'Workbench Authorized Users');
    $comanageCoId = $this->comanageCoId();
    $platformAdmins = $this->adminsGroupId(coId: $comanageCoId);

    // Logins are unique across the whole database, so each gets a suffix;
    // the table below names people by their workbench login.
    $suffix = '-' . bin2hex(random_bytes(3));
    $seeded = [
      'wb-platform-admin' => [$comanageCoId, StatusEnum::Active, [$platformAdmins]],
      'wb-platform-admin-unlisted' => [$comanageCoId, StatusEnum::Active, [$platformAdmins]],
      'wb-co-admin' => [$coId, StatusEnum::Active, [$this->adminsGroupId(coId: $coId)]],
      'wb-manager' => [$coId, StatusEnum::Active, [$managers]],
      'wb-editor' => [$coId, StatusEnum::Active, [$editors]],
      'wb-member' => [$coId, StatusEnum::Active, [$authorized]],
      'wb-inactive' => [$coId, StatusEnum::Suspended, [$authorized]],
    ];
    foreach ($seeded as $login => [$personCoId, $status, $groupIds]) {
      $this->createPerson(
        coId: $personCoId,
        login: $login . $suffix,
        status: $status,
        memberships: array_fill_keys($groupIds, [])
      );
    }

    $adminClientId = $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $records = [
      'adminClient' => $adminClientId,
      'namedConfig' => $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
        'oa4mp_admin_client_id' => $adminClientId,
        'config_name' => 'Project',
        'config' => '{}',
      ])->id,
      'oidcClient.open' => $this->createClient(adminClientId: $adminClientId),
      'oidcClient.locked' => $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors),
    ];

    // Who 7.0.0 lets through, for each answer.
    $configurers = ['wb-platform-admin'];
    $platformAdmins = ['wb-platform-admin', 'wb-platform-admin-unlisted'];
    $administrators = [...$platformAdmins, 'wb-co-admin'];
    $allowed = [
      'adminClient.add' => $configurers,
      'adminClient.index' => $configurers,
      'adminClient.view' => $configurers,
      'adminClient.edit' => $configurers,
      'adminClient.delete' => $configurers,
      // 7.0.0 also let wb-platform-admin-unlisted delegate; see above.
      'adminClient.delegate' => ['wb-platform-admin', 'wb-co-admin'],
      'namedConfig.add' => $configurers,
      'namedConfig.index' => $configurers,
      'namedConfig.view' => $configurers,
      'namedConfig.edit' => $configurers,
      'namedConfig.delete' => $configurers,
      'oidcClient.add' => [...$administrators, 'wb-manager'],
      'oidcClient.index' => [...$administrators, 'wb-manager', 'wb-editor'],
    ];
    foreach (['view', 'edit', 'delete', 'manage'] as $action) {
      $allowed["oidcClient.open.$action"] = [...$administrators, 'wb-manager'];
      $allowed["oidcClient.locked.$action"] = [...$administrators, 'wb-editor'];
    }

    $logins = [
      'wb-platform-admin',
      'wb-platform-admin-unlisted',
      'wb-co-admin',
      'wb-manager',
      'wb-editor',
      'wb-member',
      'wb-inactive',
      'wb-no-record',
    ];

    foreach ($logins as $login) {
      $expected = [];
      foreach ($allowed as $answer => $people) {
        $expected[$answer] = in_array($login, $people, true);
      }

      $this->assertSame(
        $expected,
        $this->answers(
          resolver: $this->resolver(login: $login . $suffix, allowlist: 'wb-platform-admin' . $suffix),
          coId: $coId,
          records: $records
        ),
        "the answers for $login"
      );
    }
  }

  /**
   * A person in only one client's Editor group may edit that client, and may
   * not add a client or open another one, with or without an Editor group.
   */
  public function testAnEditorMayEditOnlyTheirClient(): void
  {
    $coId = $this->createCo();
    $editors = $this->createGroup(coId: $coId, name: 'Editors');
    $others = $this->createGroup(coId: $coId, name: 'Other editors');
    $adminClientId = $this->createAdminClient(coId: $coId);
    $theirs = $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors);
    $open = $this->createClient(adminClientId: $adminClientId);
    $locked = $this->createClient(adminClientId: $adminClientId, editorGroupId: $others);

    $login = $this->login(name: 'editor');
    $this->createPerson(coId: $coId, login: $login, memberships: [$editors => []]);
    $resolver = $this->resolver(login: $login);

    foreach (['view', 'edit', 'delete', 'manage'] as $action) {
      $this->assertTrue(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $theirs),
        "an editor may $action their client"
      );
      $this->assertFalse(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $open),
        "an editor may not $action a client with no Editor group"
      );
      $this->assertFalse(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $locked),
        "an editor may not $action a client with another Editor group"
      );
    }

    $this->assertFalse($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));
    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'index', coId: $coId));
  }

  /**
   * A manager of one Admin client may add and manage clients under another
   * Admin client in the same CO, but not a client in another CO.
   */
  public function testAManagerManagesEveryAdminClientInTheirCo(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Managers');
    $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $other = $this->createClient(adminClientId: $this->createAdminClient(coId: $coId));

    $otherCoId = $this->createCo();
    $elsewhere = $this->createClient(adminClientId: $this->createAdminClient(coId: $otherCoId));

    $login = $this->login(name: 'manager');
    $this->createPerson(coId: $coId, login: $login, memberships: [$managers => []]);
    $resolver = $this->resolver(login: $login);

    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));
    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'index', coId: $coId));
    foreach (['view', 'edit', 'delete', 'manage'] as $action) {
      $this->assertTrue(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $other),
        "a manager may $action a client of another Admin client in their CO"
      );
      $this->assertFalse(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $elsewhere),
        "a manager may not $action a client of another CO named under their own"
      );
      $this->assertFalse(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $otherCoId, id: $elsewhere),
        "a manager may not $action a client of another CO"
      );
    }
  }

  /**
   * A manager loses edit rights on a client that has an Editor group they
   * are not in, and keeps add and the index.
   */
  public function testAManagerLosesAClientThatHasAnEditorGroup(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Managers');
    $editors = $this->createGroup(coId: $coId, name: 'Editors');
    $adminClientId = $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $locked = $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors);

    $login = $this->login(name: 'manager');
    $this->createPerson(coId: $coId, login: $login, memberships: [$managers => []]);
    $resolver = $this->resolver(login: $login);

    foreach (['view', 'edit', 'delete', 'manage'] as $action) {
      $this->assertFalse(
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, coId: $coId, id: $locked),
        "a manager outside the Editor group may not $action the client"
      );
    }
    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));
    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'index', coId: $coId));
  }

  /**
   * Answers for every Admin client and Named configuration action.
   *
   * @param RoleResolver $resolver      Resolver
   * @param int          $coId          CO ID
   * @param int          $adminClientId Admin client ID
   * @param int          $namedConfigId Named configuration ID
   * @return array<string, bool>
   */
  private function configurationAnswers(
    RoleResolver $resolver,
    int $coId,
    int $adminClientId,
    int $namedConfigId
  ): array {
    $records = [RoleResolver::ADMIN_CLIENT => $adminClientId, RoleResolver::NAMED_CONFIG => $namedConfigId];
    $answers = [];

    foreach ($records as $subject => $id) {
      foreach (self::ACTIONS[$subject] as $action => $onRecord) {
        $answers["$subject.$action"] = $resolver->allows(
          subject: $subject,
          action: $action,
          coId: $coId,
          id: $onRecord ? $id : null
        );
      }
    }

    return $answers;
  }

  /**
   * A CO with an Admin client and a Named configuration, and two platform
   * administrators.
   *
   * @return array<string, mixed>
   */
  private function configurationFixture(): array
  {
    $coId = $this->createCo();
    $adminClientId = $this->createAdminClient(coId: $coId);
    $namedConfigId = $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
      'oa4mp_admin_client_id' => $adminClientId,
      'config_name' => 'Project',
      'config' => '{}',
    ])->id;

    $comanageCoId = $this->comanageCoId();
    $listed = $this->login(name: 'listed-admin');
    $unlisted = $this->login(name: 'unlisted-admin');
    foreach ([$listed, $unlisted] as $login) {
      $this->createPerson(
        coId: $comanageCoId,
        login: $login,
        memberships: [$this->adminsGroupId(coId: $comanageCoId) => []]
      );
    }

    return compact('coId', 'adminClientId', 'namedConfigId', 'listed', 'unlisted');
  }

  /**
   * With the allowlist set, a platform administrator who is not on it is
   * refused every Admin client and Named configuration action, and one who
   * is on it is allowed every one.
   */
  public function testTheAllowlistRefusesAnUnlistedPlatformAdmin(): void
  {
    $f = $this->configurationFixture();
    $allowlist = 'someone-else,' . $f['listed'];

    $unlisted = $this->configurationAnswers(
      $this->resolver(login: $f['unlisted'], allowlist: $allowlist),
      $f['coId'],
      $f['adminClientId'],
      $f['namedConfigId']
    );
    $this->assertSame(array_fill_keys(array_keys($unlisted), false), $unlisted);

    $listed = $this->configurationAnswers(
      $this->resolver(login: $f['listed'], allowlist: $allowlist),
      $f['coId'],
      $f['adminClientId'],
      $f['namedConfigId']
    );
    $this->assertSame(array_fill_keys(array_keys($listed), true), $listed);
  }

  /**
   * With the allowlist unset or empty, any platform administrator is allowed
   * every Admin client and Named configuration action.
   */
  public function testWithoutAnAllowlistAnyPlatformAdminIsAllowed(): void
  {
    $f = $this->configurationFixture();

    foreach ([false, ''] as $allowlist) {
      $answers = $this->configurationAnswers(
        $this->resolver(login: $f['unlisted'], allowlist: $allowlist),
        $f['coId'],
        $f['adminClientId'],
        $f['namedConfigId']
      );
      $this->assertSame(
        array_fill_keys(array_keys($answers), true),
        $answers,
        'allowlist ' . var_export($allowlist, true)
      );
    }
  }

  /**
   * The allowlist is read from COMANAGE_REGISTRY_OA4MP_ADMIN_USERS when the
   * caller passes none.
   */
  public function testTheAllowlistIsReadFromTheEnvironment(): void
  {
    $f = $this->configurationFixture();
    $previous = getenv(RoleResolver::ALLOWLIST_ENV);

    try {
      putenv(RoleResolver::ALLOWLIST_ENV . '=' . $f['listed']);
      $registry = new ComponentRegistry(new Controller(new ServerRequest()));
      $auth = new class ($registry) extends RegistryAuthComponent {
        /**
         * Sign in as a login identifier.
         *
         * @param string $login Login identifier
         * @return void
         */
        public function signIn(string $login): void
        {
          $this->authenticatedUser = $login;
        }
      };
      $auth->signIn(login: $f['unlisted']);

      $this->assertFalse(
        (new RoleResolver(auth: $auth))->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'add')
      );
    } finally {
      putenv($previous === false ? RoleResolver::ALLOWLIST_ENV : RoleResolver::ALLOWLIST_ENV . '=' . $previous);
    }
  }

  /**
   * A login identifier that equals an allowlist entry only loosely is
   * refused: numerically equal strings, surrounding spaces, and a different
   * case. The exact entry is allowed.
   */
  public function testALooselyEqualUsernameIsNotOnTheAllowlist(): void
  {
    $comanageCoId = $this->comanageCoId();
    $tag = bin2hex(random_bytes(4));
    $numeric = '00' . hexdec(substr($tag, 0, 4));
    $named = 'loose-admin-' . $tag;
    foreach ([$numeric, $named] as $login) {
      $this->createPerson(
        coId: $comanageCoId,
        login: $login,
        memberships: [$this->adminsGroupId(coId: $comanageCoId) => []]
      );
    }

    $refused = [
      [$numeric, ltrim($numeric, '0')],
      [$numeric, '0' . $numeric],
      [$named, " $named"],
      [$named, "$named "],
      [$named, "other, $named"],
      [$named, strtoupper($named)],
    ];
    foreach ($refused as [$login, $allowlist]) {
      $this->assertFalse(
        $this->resolver(login: $login, allowlist: $allowlist)
          ->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'add'),
        "\"$login\" against the allowlist \"$allowlist\""
      );
    }

    foreach ([[$numeric, $numeric], [$named, "other,$named"]] as [$login, $allowlist]) {
      $this->assertTrue(
        $this->resolver(login: $login, allowlist: $allowlist)
          ->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'add'),
        "\"$login\" against the allowlist \"$allowlist\""
      );
    }
  }

  /**
   * A person who is not active is refused everything, though they hold every
   * membership that would otherwise let them in: a suspended platform
   * administrator, and a suspended person who is a CO administrator, a
   * manager and an editor.
   */
  public function testAPersonWhoIsNotActiveIsRefusedEverything(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Managers');
    $editors = $this->createGroup(coId: $coId, name: 'Editors');
    $adminClientId = $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $records = [
      'adminClient' => $adminClientId,
      'namedConfig' => $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
        'oa4mp_admin_client_id' => $adminClientId,
        'config_name' => 'Project',
        'config' => '{}',
      ])->id,
      'oidcClient.open' => $this->createClient(adminClientId: $adminClientId),
      'oidcClient.locked' => $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors),
    ];

    $comanageCoId = $this->comanageCoId();
    $platformAdmin = $this->login(name: 'suspended-platform-admin');
    $this->createPerson(
      coId: $comanageCoId,
      login: $platformAdmin,
      status: StatusEnum::Suspended,
      memberships: [$this->adminsGroupId(coId: $comanageCoId) => []]
    );

    $everything = $this->login(name: 'suspended-everything');
    $this->createPerson(
      coId: $coId,
      login: $everything,
      status: StatusEnum::Suspended,
      memberships: [$this->adminsGroupId(coId: $coId) => [], $managers => [], $editors => []]
    );

    foreach ([$platformAdmin, $everything] as $login) {
      $answers = $this->answers(resolver: $this->resolver(login: $login), coId: $coId, records: $records);
      $this->assertSame(array_fill_keys(array_keys($answers), false), $answers, $login);
    }
  }

  /**
   * A membership that ended yesterday confers nothing; one that ends
   * tomorrow still counts.
   */
  public function testAMembershipThatEndedConfersNothing(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Managers');
    $editors = $this->createGroup(coId: $coId, name: 'Editors');
    $adminClientId = $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $open = $this->createClient(adminClientId: $adminClientId);
    $locked = $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors);

    $ended = ['valid_through' => DateTime::now()->subDays(1)];
    $current = ['valid_through' => DateTime::now()->addDays(1)];

    foreach ([[$ended, false], [$current, true]] as [$membership, $counts]) {
      $login = $this->login(name: 'member');
      $this->createPerson(coId: $coId, login: $login, memberships: [$managers => $membership]);
      $resolver = $this->resolver(login: $login);
      $this->assertSame($counts, $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));
      $this->assertSame(
        $counts,
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'edit', coId: $coId, id: $open)
      );

      $login = $this->login(name: 'editor');
      $this->createPerson(coId: $coId, login: $login, memberships: [$editors => $membership]);
      $resolver = $this->resolver(login: $login);
      $this->assertSame(
        $counts,
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'index', coId: $coId)
      );
      $this->assertSame(
        $counts,
        $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'edit', coId: $coId, id: $locked)
      );
    }
  }

  /**
   * A member of a group nested into the management group or an Editor group
   * holds that role, as DynamoProvisioner counts them a member of it.
   */
  public function testANestedMembershipCounts(): void
  {
    $coId = $this->createCo();
    $managers = $this->createGroup(coId: $coId, name: 'Managers');
    $editors = $this->createGroup(coId: $coId, name: 'Editors');
    $source = $this->createGroup(coId: $coId, name: 'Source');
    $adminClientId = $this->createAdminClient(coId: $coId, manageGroupId: $managers);
    $locked = $this->createClient(adminClientId: $adminClientId, editorGroupId: $editors);

    $login = $this->login(name: 'nested');
    $personId = $this->createPerson(coId: $coId, login: $login, memberships: [$source => []]);
    $resolver = $this->resolver(login: $login);
    $this->assertFalse($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));

    foreach ([$managers, $editors] as $target) {
      $this->create(alias: 'GroupNestings', data: [
        'group_id' => $source,
        'target_group_id' => $target,
        'negate' => false,
      ]);
    }

    $this->assertSame(
      2,
      $this->getTableLocator()->get('GroupMembers')->find()
        ->where(['person_id' => $personId, 'group_nesting_id IS NOT' => null])
        ->count(),
      'Registry wrote one nested membership for each nesting'
    );

    $resolver = $this->resolver(login: $login);
    $this->assertTrue($resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId));
    $this->assertTrue(
      $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'edit', coId: $coId, id: $locked)
    );
  }

  /**
   * An action the resolver does not know is a programming error.
   */
  public function testAnUnknownActionThrows(): void
  {
    $this->expectException(\InvalidArgumentException::class);

    $this->resolver(login: 'anyone')->allows(subject: RoleResolver::OIDC_CLIENT, action: 'approve');
  }
}
