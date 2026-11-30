<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claims Table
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
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\ServerRequest;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * The claims an OIDC client releases, each built from a Registry value, on
 * the Claims tab of the client's page.
 */
class Oa4mpClaimsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;

  /**
   * The settings the Claims tab takes from the form. The constraints are
   * records of their own.
   */
  public const SETTINGS_FIELDS = [
    'claim_name',
    'source_model',
    'source_model_claim_value_field',
    'claim_value_selection',
    'claim_value_json_format',
    'claim_multiple_value_serialization',
    'claim_value_string_serialization_delimiter',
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

    $this->belongsTo('Oa4mpClient.Oa4mpOidcClients');
    $this->hasMany('Oa4mpClient.Oa4mpClaimConstraints')
      ->setDependent(true)
      ->setCascadeCallbacks(true);

    $this->setDisplayField('claim_name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_oidc_client_id');
    $this->setRequiresCO(true);

    // A delimiter may be a space, so it is kept as typed.
    $this->setTrimmedFields(array_values(array_diff(
      self::SETTINGS_FIELDS,
      ['claim_value_string_serialization_delimiter']
    )));

    // Whoever may manage the OIDC client may manage its Claims, as in
    // release 7.0.0; the role resolver answers. A page about one Claim is
    // judged by the client that Claim belongs to, and the list and add
    // pages by the client the request names. The REST API gets no
    // permissions at all.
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
      $clientId = null;

      // Registry asks with id 0 for a page about no particular record.
      if (!empty($id)) {
        try {
          $clientId = (int)$this->get($id)->get('oa4mp_oidc_client_id');
        } catch (RecordNotFoundException) {
          $clientId = null;
        }
      }

      $mayManage = $clientId !== null
        && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'manage', id: $clientId);

      // Only a request for this table names its client in the primary link.
      try {
        $link = $auth->getController()->getPrimaryLink(true);
      } catch (\RuntimeException) {
        $link = new \stdClass();
      }

      $linkClientId = ($link->attr ?? null) === 'oa4mp_oidc_client_id' && !empty($link->value)
        ? (int)$link->value
        : null;

      $mayManageLinked = $linkClientId !== null
        && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'manage', id: $linkClientId);

      return [
        'entity' => [
          'delete' => $mayManage,
          'edit' => $mayManage,
          'view' => false,
        ],
        'table' => [
          'add' => $mayManageLinked,
          'index' => $mayManageLinked,
        ],
      ];
    });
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

    $required = [
      'claim_name',
      'source_model',
      'source_model_claim_value_field',
      'claim_value_json_format',
    ];

    foreach ($required as $field) {
      $validator->requirePresence($field, 'create');
      $this->registerStringValidation($validator, $schema, $field, true, validateInput: false);
    }

    $optional = [
      'claim_value_selection',
      'claim_multiple_value_serialization',
      'claim_value_string_serialization_delimiter',
    ];

    foreach ($optional as $field) {
      $this->registerStringValidation($validator, $schema, $field, false, validateInput: false);
    }

    return $validator;
  }
}
