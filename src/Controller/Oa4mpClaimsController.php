<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claims Controller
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

namespace Oa4mpClient\Controller;

use App\Controller\StandardPluginController;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\ClaimSources;
use Oa4mpClient\Lib\Oa4mp\ClientState;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Model\Table\Oa4mpClaimsTable;
use ReflectionClass;

/**
 * The Claims tab of an OIDC client: list, add, edit and delete the claims it
 * releases, each mapped from a Registry value, with constraints on which
 * values. Ported from the DynamoDB path of Oa4mpClientClaimsController in
 * release 7.0.0; claims are read from DynamoDB only.
 *
 * The editor offers the claim sources ClaimSources says the running
 * Registry can supply, and the constraint choices of the client's CO. A
 * stored claim whose source is no longer offered stays listed and can be
 * deleted, but not saved again with that source.
 *
 * Every write follows ServerWriteTrait: trim, validate locally, call OA4MP,
 * save locally. Release 7.0.0 called OA4MP before checking a claim; here a
 * claim the local checks refuse, a constraint without a value, or the
 * client's reserved key claim name never reaches the server. A Claim's
 * client is the one the stored Claim belongs to, or for the list and add
 * pages the client the request names; the constraint rows a save writes are
 * the Claim's own, never ones the form names (cilogon/Oa4mpClient#56).
 *
 * A public client cannot carry a cfg, and a Named configuration supplies the
 * Claims of the client it is applied to, so for either the tab is hidden and
 * every page of it refused.
 */
class Oa4mpClaimsController extends StandardPluginController
{
  use \Oa4mpClient\Lib\Traits\ClientTabTrait;
  use \Oa4mpClient\Lib\Traits\ExplicitSaveTrait;
  use \Oa4mpClient\Lib\Traits\ServerWriteTrait;

  /**
   * Pagination for the index.
   *
   * @var array<string, mixed>
   */
  protected array $paginate = [
    'order' => [
      'Oa4mpClaims.id' => 'asc',
    ],
  ];

  /**
   * The Registry type attribute whose types a "type" constraint of each
   * source offers. SSH key types come from the SshKeyAuthenticator plugin.
   */
  private const TYPE_ATTRIBUTES = [
    'EmailAddress' => 'EmailAddresses.type',
    'Identifier' => 'Identifiers.type',
    'Name' => 'Names.type',
  ];

  /**
   * The SSH key types of the SshKeyAuthenticator plugin.
   */
  private const SSH_KEY_TYPE_ENUM = '\SshKeyAuthenticator\Lib\Enum\SshKeyTypeEnum';

  /**
   * Callback run prior to the request render: name the client in the
   * breadcrumbs, tell the tab bar about the client, and title the pages
   * after it.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null
   */
  public function beforeRender(EventInterface $event): ?\Cake\Http\Response
  {
    $link = $this->getPrimaryLink(true);
    $client = null;

    if (($link->attr ?? null) === 'oa4mp_oidc_client_id' && !empty($link->value)) {
      $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');
      $client = $clients->get((int)$link->value);

      $this->set('vv_bc_parent_obj', $client);
      $this->set('vv_bc_parent_displayfield', $clients->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $clients->getPrimaryKey());
      $this->set('vv_tab_public_client', (bool)$client->get('public_client'));
      $this->set('vv_tab_named_config_applied', !empty($client->get('oa4mp_named_config_id')));
    }

    $response = parent::beforeRender($event);

    $action = $this->request->getParam('action');

    if ($client !== null && in_array($action, ['add', 'edit', 'index'], true)) {
      $this->set('vv_title', __d('oa4mp_client', 'operation.Oa4mpClaims.' . $action, [$client->get('name')]));
    }

    return $response;
  }

  /**
   * List a client's Claims, once the client is known to match the server's
   * copy. Without a DynamoDB configuration the page says so and offers no
   * Claim.
   *
   * @return Response|null
   */
  public function index(): ?Response
  {
    [$client, $adminClient] = $this->tabClient();

    $refused = $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

    if ($redirect !== null) {
      return $redirect;
    }

    $this->set('vv_has_dynamo_config', $this->hasDynamoConfig(client: $client, adminClient: $adminClient));
    $this->set('vv_source_labels', $this->sourceLabels(sources: $this->claimSources()));

    parent::index();

    return null;
  }

  /**
   * Add a Claim to a client.
   *
   * @return Response|null
   */
  public function add(): ?Response
  {
    $refused = $this->refuseOtherClient();

    if ($refused !== null) {
      return $refused;
    }

    [$client, $adminClient] = $this->tabClient();

    $refused = $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    if (!$this->hasDynamoConfig(client: $client, adminClient: $adminClient)) {
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpClaims.no_dynamo_config'));

      return $this->redirectToTab(clientId: (int)$client->get('id'));
    }

    $table = $this->Oa4mpClaims;
    $claim = $table->newEmptyEntity();
    $claim->set('oa4mp_oidc_client_id', (int)$client->get('id'), ['guard' => false]);
    $sources = $this->claimSources();
    $types = $this->typeChoices(coId: (int)$adminClient->get('server')->get('co_id'), sources: $sources);
    $reserved = ClientState::reservedClaimName(
      data: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
    );

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);

      return $redirect ?? $this->renderClaimForm(
        claim: $claim,
        action: 'add',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: []
      );
    }

    $this->logPostedRowId(storedId: null);

    [$claim, $values] = $this->patchClaim(claim: $claim, sources: $sources, types: $types, reserved: $reserved);

    if ($claim->hasErrors()) {
      $this->flashErrors($claim);

      return $this->renderClaimForm(
        claim: $claim,
        action: 'add',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: $values
      );
    }

    [$constraints, $removed] = $this->constraintRecords(
      source: (string)$claim->get('source_model'),
      values: $values,
      stored: []
    );
    $claim->set('oa4mp_claim_constraints', $constraints);

    $edited = clone $client;
    $edited->set('oa4mp_claims', array_merge($this->storedClaims(client: $client), [$claim]));

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => $this->saveClaim(claim: $claim, constraints: $constraints, removed: $removed),
      success: 'result.Oa4mpClaims.added',
      repair: 'error.Oa4mpClaims.add.save',
      form: fn(): ?Response => $this->renderClaimForm(
        claim: $claim,
        action: 'add',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: $values
      )
    );
  }

  /**
   * Edit one of a client's Claims.
   *
   * @param string $id Claim ID
   * @return Response|null
   */
  public function edit(string $id): ?Response
  {
    [$claim, $client, $adminClient] = $this->storedClaim(id: (int)$id);

    $refused = $this->refuseClaimOfOtherClient(claim: $claim, client: $client)
      ?? $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $sources = $this->claimSources();
    $types = $this->typeChoices(coId: (int)$adminClient->get('server')->get('co_id'), sources: $sources);
    $reserved = ClientState::reservedClaimName(
      data: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
    );
    $stored = $claim->get('oa4mp_claim_constraints') ?? [];

    if (!$this->request->is(['post', 'put'])) {
      $redirect = $this->requireInSync(client: $client, adminClient: $adminClient);
      $values = [];

      foreach ($stored as $constraint) {
        $values[(string)$constraint->get('constraint_field')] = (string)$constraint->get('constraint_value');
      }

      return $redirect ?? $this->renderClaimForm(
        claim: $claim,
        action: 'edit',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: $values
      );
    }

    $this->logPostedRowId(storedId: (int)$claim->get('id'));

    [$claim, $values] = $this->patchClaim(claim: $claim, sources: $sources, types: $types, reserved: $reserved);

    if ($claim->hasErrors()) {
      $this->flashErrors($claim);

      return $this->renderClaimForm(
        claim: $claim,
        action: 'edit',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: $values
      );
    }

    [$constraints, $removed] = $this->constraintRecords(
      source: (string)$claim->get('source_model'),
      values: $values,
      stored: $stored
    );
    $claim->set('oa4mp_claim_constraints', $constraints);

    $claims = [];

    foreach ($this->storedClaims(client: $client) as $c) {
      $claims[] = (int)$c->get('id') === (int)$claim->get('id') ? $claim : $c;
    }

    $edited = clone $client;
    $edited->set('oa4mp_claims', $claims);

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => $this->saveClaim(claim: $claim, constraints: $constraints, removed: $removed),
      success: 'result.Oa4mpClaims.updated',
      repair: 'error.Oa4mpClaims.edit.save',
      form: fn(): ?Response => $this->renderClaimForm(
        claim: $claim,
        action: 'edit',
        sources: $sources,
        types: $types,
        reserved: $reserved,
        values: $values
      )
    );
  }

  /**
   * Delete one of a client's Claims, whatever its source.
   *
   * @param string $id Claim ID
   * @return Response|null
   */
  public function delete($id): ?Response
  {
    $this->request->allowMethod(['post', 'delete']);

    [$claim, $client, $adminClient] = $this->storedClaim(id: (int)$id);

    $refused = $this->refuseClaimOfOtherClient(claim: $claim, client: $client)
      ?? $this->refuseClient(client: $client);

    if ($refused !== null) {
      return $refused;
    }

    $edited = clone $client;
    $edited->set('oa4mp_claims', array_values(array_filter(
      $this->storedClaims(client: $client),
      fn(EntityInterface $c): bool => (int)$c->get('id') !== (int)$claim->get('id')
    )));

    return $this->writeAfterServer(
      client: $client,
      adminClient: $adminClient,
      curData: EntityAdapter::clientData(client: $client, adminClient: $adminClient),
      newData: EntityAdapter::clientData(client: $edited, adminClient: $adminClient),
      write: fn(): bool => (bool)$this->Oa4mpClaims->delete($claim, ['atomic' => false]),
      success: 'result.Oa4mpClaims.deleted',
      repair: 'error.Oa4mpClaims.delete.save',
      form: fn(): ?Response => $this->redirectToTab(clientId: (int)$client->get('id'))
    );
  }

  /**
   * Refuse a client the tab does not apply to: one with a Named
   * configuration applied, which supplies its Claims, and a public client,
   * which cannot carry a cfg. Nothing is sent or saved.
   *
   * @param EntityInterface $client The client
   * @return Response|null          A redirect when the client is refused, otherwise null
   */
  private function refuseClient(EntityInterface $client): ?Response
  {
    return $this->refuseWhileNamedConfigApplied(client: $client)
      ?? $this->refusePublicClient(client: $client, message: 'error.Oa4mpClaims.public_client');
  }

  /**
   * Refuse a request for a stored Claim whose address or form names a
   * different client than the one the Claim belongs to. The permission
   * check judged the Claim by its own client, so the request was not made
   * from that client's pages; nothing is changed.
   *
   * @param EntityInterface $claim  The stored Claim
   * @param EntityInterface $client The client it belongs to
   * @return Response|null          A redirect when the request is refused, otherwise null
   */
  private function refuseClaimOfOtherClient(EntityInterface $claim, EntityInterface $client): ?Response
  {
    $named = [
      $this->request->getQuery('oa4mp_oidc_client_id'),
      $this->request->is(['post', 'put']) ? $this->request->getData('oa4mp_oidc_client_id') : null,
    ];

    foreach ($named as $value) {
      if ($value === null || $value === '' || (is_scalar($value) && (string)$value === (string)$client->get('id'))) {
        continue;
      }

      $this->llog('error', 'Oa4mpClient: a request to ' . $this->getName() . '::'
        . $this->request->getParam('action') . ' for Claim ' . $claim->get('id') . ' of OIDC client '
        . $client->get('id') . ' named client ' . (is_scalar($value) ? substr((string)$value, 0, 32) : '?')
        . '; nothing was changed');
      $this->Flash->error(__d('oa4mp_client', 'error.Oa4mpClaims.not_client_claim'));

      return $this->redirectToClientIndex(coId: $this->getCOID());
    }

    return null;
  }

  /**
   * A stored Claim with its constraints, oldest first, the client it
   * belongs to, and that client's Admin client, both loaded for the OA4MP
   * server.
   *
   * @param int $id Claim ID
   * @return array{0: EntityInterface, 1: EntityInterface, 2: EntityInterface}
   */
  private function storedClaim(int $id): array
  {
    $claim = $this->Oa4mpClaims->get($id, contain: [
      'Oa4mpClaimConstraints' => fn(SelectQuery $q): SelectQuery => $q
        ->orderBy(['Oa4mpClaimConstraints.id' => 'ASC']),
    ]);
    $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');
    $client = $clients->getForServer((int)$claim->get('oa4mp_oidc_client_id'));

    return [
      $claim,
      $client,
      $clients->Oa4mpAdminClients->getForServer((int)$client->get('oa4mp_admin_client_id')),
    ];
  }

  /**
   * The client's stored Claims, as loaded for the server.
   *
   * @param EntityInterface $client The client
   * @return array<int, EntityInterface>
   */
  private function storedClaims(EntityInterface $client): array
  {
    $claims = $client->get('oa4mp_claims');

    return is_array($claims) ? array_values($claims) : [];
  }

  /**
   * Whether the client has a DynamoDB configuration to read claims with:
   * its own, or its Admin client's Default configuration, resolved the way
   * the marshaller resolves it.
   *
   * @param EntityInterface $client      The client
   * @param EntityInterface $adminClient Its Admin client
   * @return bool
   */
  private function hasDynamoConfig(EntityInterface $client, EntityInterface $adminClient): bool
  {
    $config = ClientState::resolveDynamoConfig(
      data: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
    );

    return !empty($config['aws_region']);
  }

  /**
   * The claim sources the running Registry can supply.
   *
   * @return ClaimSources
   */
  private function claimSources(): ClaimSources
  {
    $active = $this->fetchTable('Plugins')->find('active')
      ->all()
      ->extract('plugin')
      ->toList();

    return ClaimSources::running(contract: CfgContract::shipped(), activePlugins: $active);
  }

  /**
   * The types a "type" constraint offers, by source: the CO's active types
   * for email addresses, identifiers and names, and the SSH key types, each
   * as value => label.
   *
   * @param int          $coId    CO ID
   * @param ClaimSources $sources The sources offered
   * @return array<string, array<string, string>>
   */
  private function typeChoices(int $coId, ClaimSources $sources): array
  {
    $choices = [];
    $types = $this->fetchTable('Types');

    foreach (self::TYPE_ATTRIBUTES as $source => $attribute) {
      $choices[$source] = [];

      $found = $types->find()
        ->where([
          'Types.co_id' => $coId,
          'Types.attribute' => $attribute,
          'Types.status' => SuspendableStatusEnum::Active,
        ])
        ->orderBy(['Types.display_name' => 'ASC'])
        ->all();

      foreach ($found as $type) {
        $choices[$source][(string)$type->get('value')] = (string)$type->get('display_name');
      }
    }

    $choices['SshKey'] = [];

    if ($sources->offers(source: 'SshKey') && class_exists(self::SSH_KEY_TYPE_ENUM)) {
      foreach ((new ReflectionClass(self::SSH_KEY_TYPE_ENUM))->getConstants() as $name => $value) {
        $choices['SshKey'][(string)$value] = (string)$name;
      }
    }

    return $choices;
  }

  /**
   * The label of every source, offered or not, as the list and the form
   * show it.
   *
   * @param ClaimSources $sources The sources offered
   * @return array<string, string>
   */
  private function sourceLabels(ClaimSources $sources): array
  {
    $labels = [];

    foreach (ClaimSources::known() as $source) {
      $labels[$source] = $sources->offers(source: $source)
        ? __d('oa4mp_client', 'enumeration.ClaimSource.' . $source)
        : __d('oa4mp_client', 'enumeration.ClaimSource.unavailable', [
          __d('oa4mp_client', 'enumeration.ClaimSource.' . $source),
        ]);
    }

    return $labels;
  }

  /**
   * Copy the posted settings onto a Claim, trimmed, and check them, with the
   * posted constraints of the chosen source, before anything is sent to the
   * server.
   *
   * @param EntityInterface                    $claim    The Claim
   * @param ClaimSources                       $sources  The sources offered
   * @param array<string, array<string, string>> $types  The types offered, by source
   * @param string|null                        $reserved The client's reserved claim name
   * @return array{0: EntityInterface, 1: array<string, string>} The patched Claim, and
   *         the posted constraint values by constraint_field
   */
  private function patchClaim(
    EntityInterface $claim,
    ClaimSources $sources,
    array $types,
    ?string $reserved
  ): array {
    $claim = $this->patchSettings(entity: $claim, fields: Oa4mpClaimsTable::SETTINGS_FIELDS, secrets: []);

    // An optional setting left empty is stored as none, as release 7.0.0
    // stored it, and a delimiter applies only to a delimited string.
    foreach (Oa4mpClaimsTable::SETTINGS_FIELDS as $field) {
      if ($claim->get($field) === '') {
        $claim->set($field, null);
      }
    }

    if ($claim->get('claim_multiple_value_serialization') !== 'delimited_string') {
      $claim->set('claim_value_string_serialization_delimiter', null);
    }

    $source = (string)$claim->get('source_model');
    $posted = $this->request->getData('constraints');
    $values = [];

    if (is_array($posted) && is_array($posted[$source] ?? null)) {
      foreach ($posted[$source] as $field => $value) {
        $values[(string)$field] = is_scalar($value) ? trim((string)$value) : '';
      }
    }

    $typeValues = array_map(fn(array $choices): array => array_map('strval', array_keys($choices)), $types);
    $problems = $sources->problems(claim: $claim->toArray(), constraints: $values, types: $typeValues);

    foreach ($problems as $field => [$key, $params]) {
      $claim->setError(str_starts_with($field, 'constraints.') ? 'constraints' : $field, [
        __d('oa4mp_client', $key, array_map(
          fn(string $param): string => $this->constraintLabel(source: $source, field: $param),
          $params
        )),
      ]);
    }

    // The DynamoDB claims script keeps the original value of the client's
    // key claim under this name, so a claim of that name is refused before
    // it is sent (cilogon/Oa4mpClient#67). The comparison is exact, case
    // included, as the script's is.
    if ($reserved !== null && $claim->get('claim_name') === $reserved) {
      $claim->setError('claim_name', [__d('oa4mp_client', 'error.Oa4mpClaims.reserved_name', [$reserved])]);
    }

    return [$claim, $values];
  }

  /**
   * The label of a constraint field of a source, for a message; any other
   * value is returned as it is.
   *
   * @param string $source The source_model value
   * @param string $field  The constraint_field, or another message parameter
   * @return string
   */
  private function constraintLabel(string $source, string $field): string
  {
    if (!isset(ClaimSources::constraints(source: $source)[$field])) {
      return $field;
    }

    return __d('oa4mp_client', 'field.Oa4mpClaims.constraint.' . $source . '.' . $field);
  }

  /**
   * The constraint records a Claim is saved with, in the order the source
   * sends its constraints, and the stored ones no longer needed. A stored
   * constraint of the Claim is reused in its place, so its row keeps its id;
   * no row the form names is ever used.
   *
   * @param string                       $source The source_model value
   * @param array<string, string>        $values The posted constraint values, checked
   * @param array<int, EntityInterface>  $stored The Claim's stored constraints, oldest first
   * @return array{0: array<int, EntityInterface>, 1: array<int, EntityInterface>}
   */
  private function constraintRecords(string $source, array $values, array $stored): array
  {
    $table = $this->Oa4mpClaims->Oa4mpClaimConstraints;
    $records = [];

    foreach (array_keys(ClaimSources::constraints(source: $source)) as $field) {
      if (!array_key_exists($field, $values)) {
        continue;
      }

      $data = ['constraint_field' => $field, 'constraint_value' => $values[$field]];
      $options = ['accessibleFields' => ['constraint_field' => true, 'constraint_value' => true]];
      $reuse = $stored[count($records)] ?? null;

      $records[] = $reuse instanceof EntityInterface
        ? $table->patchEntity($table->get($reuse->get('id')), $data, $options)
        : $table->newEntity($data, $options);
    }

    return [$records, array_slice($stored, count($records))];
  }

  /**
   * Write a Claim and its constraints, and delete the constraints it no
   * longer has. Run inside the transaction ClientTabTrait opens, after the
   * server accepted.
   *
   * @param EntityInterface             $claim       The Claim
   * @param array<int, EntityInterface> $constraints Its constraints
   * @param array<int, EntityInterface> $removed     Stored constraints to delete
   * @return bool                                    Whether everything was written
   */
  private function saveClaim(EntityInterface $claim, array $constraints, array $removed): bool
  {
    $table = $this->Oa4mpClaims;

    if (!$table->save($claim, ['atomic' => false, 'associated' => false])) {
      return false;
    }

    foreach ($constraints as $constraint) {
      $constraint->set('oa4mp_claim_id', (int)$claim->get('id'), ['guard' => false]);

      if (!$table->Oa4mpClaimConstraints->save($constraint, ['atomic' => false])) {
        return false;
      }
    }

    foreach ($removed as $constraint) {
      if (!$table->Oa4mpClaimConstraints->delete($constraint, ['atomic' => false])) {
        return false;
      }
    }

    return true;
  }

  /**
   * Render the Claim form: Registry's standard page, with the plugin's own
   * form in place of the standard one (see templates/Oa4mpClaims).
   *
   * @param EntityInterface                    $claim    The Claim
   * @param string                             $action   add or edit
   * @param ClaimSources                       $sources  The sources offered
   * @param array<string, array<string, string>> $types  The types offered, by source
   * @param string|null                        $reserved The client's reserved claim name
   * @param array<string, string>              $values   Constraint values by constraint_field
   * @return Response|null
   */
  private function renderClaimForm(
    EntityInterface $claim,
    string $action,
    ClaimSources $sources,
    array $types,
    ?string $reserved,
    array $values
  ): ?Response {
    $this->set('vv_offered_sources', $sources->offered());
    $this->set('vv_source_labels', $this->sourceLabels(sources: $sources));
    $this->set('vv_type_choices', $types);
    $this->set('vv_reserved_claim_name', $reserved);
    $this->set('vv_constraint_values', $values);

    return $this->renderForm($claim, $action);
  }
}
