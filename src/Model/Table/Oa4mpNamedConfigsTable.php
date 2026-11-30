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

use App\Controller\Component\RegistryAuthComponent;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;
use Oa4mpClient\Lib\Enum\ScopeEnum;

/**
 * The Named configurations an Admin client offers. A client using one is
 * sent the configuration's own cfg and scopes in place of its own.
 */
class Oa4mpNamedConfigsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;
  use LocatorAwareTrait;

  /**
   * The settings a platform administrator enters on the Named configuration
   * page. The scopes are saved with saveWithScopes().
   */
  public const SETTINGS_FIELDS = [
    'config_name',
    'description',
    'config',
  ];

  /**
   * The standard scopes the page offers, as in release 7.0.0. openid is
   * always included. Any other scope is entered as an additional scope.
   */
  public const STANDARD_SCOPES = [
    ScopeEnum::OPENID,
    ScopeEnum::PROFILE,
    ScopeEnum::EMAIL,
    ScopeEnum::ORG_CILOGON_USERINFO,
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
    $this->hasMany('Oa4mpClient.Oa4mpScopes')
      ->setDependent(true)
      ->setCascadeCallbacks(true);

    $this->setDisplayField('config_name');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_admin_client_id');
    $this->setRequiresCO(true);

    $this->setTrimmedFields(self::SETTINGS_FIELDS);

    // The role resolver answers every question: Named configurations are
    // for allowed platform administrators only. The REST API gets no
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
      $entity = [];

      foreach (['delete', 'edit', 'view'] as $action) {
        // Registry asks with id 0 for a page about no particular record.
        $entity[$action] = !empty($id)
          && $resolver->allows(subject: RoleResolver::NAMED_CONFIG, action: $action, id: $id);
      }

      return [
        'entity' => $entity,
        'table' => [
          'add' => $resolver->allows(subject: RoleResolver::NAMED_CONFIG, action: 'add'),
          'index' => $resolver->allows(subject: RoleResolver::NAMED_CONFIG, action: 'index'),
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
    // AR-Oa4mpNamedConfig-1 A Named configuration that an OIDC client uses
    // cannot be deleted, as the foreign key refuses it in release 7.0.0.
    // Registry's delete only marks the row deleted, so the foreign key alone
    // would not stop it.
    $rules->addDelete(
      [$this, 'ruleNotInUse'],
      'notInUse',
      ['errorField' => 'id']
    );

    return $rules;
  }

  /**
   * Application rule: no OIDC client uses the Named configuration.
   *
   * @param EntityInterface      $entity  The Named configuration being deleted
   * @param array<string, mixed> $options Delete options
   * @return bool|string                  true, or the reason the delete is refused
   */
  public function ruleNotInUse(EntityInterface $entity, array $options): bool|string
  {
    $count = $this->clientCount(id: (int)$entity->get('id'));

    if ($count > 0) {
      return __d('oa4mp_client', 'error.Oa4mpNamedConfigs.delete.clients', [$count]);
    }

    return true;
  }

  /**
   * The number of OIDC clients that use a Named configuration.
   *
   * @param int $id Named configuration ID
   * @return int
   */
  public function clientCount(int $id): int
  {
    return $this->fetchTable('Oa4mpClient.Oa4mpOidcClients')->find()
      ->where(['oa4mp_named_config_id' => $id])
      ->count();
  }

  /**
   * The stored scope rows of a Named configuration, oldest first.
   *
   * @param int $id Named configuration ID
   * @return array<int, EntityInterface>
   */
  public function storedScopes(int $id): array
  {
    return $this->Oa4mpScopes->find()
      ->where(['oa4mp_named_config_id' => $id])
      ->orderBy(['id' => 'ASC'])
      ->all()
      ->toList();
  }

  /**
   * Save a Named configuration and make its scopes exactly the ones given,
   * in one transaction. A scope already stored keeps its row; the others are
   * added or deleted. Every scope is checked before anything is written, and
   * a refused scope is reported as an error on the additional_scopes field.
   *
   * @param EntityInterface    $config The Named configuration, already patched
   * @param array<int, string> $scopes The scopes it is to have
   * @return bool                      true if everything was saved
   */
  public function saveWithScopes(EntityInterface $config, array $scopes): bool
  {
    $scopesTable = $this->Oa4mpScopes;
    $stored = [];

    if (!$config->isNew()) {
      $stored = $this->storedScopes(id: (int)$config->get('id'));
    }

    $storedNames = array_map(fn($row) => $row->scope, $stored);
    $added = [];

    foreach (array_values(array_diff($scopes, $storedNames)) as $scope) {
      $row = $scopesTable->newEntity(['scope' => $scope], ['validate' => 'namedConfig']);

      foreach ($row->getError('scope') as $message) {
        $config->setError('additional_scopes', [$scope . ': ' . $message]);
      }

      $added[] = $row;
    }

    if ($config->hasErrors()) {
      return false;
    }

    return (bool)$this->getConnection()->transactional(function () use ($config, $scopes, $stored, $added): bool {
      if (!$this->save($config, ['atomic' => false])) {
        return false;
      }

      foreach ($stored as $row) {
        if (!in_array($row->scope, $scopes, true)) {
          $this->Oa4mpScopes->deleteOrFail($row, ['atomic' => false]);
        }
      }

      foreach ($added as $row) {
        $row->set('oa4mp_named_config_id', $config->get('id'), ['guard' => false]);
        $this->Oa4mpScopes->saveOrFail($row, ['atomic' => false]);
      }

      return true;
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
