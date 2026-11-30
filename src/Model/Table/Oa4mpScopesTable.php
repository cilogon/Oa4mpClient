<?php
/**
 * COmanage Registry Oa4mpClient Plugin Scopes Table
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

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Enum\ScopeEnum;

/**
 * The scopes of an OIDC client, or of a Named configuration. Each row
 * belongs to exactly one of the two.
 */
class Oa4mpScopesTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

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
    $this->belongsTo('Oa4mpClient.Oa4mpNamedConfigs');

    $this->setDisplayField('scope');

    $this->setPrimaryLink([
      'Oa4mpClient.oa4mp_oidc_client_id',
      'Oa4mpClient.oa4mp_named_config_id',
    ]);
    $this->setRequiresCO(true);
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpScope-1 A scope belongs to an OIDC client or to a Named
    // configuration, and to exactly one of them.
    $rules->add(
      [$this, 'ruleOneParent'],
      'oneParent',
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
    $validator->allowEmptyString('oa4mp_oidc_client_id');

    $validator->add('oa4mp_named_config_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->allowEmptyString('oa4mp_named_config_id');

    $validator->requirePresence('scope', 'create');
    $validator->add('scope', [
      'content' => ['rule' => ['inList', ScopeEnum::ALL]],
    ]);
    $validator->notEmptyString('scope');

    return $validator;
  }

  /**
   * Validation for the scopes of a Named configuration. As in release 7.0.0,
   * a Named configuration may carry any additional scope, such as a scope
   * template like storage.${action}:/data/${sub}, so the scope is not limited
   * to the standard ones.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  public function validationNamedConfig(Validator $validator): Validator
  {
    $validator = $this->validationDefault($validator);

    $validator->remove('scope', 'content');
    $this->registerStringValidation($validator, $this->getSchema(), 'scope', true, validateInput: false);

    return $validator;
  }

  /**
   * Application rule: exactly one of the two parent keys is set.
   *
   * @param EntityInterface      $entity  Entity being saved
   * @param array<string, mixed> $options Save options
   * @return bool|string                  true, or the reason the save is refused
   */
  public function ruleOneParent(EntityInterface $entity, array $options): bool|string
  {
    $parents = array_filter([
      $entity->get('oa4mp_oidc_client_id'),
      $entity->get('oa4mp_named_config_id'),
    ], fn($v) => $v !== null && $v !== '');

    if (count($parents) !== 1) {
      return __d('oa4mp_client', 'error.Oa4mpScopes.parent');
    }

    return true;
  }
}
