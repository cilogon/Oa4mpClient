<?php
/**
 * COmanage Registry Oa4mpClient Plugin Named Configurations Table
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

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The Named configurations an Admin client offers. A client using one is
 * sent the configuration's own cfg and scopes in place of its own.
 */
class Oa4mpNamedConfigsTable extends Table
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

    $this->belongsTo('Oa4mpClient.Oa4mpAdminClients');
    $this->hasMany('Oa4mpClient.Oa4mpScopes')
      ->setDependent(true)
      ->setCascadeCallbacks(true);

    $this->setDisplayField('config_name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_admin_client_id');
    $this->setRequiresCO(true);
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

    $validator->requirePresence('config_name', 'create');
    $this->registerStringValidation($validator, $schema, 'config_name', true, validateInput: false);

    $validator->allowEmptyString('description');

    $validator->requirePresence('config', 'create');
    $validator->add('config', [
      'json' => [
        'rule' => [$this, 'validateJson'],
        'message' => __d('oa4mp_client', 'error.Oa4mpNamedConfigs.config'),
      ],
    ]);
    $validator->notEmptyString('config');

    return $validator;
  }

  /**
   * Validation rule: the value is valid JSON.
   *
   * @param mixed                $value   Value to check
   * @param array<string, mixed> $context Validation context
   * @return bool
   */
  public function validateJson(mixed $value, array $context): bool
  {
    if (!is_string($value)) {
      return false;
    }

    try {
      json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
      return false;
    }

    return true;
  }
}
