<?php
/**
 * COmanage Registry Oa4mpClient Plugin DynamoDB Default Configurations Table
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

use App\Controller\Component\RegistryAuthComponent;
use Cake\Http\ServerRequest;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * An Admin client's DynamoDB Default configuration, which an OIDC client
 * without its own configuration reads its claims with.
 */
class Oa4mpDefaultDynamoConfigsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\DynamoConfigValidationTrait;

  /**
   * The settings a platform administrator enters on the Default
   * configuration page.
   */
  public const SETTINGS_FIELDS = [
    'aws_region',
    'table_name',
    'aws_access_key_identifier',
    'aws_secret_access_key',
    'partition_key',
    'partition_key_template',
    'partition_key_claim_name',
    'sort_key',
    'sort_key_template',
  ];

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

    $this->setDisplayField('table_name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_admin_client_id');
    $this->setRequiresCO(true);

    // The Default configuration is part of its Admin client's settings, so
    // the role resolver's Admin client answers apply. It is replaced by
    // editing, never deleted on its own. The REST API gets no permissions.
    $this->setPermissions(function (
      ServerRequest $request,
      RegistryAuthComponent $auth,
      ?int $id,
      string $context
    ): array {
      if ($context !== 'ui') {
        return ['entity' => [], 'table' => []];
      }

      $resolver = new RoleResolver(auth: $auth);
      $adminClientId = null;

      // Registry asks with id 0 for a page about no particular record.
      if (!empty($id)) {
        $adminClientId = (int)$this->find()
          ->applyOptions(['archived' => true])
          ->where([$this->aliasField('id') => $id])
          ->firstOrFail()
          ->oa4mp_admin_client_id;
      }

      $allows = fn(string $action): bool => $adminClientId !== null
        && $resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: $action, id: $adminClientId);

      return [
        'entity' => [
          'delete' => false,
          'edit' => $allows('edit'),
          'view' => $allows('view'),
        ],
        'table' => [
          'add' => $resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'add'),
          'index' => $resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'index'),
        ],
      ];
    });
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpDefaultDynamoConfig-1 An Admin client has at most one DynamoDB
    // Default configuration.
    $rules->add(
      $rules->isUnique(['oa4mp_admin_client_id'], __d('oa4mp_client', 'error.one_per_parent')),
      'onePerParent',
      ['errorField' => 'oa4mp_admin_client_id']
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
    $validator->add('oa4mp_admin_client_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('oa4mp_admin_client_id');

    $this->addDynamoConfigValidation($validator);

    return $validator;
  }
}
