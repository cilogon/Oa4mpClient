<?php
/**
 * COmanage Registry Oa4mpClient Plugin Menu Items Test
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

namespace Oa4mpClient\Test\TestCase;

use App\Controller\Component\RegistryAuthComponent;
use App\Lib\Enum\StatusEnum;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Http\ServerRequest;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Oa4mpClientPlugin;
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;

/**
 * The menu items the plugin offers Registry core, and the pages they lead
 * to, for each person the plugin tells apart.
 *
 * The audiences are those of the Registry 4 edition at 7.0.0
 * (Model/Oa4mpClient.php, cmPluginMenus() and menusFor()):
 *
 * - The main-menu OIDC Clients link: platform administrators in every CO,
 *   CO administrators of a CO that has an Admin client, members of an Admin
 *   client's management group, and members of an OIDC client's Editor group.
 * - The configuration OIDC Clients link: the people core shows the
 *   Configuration menu to, CO and platform administrators.
 * - The platform-menu OA4MP Admin Clients link: platform administrators.
 *   7.0.0 showed it to every platform administrator and refused the page to
 *   one the allowlist leaves out; here the link follows the page, so that
 *   administrator sees no link.
 */
class MenuItemsTest extends TestCase
{
  use IntegrationTestTrait;
  use OidcClientPagesTrait;
  use RegistryRecordsTrait;

  /**
   * Who sees each item in a CO that has an Admin client delegated to the
   * managers group and an OIDC client whose Editor group is the editors
   * group, with the allowlist naming platform-admin.
   */
  private const AUDIENCE = [
    'main' => ['platform-admin', 'platform-admin-unlisted', 'co-admin', 'manager', 'editor'],
    'configuration' => ['platform-admin', 'platform-admin-unlisted', 'co-admin'],
    'platform' => ['platform-admin'],
  ];

  /**
   * The people, by the name AUDIENCE uses, with the login each signs in as.
   *
   * @var array<string, string>
   */
  private array $logins = [];

  /**
   * The CO the people work in.
   */
  private int $coId;

  /**
   * Set up the pages.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->setUpPages();
  }

  /**
   * Tear down the pages.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    $this->tearDownPages();

    parent::tearDown();
  }

  /**
   * Registry's RegistryAuthComponent signed in as a login, as core hands it
   * to the plugin.
   *
   * @param string $login Login identifier
   * @return RegistryAuthComponent
   */
  private function auth(string $login): RegistryAuthComponent
  {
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
    $auth->signIn(login: $login);

    return $auth;
  }

  /**
   * Which of the plugin's items core would show a login, by placement.
   *
   * @param string   $login Login identifier
   * @param int|null $coId  The CO on screen
   * @return array<string, bool>
   */
  private function visibleItems(string $login, ?int $coId): array
  {
    $items = (new Oa4mpClientPlugin())->registryMenuItems(auth: $this->auth(login: $login), coId: $coId);
    $visible = [];

    foreach (array_keys(self::AUDIENCE) as $placement) {
      $visible[$placement] = false;

      foreach ($items[$placement] ?? [] as $item) {
        $visible[$placement] = $visible[$placement] || ($item['visible'] ?? null) === true;
      }
    }

    return $visible;
  }

  /**
   * A new person who is not active, though they hold every membership that
   * would otherwise show them an item.
   *
   * @param int             $coId     CO ID
   * @param string          $login    Login identifier
   * @param array<int, int> $groupIds Groups to join
   * @return void
   */
  private function createInactivePerson(int $coId, string $login, array $groupIds): void
  {
    $personId = $this->createPerson(coId: $coId, login: $login, groupIds: $groupIds);

    $this->getTableLocator()->get('People')->updateAll(
      ['status' => StatusEnum::Suspended],
      ['id' => $personId]
    );
  }

  /**
   * The people of AUDIENCE, a person who is not active, an ordinary member
   * and a login with no Registry record, in a CO with an Admin client
   * delegated to a managers group and an OIDC client with an Editor group.
   * The allowlist names platform-admin.
   *
   * @return void
   */
  private function createPeople(): void
  {
    $this->coId = $this->createCo();
    $managers = $this->createGroup(coId: $this->coId, name: 'Managers');
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $coAdmins = $this->adminsGroupId(coId: $this->coId);
    $comanageCoId = $this->comanageCoId();
    $platformAdmins = $this->adminsGroupId(coId: $comanageCoId);

    $adminClient = $this->configuredAdminClient(coId: $this->coId, settings: ['manage_group_id' => $managers]);
    $client = $this->storedClient(adminClientId: $adminClient->id, name: 'Menu test client');
    $this->setEditorGroup(clientId: $client, groupId: $editors);

    foreach (
      [
        'platform-admin', 'platform-admin-unlisted', 'co-admin', 'manager', 'editor', 'member', 'inactive',
        'no-record',
      ] as $name
    ) {
      $this->logins[$name] = $this->login(name: $name);
    }

    $this->createPerson(coId: $comanageCoId, login: $this->logins['platform-admin'], groupIds: [$platformAdmins]);
    $this->createPerson(
      coId: $comanageCoId,
      login: $this->logins['platform-admin-unlisted'],
      groupIds: [$platformAdmins]
    );
    $this->createPerson(coId: $this->coId, login: $this->logins['co-admin'], groupIds: [$coAdmins]);
    $this->createPerson(coId: $this->coId, login: $this->logins['manager'], groupIds: [$managers]);
    $this->createPerson(coId: $this->coId, login: $this->logins['editor'], groupIds: [$editors]);
    $this->createPerson(coId: $this->coId, login: $this->logins['member']);
    $this->createInactivePerson(
      coId: $this->coId,
      login: $this->logins['inactive'],
      groupIds: [$coAdmins, $managers, $editors]
    );

    putenv(RoleResolver::ALLOWLIST_ENV . '=' . $this->logins['platform-admin']);
  }

  /**
   * Each person sees the items 7.0.0 showed them. The platform
   * administrators belong to the COmanage CO, not the CO on screen. An
   * ordinary member, a person who is not active and a login with no record
   * see no item.
   *
   * @return void
   */
  public function testEachPersonSeesThe700Items(): void
  {
    $this->createPeople();

    foreach ($this->logins as $name => $login) {
      $expected = [];

      foreach (self::AUDIENCE as $placement => $audience) {
        $expected[$placement] = in_array($name, $audience, true);
      }

      $this->assertSame($expected, $this->visibleItems(login: $login, coId: $this->coId), "the items for $name");
    }
  }

  /**
   * In a CO with no Admin client, a platform administrator still sees the
   * main-menu link, as 7.0.0 showed it in every CO, and the CO's own
   * administrator sees only the configuration link.
   *
   * @return void
   */
  public function testInACoWithNoAdminClientOnlyPlatformAdminsGetTheMainLink(): void
  {
    $coId = $this->createCo();
    $comanageCoId = $this->comanageCoId();
    $platformAdmin = $this->login(name: 'platform-admin');
    $coAdmin = $this->login(name: 'co-admin');
    $this->createPerson(
      coId: $comanageCoId,
      login: $platformAdmin,
      groupIds: [$this->adminsGroupId(coId: $comanageCoId)]
    );
    $this->createPerson(coId: $coId, login: $coAdmin, groupIds: [$this->adminsGroupId(coId: $coId)]);

    $this->assertSame(
      ['main' => true, 'configuration' => true, 'platform' => true],
      $this->visibleItems(login: $platformAdmin, coId: $coId)
    );
    $this->assertSame(
      ['main' => false, 'configuration' => true, 'platform' => false],
      $this->visibleItems(login: $coAdmin, coId: $coId)
    );
  }

  /**
   * Away from a CO, where core has no CO to put in a link, no item shows.
   *
   * @return void
   */
  public function testWithNoCoNoItemShows(): void
  {
    $comanageCoId = $this->comanageCoId();
    $platformAdmin = $this->login(name: 'platform-admin');
    $this->createPerson(
      coId: $comanageCoId,
      login: $platformAdmin,
      groupIds: [$this->adminsGroupId(coId: $comanageCoId)]
    );

    $this->assertSame(
      ['main' => false, 'configuration' => false, 'platform' => false],
      $this->visibleItems(login: $platformAdmin, coId: null)
    );
  }

  /**
   * Each item names a plugin page, a plain label and an icon, as the core
   * hook expects.
   *
   * @return void
   */
  public function testEachItemNamesAPluginPage(): void
  {
    $items = (new Oa4mpClientPlugin())->registryMenuItems(auth: $this->auth(login: 'nobody'), coId: 1);

    $this->assertSame(['main', 'configuration', 'platform'], array_keys($items));

    $pages = [];
    foreach ($items as $placement => $list) {
      $this->assertCount(1, $list, $placement);
      $item = $list[0];
      $this->assertIsString($item['label']);
      $this->assertNotSame('', $item['label']);
      $this->assertIsString($item['icon']);
      $this->assertIsBool($item['visible']);
      $pages[$placement] = $item['controller'] . '/' . $item['action'];
    }

    $this->assertSame(
      [
        'main' => 'Oa4mpOidcClients/index',
        'configuration' => 'Oa4mpOidcClients/index',
        'platform' => 'Oa4mpAdminClients/index',
      ],
      $pages
    );
  }

  /**
   * Without the core menu hook, each person reaches the OIDC clients index
   * by its address exactly when the main-menu link would show them, and the
   * OA4MP Admin Clients index exactly when the platform link would. The
   * pages decide through their own permission checks; the plugin's menu
   * method is not called.
   *
   * @return void
   */
  public function testTheLandingAddressesWorkForWhomTheLinksShow(): void
  {
    $this->createPeople();

    $pages = [
      'main' => '/oa4mp-client/oa4mp-oidc-clients/index?co_id=' . $this->coId,
      'platform' => '/oa4mp-client/oa4mp-admin-clients/index?co_id=' . $this->comanageCoId(),
    ];

    foreach ($this->logins as $name => $login) {
      foreach ($pages as $placement => $url) {
        $this->signIn($login);
        $this->getPage($url);

        if (in_array($name, self::AUDIENCE[$placement], true)) {
          $this->assertResponseOk("$name opens $url");
        } else {
          $this->assertResponseCode(302, "$name is refused $url");
          $this->assertRedirectNotContains('/oa4mp-client/', "$name is refused $url");
        }
      }
    }
  }
}
