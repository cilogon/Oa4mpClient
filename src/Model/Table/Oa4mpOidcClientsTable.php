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

use App\Controller\Component\RegistryAuthComponent;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * OIDC clients, each managed on the OA4MP server through its Admin client.
 * Every setting of a client is a row in a table below this one.
 *
 * The index is the one landing page for every role: it lists the clients of
 * one CO, across its Admin clients, and only those the person viewing it may
 * open, as in release 7.0.0.
 */
class Oa4mpOidcClientsTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;

  /**
   * The settings the client's own page edits. The client type, its Admin
   * client and its OA4MP identifier are fixed once the client exists.
   */
  public const SETTINGS_FIELDS = [
    'name',
    'home_url',
  ];

  /**
   * The settings the add page takes for the client itself, besides the
   * Admin client it is created under.
   */
  public const ADD_FIELDS = [
    'name',
    'home_url',
    'public_client',
  ];

  /**
   * The associations a client is loaded with for the OA4MP server: every
   * setting the engine marshals and compares.
   */
  public const SERVER_CONTAIN = [
    'Oa4mpAccessControls',
    'Oa4mpAccessTokens',
    'Oa4mpAuthorizations',
    'Oa4mpRefreshTokens',
    'Oa4mpNamedConfigs',
    'Oa4mpDynamoConfigs',
  ];

  /**
   * The one-to-many settings, each loaded oldest first, as Registry 4 did.
   */
  public const SERVER_CONTAIN_ORDERED = [
    'Oa4mpEmailAddresses',
    'Oa4mpScopes',
    'Oa4mpCallbacks',
  ];

  /**
   * The ids of the clients the current index may list, or null before the
   * controller has set them. See filterIndexByCO().
   *
   * @var array<int, int>|null
   */
  private ?array $indexClientIds = null;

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
    // The index lists the clients of a CO across its Admin clients, and the
    // add page offers the CO's Admin clients, so both take the CO from the
    // co_id query parameter when no Admin client is named.
    $this->setAllowEmptyPrimaryLink(['add', 'index']);
    // The Named configuration page is addressed by the client, as edit is.
    $this->setAllowLookupPrimaryLink(['namedConfig']);
    $this->setIndexContains(['Oa4mpAdminClients' => ['Servers']]);

    $this->setTrimmedFields([
      'home_url',
    ]);

    // The role resolver answers every question. The CO of a page about no
    // particular client is the request's CO. The REST API gets no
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
      $coId = $auth->getController()->getCOID();
      $entity = [];

      foreach (['delete', 'edit', 'view'] as $action) {
        // Registry asks with id 0 for a page about no particular record.
        $entity[$action] = !empty($id)
          && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: $action, id: $id);
      }

      // Choosing a client's Named configuration is one of the settings
      // edited on the client's own tabs.
      $entity['namedConfig'] = !empty($id)
        && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'manage', id: $id);

      return [
        'entity' => $entity,
        'table' => [
          'add' => $coId !== null
            && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'add', coId: $coId),
          'index' => $coId !== null
            && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'index', coId: $coId),
        ],
      ];
    });
  }

  /**
   * Restrict the index to the clients of a CO that the person viewing it may
   * open. Registry's index calls this with the request's CO. Until the
   * controller names the clients with setIndexClientIds() the index lists
   * none, so a missing call never shows a client the person may not open.
   *
   * @param SelectQuery $query Query
   * @param int|null    $coId  CO ID
   * @return SelectQuery
   */
  public function filterIndexByCO(SelectQuery $query, ?int $coId): SelectQuery
  {
    $ids = $coId === null ? [] : array_values(array_intersect(
      $this->indexClientIds ?? [],
      $this->clientIdsInCo(coId: $coId)
    ));

    if (empty($ids)) {
      return $query->where(['1 = 0']);
    }

    return $query->where([$this->aliasField('id') . ' IN' => $ids]);
  }

  /**
   * Name the clients the current index may list.
   *
   * @param array<int, int> $ids OIDC client IDs
   * @return void
   */
  public function setIndexClientIds(array $ids): void
  {
    $this->indexClientIds = array_map('intval', $ids);
  }

  /**
   * The ids of the OIDC clients of every Admin client in a CO.
   *
   * @param int $coId CO ID
   * @return array<int, int>
   */
  public function clientIdsInCo(int $coId): array
  {
    $serverIds = $this->Oa4mpAdminClients->Servers->find()
      ->select(['id'])
      ->where(['co_id' => $coId])
      ->all()
      ->extract('id')
      ->toList();

    if (empty($serverIds)) {
      return [];
    }

    return $this->find()
      ->select([$this->aliasField('id')])
      ->innerJoinWith('Oa4mpAdminClients')
      ->where(['Oa4mpAdminClients.server_id IN' => $serverIds])
      ->all()
      ->extract('id')
      ->map(fn($id): int => (int)$id)
      ->toList();
  }

  /**
   * A stored client with every setting the OA4MP server is sent, the shape
   * EntityAdapter::clientData() takes. The one-to-many settings are loaded
   * oldest first, and each claim with its constraints.
   *
   * @param int $id OIDC client ID
   * @return EntityInterface
   * @throws \Cake\Datasource\Exception\RecordNotFoundException
   */
  public function getForServer(int $id): EntityInterface
  {
    $contain = self::SERVER_CONTAIN;

    foreach (self::SERVER_CONTAIN_ORDERED as $association) {
      $contain[$association] = fn(SelectQuery $q): SelectQuery => $q->orderBy([$association . '.id' => 'ASC']);
    }

    $contain['Oa4mpClaims'] = fn(SelectQuery $q): SelectQuery => $q
      ->contain([
        'Oa4mpClaimConstraints' => fn(SelectQuery $c): SelectQuery => $c
          ->orderBy(['Oa4mpClaimConstraints.id' => 'ASC']),
      ])
      ->orderBy(['Oa4mpClaims.id' => 'ASC']);

    return $this->get($id, contain: $contain);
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
