<?php
/**
 * COmanage Registry Oa4mpClient Plugin Refresh Tokens Table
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

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * An OIDC client's refresh token settings. A client with a row is issued
 * refresh tokens with the row's lifetime, in seconds.
 */
class Oa4mpRefreshTokensTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\ClientTabPermissionsTrait;

  /**
   * One year in seconds. A refresh token lifetime must be less than this.
   */
  public const MAX_TOKEN_LIFETIME = 31536000;

  /**
   * Perform Cake Model initialization.
   *
   * @param array $config Configuration options passed to constructor
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    $this->belongsTo('Oa4mpClient.Oa4mpOidcClients');

    $this->setDisplayField('token_lifetime');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_oidc_client_id');
    $this->setRequiresCO(true);

    // Edited on a tab of the OIDC client, by whoever may manage the client.
    $this->setClientTabPermissions();
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpRefreshToken-1 An OIDC client has at most one refresh token record.
    $rules->add(
      $rules->isUnique(['oa4mp_oidc_client_id'], __d('oa4mp_client', 'error.one_per_parent')),
      'onePerParent',
      ['errorField' => 'oa4mp_oidc_client_id']
    );

    return $rules;
  }

  /**
   * Set validation rules.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('oa4mp_oidc_client_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('oa4mp_oidc_client_id');

    // Zero or more, and less than one year, as in release 7.0.0.
    $validator->requirePresence('token_lifetime', 'create');
    $validator->add('token_lifetime', [
      'natural' => [
        'rule' => ['naturalNumber', true],
        'message' => __d('oa4mp_client', 'error.Oa4mpRefreshTokens.token_lifetime.min'),
      ],
      'max' => [
        'rule' => ['comparison', '<', self::MAX_TOKEN_LIFETIME],
        'message' => __d('oa4mp_client', 'error.Oa4mpRefreshTokens.token_lifetime.max', [self::MAX_TOKEN_LIFETIME]),
      ],
    ]);
    $validator->notEmptyString('token_lifetime');

    return $validator;
  }
}
