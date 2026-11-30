<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Configuration Validation Trait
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

namespace Oa4mpClient\Lib\Traits;

use Cake\Validation\Validator;
use Oa4mpClient\Lib\Enum\AwsRegionEnum;

/**
 * The validation rules a DynamoDB configuration carries, shared by an Admin
 * client's Default configuration and an OIDC client's own configuration.
 * They are the rules of Oa4mpClientDynamoConfig in release 7.0.0.
 *
 * The table using this trait also uses Registry's ValidationTrait.
 */
trait DynamoConfigValidationTrait
{
  /**
   * Add the DynamoDB configuration rules to a validator.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  protected function addDynamoConfigValidation(Validator $validator): Validator
  {
    $schema = $this->getSchema();

    $validator->add('aws_region', [
      'content' => ['rule' => ['inList', AwsRegionEnum::codes()]],
    ]);

    $required = [
      'aws_region',
      'aws_access_key_identifier',
      'aws_secret_access_key',
      'table_name',
      'partition_key',
      'partition_key_template',
      'partition_key_claim_name',
    ];

    foreach ($required as $field) {
      $validator->requirePresence($field, 'create');
      $this->registerStringValidation($validator, $schema, $field, true, validateInput: false);
    }

    foreach (['sort_key', 'sort_key_template'] as $field) {
      $this->registerStringValidation($validator, $schema, $field, false, validateInput: false);
    }

    return $validator;
  }
}
