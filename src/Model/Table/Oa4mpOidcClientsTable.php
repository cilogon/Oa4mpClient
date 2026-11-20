<?php
/**
 * COmanage Registry Oa4mpClient Plugin OIDC Clients Table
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
 * OIDC clients, each managed on the OA4MP server through its Admin client.
 * Every setting of a client is a row in a table below this one.
 */
class Oa4mpOidcClientsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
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

    $this->belongsTo('Oa4mpClient.Oa4mpAdminClients');
    $this->belongsTo('Oa4mpClient.Oa4mpNamedConfigs');

    $this->hasMany('Oa4mpClient.Oa4mpCallbacks')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasMany('Oa4mpClient.Oa4mpScopes')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasMany('Oa4mpClient.Oa4mpEmailAddresses')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasMany('Oa4mpClient.Oa4mpClaims')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpAccessTokens')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpRefreshTokens')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpAuthorizations')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpAccessControls')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpDynamoConfigs')
      ->setDependent(true)
      ->setCascadeCallbacks(true);

    $this->setDisplayField('name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_admin_client_id');
    $this->setRequiresCO(true);

    $this->setTrimmedFields([
      'home_url',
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
    // AR-Oa4mpOidcClient-1 An OA4MP client identifier names at most one OIDC
    // client of an Admin client.
    $rules->add(
      $rules->isUnique(
        ['oa4mp_admin_client_id', 'oa4mp_identifier'],
        __d('oa4mp_client', 'error.Oa4mpOidcClients.oa4mp_identifier')
      ),
      'identifierUnique',
      ['errorField' => 'oa4mp_identifier']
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

    $validator->add('oa4mp_admin_client_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('oa4mp_admin_client_id');

    // Set from the OA4MP server's answer once the client exists there.
    $this->registerStringValidation($validator, $schema, 'oa4mp_identifier', true, validateInput: false);

    $validator->requirePresence('name', 'create');
    $this->registerStringValidation($validator, $schema, 'name', true, validateInput: false);

    $validator->requirePresence('home_url', 'create');
    $validator->add('home_url', [
      'url' => [
        'rule' => 'url',
        'message' => __d('oa4mp_client', 'error.url'),
      ],
    ]);
    $this->registerStringValidation($validator, $schema, 'home_url', true, validateInput: false);

    $validator->add('error_url', [
      'url' => [
        'rule' => 'url',
        'message' => __d('oa4mp_client', 'error.url'),
      ],
    ]);
    $this->registerStringValidation($validator, $schema, 'error_url', false, validateInput: false);

    $validator->requirePresence('proxy_limited', 'create');
    $validator->add('proxy_limited', [
      'content' => ['rule' => 'boolean'],
    ]);
    $validator->notEmptyString('proxy_limited');

    $validator->add('public_client', [
      'content' => ['rule' => 'boolean'],
    ]);
    $validator->allowEmptyString('public_client');

    $validator->add('oa4mp_named_config_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->allowEmptyString('oa4mp_named_config_id');

    // Set from the OA4MP server's answer: the settings the plugin does not
    // manage, as JSON.
    $validator->allowEmptyString('oa4mp_server_extra');

    return $validator;
  }
}
