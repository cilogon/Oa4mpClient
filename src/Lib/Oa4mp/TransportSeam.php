<?php
/**
 * COmanage Registry Oa4mpClient Plugin OA4MP Transport Seam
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

namespace Oa4mpClient\Lib\Oa4mp;

use LogicException;

/**
 * The transport the plugin's pages hand to ServerClient.
 *
 * Registry builds controllers itself, so a test that drives a page cannot
 * pass a transport in. This is the one place a test replaces it: outside a
 * test run the replacement is refused and the pages always reach the network
 * through CakeHttpTransport, which in turn refuses to be built while a test
 * suite runs. A test that forgets to replace the transport therefore fails
 * at once instead of contacting a server.
 */
final class TransportSeam
{
  /**
   * The transport a test put in place, or null.
   */
  private static ?Transport $replacement = null;

  /**
   * Put a transport in place of the network for the rest of a test, or
   * remove it with null.
   *
   * @param Transport|null $transport The transport, or null.
   * @return void
   * @throws \LogicException Outside a test run.
   */
  public static function replace(?Transport $transport): void
  {
    if ($transport !== null && !CakeHttpTransport::underTest()) {
      throw new LogicException('The OA4MP transport can be replaced only while a test suite runs');
    }

    self::$replacement = $transport;
  }

  /**
   * The transport for the current request.
   *
   * @return Transport
   */
  public static function transport(): Transport
  {
    return self::$replacement ?? new CakeHttpTransport();
  }
}
