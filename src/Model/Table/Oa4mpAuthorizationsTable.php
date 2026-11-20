<?php
/**
 * COmanage Registry Oa4mpClient Plugin Authorizations Table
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
 * An OIDC client's authorization settings: Require Active Status, the
 * Authorized User Group, and where to send a person they refuse.
 */
class Oa4mpAuthorizationsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\ClientTabPermissionsTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;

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
    $this->belongsTo('AuthzGroups')
      ->setClassName('Groups')
      ->setForeignKey('authz_group_id')
      ->setProperty('authz_group');

    $this->setDisplayField('id');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_oidc_client_id');
    $this->setRequiresCO(true);

    // Edited on a tab of the OIDC client, by whoever may manage the client.
    $this->setClientTabPermissions();

    $this->setTrimmedFields([
      'authz_group_redirect_url',
      'require_active_redirect_url',
      'no_record_redirect_url',
    ]);
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpAuthorization-1 An OIDC client has at most one authorization settings record.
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
    $schema = $this->getSchema();

    $validator->add('oa4mp_oidc_client_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('oa4mp_oidc_client_id');

    $validator->add('authz_group_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->allowEmptyString('authz_group_id');

    $validator->add('require_active', [
      'content' => ['rule' => 'boolean'],
    ]);
    $validator->allowEmptyString('require_active');

    foreach (['authz_group_redirect_url', 'require_active_redirect_url', 'no_record_redirect_url'] as $field) {
      $validator->add($field, [
        'url' => [
          'rule' => 'url',
          'message' => __d('oa4mp_client', 'error.url'),
        ],
      ]);
      $this->registerStringValidation($validator, $schema, $field, false, validateInput: false);
    }

    return $validator;
  }
}
