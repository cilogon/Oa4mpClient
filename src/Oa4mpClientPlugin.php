<?php
/**
 * COmanage Registry Oa4mpClient Plugin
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

namespace Oa4mpClient;

use App\Controller\Component\RegistryAuthComponent;
use Cake\Core\BasePlugin;
use Cake\Event\EventManagerInterface;
use Cake\Routing\RouteBuilder;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Lib\Events\RuleBuilderEventListener;

/**
 * Manages OIDC clients on an OA4MP server from COmanage Registry.
 */
class Oa4mpClientPlugin extends BasePlugin
{
  /**
   * The listener that adds the plugin's delete rules to core tables.
   */
  private static ?RuleBuilderEventListener $ruleBuilder = null;

  /**
   * Register the plugin's global event listeners: the delete rules on core's
   * Servers table. Registering again on the same event manager replaces the
   * earlier registration rather than adding a second one.
   *
   * @param EventManagerInterface $eventManager The global event manager
   * @return EventManagerInterface
   */
  public function events(EventManagerInterface $eventManager): EventManagerInterface
  {
    self::$ruleBuilder ??= new RuleBuilderEventListener();

    $eventManager->off(self::$ruleBuilder);
    $eventManager->on(self::$ruleBuilder);

    return $eventManager;
  }

  /**
   * The links the plugin offers Registry's menus, each marked with whether
   * the logged-in person may see it. The role resolver decides, so a link
   * and the page behind it cannot disagree. Every link leads to a CO-scoped
   * page, so away from a CO none is shown.
   *
   * CILogon's Registry core calls this through its plugin menu hook. Stock
   * Registry never calls it; the pages then work by their addresses.
   *
   * @param RegistryAuthComponent $auth Registry's authorization component for
   *                                    the current request
   * @param int|null              $coId The CO on screen, if any
   * @return array<string, array<int, array<string, mixed>>> Items by placement
   */
  public function registryMenuItems(RegistryAuthComponent $auth, ?int $coId): array
  {
    $resolver = new RoleResolver(auth: $auth);
    $clients = __d('oa4mp_client', 'controller.Oa4mpOidcClients', [99]);
    $items = [];

    $links = [
      'main' => [$clients, 'Oa4mpOidcClients'],
      'configuration' => [$clients, 'Oa4mpOidcClients'],
      'platform' => [__d('oa4mp_client', 'controller.Oa4mpAdminClients', [99]), 'Oa4mpAdminClients'],
    ];

    foreach ($links as $placement => [$label, $controller]) {
      $items[$placement] = [[
        'label' => $label,
        'icon' => 'settings_applications',
        'controller' => $controller,
        'action' => 'index',
        'visible' => $coId !== null
          && $resolver->allows(subject: RoleResolver::MENU, action: $placement, coId: $coId),
      ]];
    }

    return $items;
  }

  /**
   * Add routes for the plugin.
   *
   * @param RouteBuilder $routes The route builder to update
   */
  public function routes(RouteBuilder $routes): void
  {
    $routes->plugin(
      'Oa4mpClient',
      ['path' => '/oa4mp-client'],
      function (RouteBuilder $builder): void {
        $builder->fallbacks();
      }
    );

    parent::routes($routes);
  }
}
