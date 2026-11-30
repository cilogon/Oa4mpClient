<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Configurations Table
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
 * An OIDC client's DynamoDB configuration, used in place of its Admin
 * client's Default configuration.
 *
 * A row is one of two things. A new client gets a copy of the Default
 * configuration, as in release 7.0.0, and that copy follows the Default: an
 * edit of the client brings it forward from the Default (the 7.0.0 refresh
 * rule). A configuration entered for the client on its DynamoDB
 * configuration tab is the client's own (own_configuration), and nothing
 * overwrites it from the Default.
 */
class Oa4mpDynamoConfigsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\ClientTabPermissionsTrait;
  use \Oa4mpClient\Lib\Traits\DynamoConfigValidationTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;

  /**
   * The settings entered on the client's DynamoDB configuration tab, the
   * same as on the Default configuration page.
   */
  public const SETTINGS_FIELDS = Oa4mpDefaultDynamoConfigsTable::SETTINGS_FIELDS;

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

    $this->setDisplayField('table_name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_oidc_client_id');
    $this->setRequiresCO(true);

    // The secret is kept as typed; a space around any other setting is
    // never intended.
    $this->setTrimmedFields(array_values(array_diff(self::SETTINGS_FIELDS, ['aws_secret_access_key'])));

    // Edited on a tab of the OIDC client, by whoever may manage the client,
    // who may also return the client to the Default configuration.
    $this->setClientTabPermissions(tableActions: ['useDefault']);
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpDynamoConfig-1 An OIDC client has at most one DynamoDB configuration record.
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

    $this->addDynamoConfigValidation($validator);

    $validator->add('own_configuration', [
      'content' => ['rule' => 'boolean'],
    ]);
    $validator->allowEmptyString('own_configuration');

    return $validator;
  }
}
