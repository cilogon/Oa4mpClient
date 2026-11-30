<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Configuration Entity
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

namespace Oa4mpClient\Model\Entity;

use Cake\ORM\Entity;

/**
 * An OIDC client's own DynamoDB configuration, used in place of its Admin
 * client's Default configuration.
 */
class Oa4mpDynamoConfig extends Entity
{
  use \App\Lib\Traits\EntityMetaTrait;

  /**
   * Posted data may set the settings, never the record's id, the link to
   * its parent, the fields Registry manages, or whether the configuration
   * is the client's own (only the DynamoDB configuration tab sets that).
   *
   * @var array<string, bool>
   */
  protected array $_accessible = [
    '*' => true,
    'own_configuration' => false,
    'id' => false,
    'oa4mp_oidc_client_id' => false,
    'oa4mp_oidc_client' => false,
    'created' => false,
    'modified' => false,
    'deleted' => false,
    'revision' => false,
    'actor_identifier' => false,
    'oa4mp_dynamo_config_id' => false,
  ];

  /**
   * The secret is written, never shown: it stays out of every array and
   * JSON rendering of the entity.
   *
   * @var array<int, string>
   */
  protected array $_hidden = [
    'aws_secret_access_key',
  ];
}
