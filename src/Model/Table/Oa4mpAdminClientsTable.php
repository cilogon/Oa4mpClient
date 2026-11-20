<?php
/**
 * COmanage Registry Oa4mpClient Plugin Admin Clients Table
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
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * Admin clients, the plugin's Server entry point. Every other plugin table
 * hangs below this one, so Registry finds the CO of any plugin record through
 * the core Server row, and deleting the Server row deletes everything below
 * it.
 *
 * Plugin records are kept out of Registry's CO cloning: a cloned Admin client
 * would manage the same OA4MP clients as the original. Cloning a Server saves
 * its entry point record first, with the save option "clone", and an
 * application rule refuses that save, so the cloned Server is rolled back
 * before Registry reaches the tables below it.
 */
class Oa4mpAdminClientsTable extends Table
{
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  /**
   * The fields an Admin client needs before it can reach an OA4MP server:
   * the server address and the credentials.
   */
  public const CONFIGURED_FIELDS = ['serverurl', 'admin_identifier', 'secret'];

  /**
   * The settings a platform administrator enters on the Admin client page.
   * The manage group is set on the delegate page instead.
   */
  public const SETTINGS_FIELDS = [
    'mail',
    'serverurl',
    'issuer',
    'admin_identifier',
    'secret',
    'qdl_claim_source',
  ];

  /**
   * The delete option the plugin's own delete action passes when it deletes
   * an Admin client's Server row. The delete rule the plugin adds to core's
   * Servers table refuses any other delete of that row.
   */
  public const DELETE_OPTION = 'oa4mpAdminClientDelete';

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

    $this->belongsTo('Servers');
    $this->belongsTo('ManageGroups')
      ->setClassName('Groups')
      ->setForeignKey('manage_group_id')
      ->setProperty('manage_group');

    // OIDC clients come before Named configurations, which they may point at,
    // so a cascading delete removes the clients first.
    $this->hasMany('Oa4mpClient.Oa4mpOidcClients')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasMany('Oa4mpClient.Oa4mpNamedConfigs')
      ->setDependent(true)
      ->setCascadeCallbacks(true);
    $this->hasOne('Oa4mpClient.Oa4mpDefaultDynamoConfigs')
      ->setDependent(true)
      ->setCascadeCallbacks(true);

    $this->setDisplayField('id');

    $this->setPrimaryLink('server_id');
    $this->setRequiresCO(true);
    // The index lists Admin clients across every CO, for the platform menu.
    $this->setAllowEmptyCO(true);
    $this->setAllowEmptyPrimaryLink(['index']);
    $this->setAllowLookupPrimaryLink(['delegate']);
    $this->setIndexContains(['Servers' => ['Cos']]);

    // The role resolver answers every question. An Admin client is created
    // by adding a Server of this type on core's Servers page, so the plugin
    // has no add page. The REST API gets no permissions at all.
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

      foreach (['delegate', 'delete', 'edit', 'view'] as $action) {
        // Registry asks with id 0 for a page about no particular record.
        $entity[$action] = !empty($id)
          && $resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: $action, id: $id);
      }

      return [
        'entity' => $entity,
        'table' => [
          'add' => false,
          'index' => $resolver->allows(subject: RoleResolver::ADMIN_CLIENT, action: 'index'),
        ],
      ];
    });
  }

  /**
   * Find the Admin clients that are configured, the only ones offered when
   * an OIDC client is added.
   *
   * @param SelectQuery $query Query
   * @return SelectQuery
   */
  public function findConfigured(SelectQuery $query): SelectQuery
  {
    foreach (self::CONFIGURED_FIELDS as $field) {
      $query->where([
        $this->aliasField($field) . ' IS NOT' => null,
        $this->aliasField($field) . ' !=' => '',
      ]);
    }

    return $query;
  }

  /**
   * An Admin client with what the OA4MP server calls need, the shape
   * EntityAdapter::adminClient() takes: its core Server row, its Named
   * configurations with their scopes, and its DynamoDB Default
   * configuration, each list oldest first.
   *
   * @param int $id Admin client ID
   * @return EntityInterface
   * @throws \Cake\Datasource\Exception\RecordNotFoundException
   */
  public function getForServer(int $id): EntityInterface
  {
    return $this->get($id, contain: [
      'Servers',
      'Oa4mpDefaultDynamoConfigs',
      'Oa4mpNamedConfigs' => fn(SelectQuery $q): SelectQuery => $q
        ->contain([
          'Oa4mpScopes' => fn(SelectQuery $s): SelectQuery => $s->orderBy(['Oa4mpScopes.id' => 'ASC']),
        ])
        ->orderBy(['Oa4mpNamedConfigs.id' => 'ASC']),
    ]);
  }

  /**
   * The configured Admin clients of a CO, the ones a new OIDC client may be
   * created under, as id => "Server description - issuer".
   *
   * @param int $coId CO ID
   * @return array<int, string>
   */
  public function configuredOptions(int $coId): array
  {
    $options = [];

    $adminClients = $this->find('configured')
      ->contain(['Servers'])
      ->where(['Servers.co_id' => $coId])
      ->orderBy([$this->aliasField('id') => 'ASC'])
      ->all();

    foreach ($adminClients as $adminClient) {
      $options[(int)$adminClient->id] = $adminClient->server->description . ' - ' . $adminClient->issuer;
    }

    return $options;
  }

  /**
   * The number of OIDC clients an Admin client manages.
   *
   * @param int $id Admin client ID
   * @return int
   */
  public function oidcClientCount(int $id): int
  {
    return $this->Oa4mpOidcClients->find()
      ->where(['oa4mp_admin_client_id' => $id])
      ->count();
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpAdminClient-1 An Admin client is never written by Registry's
    // CO cloning, which passes the save option "clone". Refusing the save
    // makes the clone of its Server row fail as a whole, so no plugin record
    // reaches the new CO.
    $rules->add(
      [$this, 'ruleNotCloned'],
      'notCloned',
      ['errorField' => 'server_id']
    );

    return $rules;
  }

  /**
   * Application rule: the save is not part of Registry's CO cloning.
   *
   * @param EntityInterface      $entity  Entity being saved
   * @param array<string, mixed> $options Save options
   * @return bool|string                  true, or the reason the save is refused
   */
  public function ruleNotCloned(EntityInterface $entity, array $options): bool|string
  {
    if (!empty($options['clone'])) {
      return __d('oa4mp_client', 'error.Oa4mpAdminClients.clone');
    }

    return true;
  }

  /**
   * Set validation rules.
   *
   * Registry creates an Admin client as a bare record holding only its
   * Server link when a Server of this type is added, so the settings are
   * not required on create. An Admin client without them counts as not
   * configured. A setting that is given may not be blank.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  public function validationDefault(Validator $validator): Validator
  {
    $schema = $this->getSchema();

    $validator->add('server_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->requirePresence('server_id', 'create');
    $validator->notEmptyString('server_id');

    $validator->add('manage_group_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->allowEmptyString('manage_group_id');

    foreach (['serverurl', 'issuer'] as $field) {
      $validator->add($field, [
        'url' => [
          'rule' => 'url',
          'message' => __d('oa4mp_client', 'error.url'),
        ],
      ]);
      $this->registerStringValidation($validator, $schema, $field, true, validateInput: false);
    }

    foreach (['admin_identifier', 'secret', 'qdl_claim_source'] as $field) {
      $this->registerStringValidation($validator, $schema, $field, true, validateInput: false);
    }

    $this->registerStringValidation($validator, $schema, 'qdl_claim_process', false, validateInput: false);

    $validator->add('mail', [
      'content' => ['rule' => 'email'],
    ]);
    $this->registerStringValidation($validator, $schema, 'mail', false, validateInput: false);

    return $validator;
  }

  /**
   * Validation for the Admin client page: no setting on the page may be
   * blank, as in release 7.0.0. The page always submits every setting except
   * a stored secret that was left blank, which keeps its value.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  public function validationConfigure(Validator $validator): Validator
  {
    $validator = $this->validationDefault($validator);

    foreach (self::SETTINGS_FIELDS as $field) {
      $validator->notEmptyString($field);
    }

    return $validator;
  }
}
