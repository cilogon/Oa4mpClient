<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claims Controller Test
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

namespace Oa4mpClient\Test\TestCase\Controller;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Datasource\EntityInterface;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Lib\Oa4mp\ClaimSources;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Model\Table\Oa4mpClaimsTable;
use Oa4mpClient\Test\TestCase\Support\OidcClientPagesTrait;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;

/**
 * The Claims tab and the DynamoDB configuration tab of an OIDC client. Each
 * save follows the write order of release 7.0.0 (validate locally, call
 * OA4MP, save locally), offers only the claim sources the running Registry
 * can supply and the constraint choices of the client's CO, and takes its
 * rows from the stored records. Every OA4MP call goes to a fake transport.
 */
class Oa4mpClaimsControllerTest extends TestCase
{
  use IntegrationTestTrait;
  use OidcClientPagesTrait;
  use RegistryRecordsTrait;

  /**
   * The CO the tests work in.
   */
  private int $coId;

  /**
   * An administrator of the CO.
   */
  private string $coAdmin;

  /**
   * The Admin client the tests' clients belong to.
   */
  private EntityInterface $adminClient;

  /**
   * The status the SSH key plugin had before a test changed it, or null.
   */
  private ?string $sshPluginStatus = null;

  /**
   * Set up the CO, its administrator, an Admin client, and the pages.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->setUpPages();

    $this->coId = $this->createCo();
    $this->coAdmin = $this->login('co-admin');
    $this->createPerson(coId: $this->coId, login: $this->coAdmin, groupIds: [$this->adminsGroupId(coId: $this->coId)]);
    $this->adminClient = $this->configuredAdminClient(coId: $this->coId);

    $this->signIn($this->coAdmin);
  }

  /**
   * Stop reporting Unix cluster conditions, restore the SSH key plugin, and
   * tear down the pages.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    ClaimSources::reportUnixCluster(null);

    if ($this->sshPluginStatus !== null) {
      $this->getTableLocator()->get('Plugins')->updateAll(
        ['status' => $this->sshPluginStatus],
        ['plugin' => ClaimSources::SSH_KEY_PLUGIN]
      );
    }

    $this->tearDownPages();

    parent::tearDown();
  }

  /**
   * The address of a page of the Claims tab.
   *
   * @param string   $action   index, add, edit or delete
   * @param int      $clientId OIDC client ID, named in the query
   * @param int|null $claimId  Claim ID
   * @return string
   */
  private function claims(string $action, ?int $clientId, ?int $claimId = null): string
  {
    $path = '/oa4mp-client/oa4mp-claims' . ($action === 'index' ? '' : '/' . $action)
      . ($claimId === null ? '' : '/' . $claimId);

    return $path . ($clientId === null ? '' : '?oa4mp_oidc_client_id=' . $clientId);
  }

  /**
   * The address of a client's DynamoDB configuration tab.
   *
   * @param int    $clientId OIDC client ID
   * @param string $action   index or use-default
   * @return string
   */
  private function dynamo(int $clientId, string $action = 'index'): string
  {
    return '/oa4mp-client/oa4mp-dynamo-configs' . ($action === 'index' ? '' : '/' . $action)
      . '?oa4mp_oidc_client_id=' . $clientId;
  }

  /**
   * A Parity fixture or expected file, decoded.
   *
   * @param string $path Path below tests/Parity
   * @return array<string, mixed>
   */
  private function parity(string $path): array
  {
    $file = dirname(__DIR__, 2) . '/Parity/' . $path;

    return json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * The form a Claim's page posts for a Claim in the Registry 4 shape of
   * the Parity fixtures: its settings, and its constraints under its
   * source.
   *
   * @param int                  $clientId OIDC client ID
   * @param array<string, mixed> $claim    The Claim
   * @return array<string, mixed>
   */
  private function claimForm(int $clientId, array $claim): array
  {
    $data = ['oa4mp_oidc_client_id' => (string)$clientId];

    foreach (Oa4mpClaimsTable::SETTINGS_FIELDS as $field) {
      $data[$field] = (string)($claim[$field] ?? '');
    }

    foreach ($claim['Oa4mpClientClaimConstraint'] ?? [] as $constraint) {
      $data['constraints'][$claim['source_model']][$constraint['constraint_field']] = $constraint['constraint_value'];
    }

    return $data;
  }

  /**
   * The claim mappings of the cfg in a request sent.
   *
   * @param int $index Request index
   * @return array<int, array<string, mixed>>
   */
  private function sentMappings(int $index): array
  {
    return $this->sentBody($index)['cfg']['tokens']['identity']['qdl']['args']['claim_mappings'];
  }

  /**
   * The DynamoDB settings of the cfg in a request sent, or of an expected
   * cfg.
   *
   * @param array<string, mixed> $cfg The cfg
   * @return array<string, mixed>
   */
  private function dynamoArgs(array $cfg): array
  {
    return array_intersect_key(
      $cfg['tokens']['identity']['qdl']['args'],
      array_flip(['dynamo_module_config', 'partition_key_template', 'partition_key_claim_name'])
    );
  }

  /**
   * Post a Claim to a client's add page, as OA4MP accepts it.
   *
   * @param int                  $clientId OIDC client ID
   * @param array<string, mixed> $claim    The Claim, in the Parity fixture shape
   * @return void
   */
  private function addAccepted(int $clientId, array $claim): void
  {
    $this->answer($this->inSyncRead(id: $clientId), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->claims('add', $clientId), $this->claimForm(clientId: $clientId, claim: $claim));

    $this->assertRedirectContains($this->claims('index', $clientId), $claim['claim_name'] . ' ' . $this->flashText());
    $this->assertCount(2, $this->transport->requests, $claim['claim_name']);
  }

  /**
   * A Claim stored directly, with its constraints.
   *
   * @param int                   $clientId    OIDC client ID
   * @param array<string, string> $claim       Its settings
   * @param array<string, string> $constraints Its constraints, by field
   * @return int                               Claim ID
   */
  private function storedClaim(int $clientId, array $claim, array $constraints = []): int
  {
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpClaims', data: ['oa4mp_oidc_client_id' => $clientId] + $claim)->id;

    foreach ($constraints as $field => $value) {
      $this->create(alias: 'Oa4mpClient.Oa4mpClaimConstraints', data: [
        'oa4mp_claim_id' => $id,
        'constraint_field' => $field,
        'constraint_value' => $value,
      ]);
    }

    return $id;
  }

  /**
   * The settings of an Identifier Claim.
   *
   * @param string $name Claim name
   * @return array<string, string>
   */
  private static function identifierClaim(string $name = 'eppn'): array
  {
    return [
      'claim_name' => $name,
      'source_model' => 'Identifier',
      'source_model_claim_value_field' => 'identifier',
      'claim_value_selection' => 'first',
      'claim_value_json_format' => 'string',
    ];
  }

  /**
   * Adding the Claims of each claims Parity fixture through the add page,
   * one source at a time, sends OA4MP the claim mappings the fixture
   * expects, and stores Claims that marshal to the same mappings, so the
   * next check finds the client in sync. Every source is available: the
   * SSH key plugin is active and both Unix cluster conditions are reported
   * met.
   *
   * @return void
   */
  public function testAddingOneClaimForEachAvailableSourceProducesTheParityMappings(): void
  {
    ClaimSources::reportUnixCluster([true, true]);
    $fixtures = glob(dirname(__DIR__, 2) . '/Parity/fixtures/claims-*.json') ?: [];
    $sources = [];

    foreach ($fixtures as $path) {
      $name = basename($path, '.json');
      $id = $this->storedClient(adminClientId: $this->adminClient->id, name: $name);

      foreach ($this->parity('fixtures/' . $name . '.json')['data']['Oa4mpClientClaim'] as $claim) {
        $this->addAccepted(clientId: $id, claim: $claim);
        $sources[$claim['source_model']] = true;
      }

      $expected = $this->parity('expected/' . $name . '/cfg.json')['tokens']['identity']['qdl']['args'];
      $expected = $expected['claim_mappings'];
      $this->assertSame($expected, $this->sentMappings(1), $name);

      $client = $this->reloadClient($id);
      $adminClient = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')
        ->getForServer((int)$this->adminClient->id);
      $stored = EntityAdapter::clientData(client: $client, adminClient: $adminClient);
      $this->assertCount(count($expected), $stored['Oa4mpClientClaim'], $name);

      // The stored client marshals to what was sent, so the next check finds
      // it in sync.
      $this->assertSame($expected, $this->inSyncMappings(id: $id), $name);
      $this->answer($this->inSyncRead(id: $id));
      $this->getPage($this->claims('index', $id));
      $this->assertResponseOk($name . ' ' . $this->flashText());
      $this->assertResponseContains($expected[0]['claim_name'], $name);
    }

    $this->assertCount(8, $sources, 'a Claim of every source in cfg_contract.json');
  }

  /**
   * The claim mappings a stored client marshals to.
   *
   * @param int $id OIDC client ID
   * @return array<int, array<string, mixed>>
   */
  private function inSyncMappings(int $id): array
  {
    $body = json_decode($this->inSyncRead(id: $id)['body'], true, 512, JSON_THROW_ON_ERROR);

    return $body['cfg']['tokens']['identity']['qdl']['args']['claim_mappings'];
  }

  /**
   * With no Unix cluster support, Unix cluster accounts are not offered and
   * a post naming them is refused before anything is sent; with both
   * conditions reported met, they are offered.
   *
   * @return void
   */
  public function testUnixClusterAccountsAreOfferedOnlyWhenBothConditionsAreMet(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $unix = $this->parity('fixtures/claims-unix-cluster-account.json')['data']['Oa4mpClientClaim'][1];

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="Identifier"');
    $this->assertResponseNotContains('value="UnixClusterAccount"');

    $this->answer();
    $this->postForm($this->claims('add', $id), $this->claimForm(clientId: $id, claim: $unix));
    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertStringContainsString('not available in this Registry', $this->flashText());
    $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);

    ClaimSources::reportUnixCluster([true, false]);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseNotContains('value="UnixClusterAccount"', 'one condition is not enough');

    ClaimSources::reportUnixCluster([true, true]);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="UnixClusterAccount"');
  }

  /**
   * With the SSH key plugin inactive, SSH keys are not offered and a post
   * naming them is refused; while it is active they are offered, with its
   * key types as constraint choices.
   *
   * @return void
   */
  public function testWithTheSshKeyPluginInactiveSshKeysAreNotOffered(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $plugins = $this->getTableLocator()->get('Plugins');
    $plugin = $plugins->find()->where(['plugin' => ClaimSources::SSH_KEY_PLUGIN])->firstOrFail();
    $this->sshPluginStatus = (string)$plugin->status;
    $ssh = $this->parity('fixtures/claims-ssh-key.json')['data']['Oa4mpClientClaim'][1];

    $plugins->updateAll(['status' => SuspendableStatusEnum::Active], ['id' => $plugin->id]);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="SshKey"');
    $this->assertResponseContains('value="ssh-ed25519"');

    $plugins->updateAll(['status' => SuspendableStatusEnum::Suspended], ['id' => $plugin->id]);
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="EmailAddress"');
    $this->assertResponseNotContains('value="SshKey"');

    $this->answer();
    $this->postForm($this->claims('add', $id), $this->claimForm(clientId: $id, claim: $ssh));
    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);
  }

  /**
   * The constraint choices are the CO's own active types: a type of another
   * CO, or one the CO has suspended, is refused before anything is sent.
   *
   * @return void
   */
  public function testConstraintChoicesComeFromTheCosOwnTypes(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $types = $this->getTableLocator()->get('Types');
    $otherCo = $this->createCo();
    $types->saveOrFail($types->newEntity([
      'co_id' => $otherCo,
      'attribute' => 'Identifiers.type',
      'display_name' => 'Other CO type',
      'value' => 'othercotype',
      'status' => SuspendableStatusEnum::Active,
    ]));
    $badge = $types->find()->where([
      'co_id' => $this->coId,
      'attribute' => 'Identifiers.type',
      'value' => 'badge',
    ])->firstOrFail();
    $types->updateAll(['status' => SuspendableStatusEnum::Suspended], ['id' => $badge->id]);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="eppn"');
    $this->assertResponseNotContains('value="othercotype"');
    $this->assertResponseNotContains('value="badge"');

    foreach (['othercotype', 'badge'] as $type) {
      $this->answer();
      $this->postForm($this->claims('add', $id), [
        'oa4mp_oidc_client_id' => (string)$id,
        'constraints' => ['Identifier' => ['type' => $type]],
      ] + self::identifierClaim());

      $this->assertNoRedirect($type);
      $this->assertSame([], $this->transport->requests, $type);
      $this->assertStringContainsString('Choose one of the values listed for Type', $this->flashText(), $type);
    }

    $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);
  }

  /**
   * A Claim whose constraint lacks a value fails validation, and nothing is
   * sent or stored; given a value, the same Claim is sent and stored.
   *
   * @return void
   */
  public function testAClaimWhoseConstraintLacksAValueFailsValidationAndNothingIsSent(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);

    foreach (['', '   '] as $value) {
      $this->answer();
      $this->postForm($this->claims('add', $id), [
        'oa4mp_oidc_client_id' => (string)$id,
        'constraints' => ['Identifier' => ['type' => $value]],
      ] + self::identifierClaim());

      $this->assertNoRedirect();
      $this->assertSame([], $this->transport->requests, 'nothing is sent');
      $this->assertStringContainsString('Choose a value for Type', $this->flashText());
      $this->assertSame([], $this->reloadClient($id)->oa4mp_claims, 'nothing is stored');
    }

    $this->addAccepted(clientId: $id, claim: self::identifierClaim() + [
      'Oa4mpClientClaimConstraint' => [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
    ]);
    $this->assertSame(
      [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
      $this->sentMappings(1)[0]['claim_constraints']
    );
    $claims = $this->reloadClient($id)->oa4mp_claims;
    $this->assertCount(1, $claims);
    $this->assertSame('eppn', $claims[0]->oa4mp_claim_constraints[0]->constraint_value);
  }

  /**
   * The client's reserved key claim name (cilogon_ followed by the key
   * claim of its DynamoDB configuration) is refused as a Claim name on add
   * and on edit, before anything is sent; the form warns about it.
   *
   * @return void
   */
  public function testTheReservedKeyClaimNameIsRefused(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $claimId = $this->storedClaim(clientId: $id, claim: self::identifierClaim(), constraints: ['type' => 'eppn']);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('add', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('"reservedName":"cilogon_sub"', 'the form warns about the name');

    $this->answer();
    $this->postForm($this->claims('add', $id), [
      'oa4mp_oidc_client_id' => (string)$id,
      'constraints' => ['Identifier' => ['type' => 'eppn']],
    ] + self::identifierClaim(name: '  cilogon_sub '));

    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertStringContainsString('The claim name cilogon_sub is reserved', $this->flashText());
    $this->assertCount(1, $this->reloadClient($id)->oa4mp_claims);

    $this->answer();
    $this->postForm($this->claims('edit', null, $claimId), [
      'oa4mp_oidc_client_id' => (string)$id,
      'constraints' => ['Identifier' => ['type' => 'eppn']],
    ] + self::identifierClaim(name: 'cilogon_sub'));

    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertSame('eppn', $this->reloadClient($id)->oa4mp_claims[0]->claim_name);

    // Another case is another name, as the DynamoDB claims script sees it.
    $this->addAccepted(clientId: $id, claim: self::identifierClaim(name: 'Cilogon_sub') + [
      'Oa4mpClientClaimConstraint' => [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
    ]);
  }

  /**
   * Editing a Claim sends and stores the edited Claim in place: its
   * constraint rows are reused for the new constraints, one no longer
   * needed is deleted, and the client's other Claims are untouched.
   *
   * @return void
   */
  public function testEditingAClaimChangesItInPlace(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $first = $this->storedClaim(
      clientId: $id,
      claim: self::identifierClaim(name: 'first'),
      constraints: ['type' => 'eppn']
    );
    $email = $this->storedClaim(clientId: $id, claim: [
      'claim_name' => 'email',
      'source_model' => 'EmailAddress',
      'source_model_claim_value_field' => 'mail',
      'claim_value_selection' => 'first',
      'claim_value_json_format' => 'string',
    ], constraints: ['type' => 'official', 'verified' => 'true']);
    $rows = array_map(fn($c) => $c->id, $this->reloadClient($id)->oa4mp_claims[1]->oa4mp_claim_constraints);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('edit', null, $email));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="official" selected="selected"');

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->claims('edit', null, $email), [
      'oa4mp_oidc_client_id' => (string)$id,
      'claim_name' => 'eppn',
      'source_model' => 'Identifier',
      'source_model_claim_value_field' => 'identifier',
      'claim_value_selection' => 'all',
      'claim_value_json_format' => 'string',
      'claim_multiple_value_serialization' => 'delimited_string',
      'claim_value_string_serialization_delimiter' => ';',
      'constraints' => [
        'Identifier' => ['type' => 'eppn'],
        'EmailAddress' => ['type' => 'personal', 'verified' => 'false'],
      ],
    ]);

    $this->assertRedirectContains($this->claims('index', $id));
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame([
      'claim_name' => 'eppn',
      'source_model' => 'Identifier',
      'source_model_claim_value_field' => 'identifier',
      'claim_value_selection' => 'all',
      'claim_value_json_format' => 'string',
      'claim_multiple_value_serialization' => 'delimited_string',
      'claim_value_string_serialization_delimiter' => ';',
      'claim_constraints' => [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
    ], $this->sentMappings(1)[1]);
    $this->assertSame('first', $this->sentMappings(1)[0]['claim_name']);

    $claims = $this->reloadClient($id)->oa4mp_claims;
    $this->assertSame([$first, $email], array_map(fn($c) => $c->id, $claims));
    $this->assertSame([$rows[0]], array_map(fn($c) => $c->id, $claims[1]->oa4mp_claim_constraints));
    $this->assertSame('eppn', $claims[1]->oa4mp_claim_constraints[0]->constraint_value);
    $this->assertSame($this->sentMappings(1), $this->inSyncMappings(id: $id), 'the stored client is in sync');
  }

  /**
   * A per-client DynamoDB configuration replaces the Default in the cfg, as
   * the Parity fixture for it expects; it updates the client's copy of the
   * Default in place, an edit of the client does not bring the Default over
   * it, and removing it restores the Default.
   *
   * @return void
   */
  public function testAPerClientDynamoConfigReplacesTheDefaultAndRemovingItRestoresTheDefault(): void
  {
    $fixture = $this->parity('fixtures/dynamo-per-client.json');
    $settings = function (array $row): array {
      $values = [];

      foreach (EntityAdapter::dynamoSettingsMap() as $key => $field) {
        $values[$field] = (string)$row[$key];
      }

      return $values;
    };
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: static::$adminSettings);
    $this->create(
      alias: 'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
      data: ['oa4mp_admin_client_id' => $adminClient->id]
        + $settings($fixture['adminClient']['DefaultDynamoConfig'])
    );
    $id = $this->storedClient(adminClientId: $adminClient->id);
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpDynamoConfigs')->updateAll(
      $settings($fixture['adminClient']['DefaultDynamoConfig']),
      ['oa4mp_oidc_client_id' => $id]
    );
    $copyRow = $this->reloadClient($id)->oa4mp_dynamo_config->id;
    $own = $settings($fixture['data']['Oa4mpClientDynamoConfig']);

    // The page shows none of the Default's settings.
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->dynamo($id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('DynamoDB Default Configuration, which is not shown here');
    $this->assertResponseNotContains('AKIAEXAMPLE');

    // A secret must be given for a client's own configuration.
    $this->answer();
    $this->postForm($this->dynamo($id), ['oa4mp_oidc_client_id' => (string)$id, 'aws_secret_access_key' => ''] + $own);
    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->dynamo($id), ['oa4mp_oidc_client_id' => (string)$id] + $own);

    $this->assertRedirectContains($this->dynamo($id));
    $this->assertSame(
      $this->dynamoArgs($this->parity('expected/dynamo-per-client/cfg.json')),
      $this->dynamoArgs($this->sentBody(1)['cfg'])
    );
    $stored = $this->reloadClient($id)->oa4mp_dynamo_config;
    $this->assertSame($copyRow, $stored->id, 'the client keeps one configuration row');
    $this->assertTrue($stored->own_configuration);
    $this->assertSame('registry-project', $stored->table_name);

    // Its own configuration is shown, without the secret.
    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->dynamo($id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('registry-project');
    $this->assertResponseNotContains('not-a-real-rotated-secret');

    // An edit of the client does not bring the Default over it.
    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id, [
      'name' => 'Renamed client',
      'home_url' => 'https://app.example.org/',
      'mail' => 'owner@example.org',
    ]);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients/edit/' . $id);
    $this->assertSame(
      $this->dynamoArgs($this->parity('expected/dynamo-per-client/cfg.json')),
      $this->dynamoArgs($this->sentBody(1)['cfg'])
    );
    $this->assertSame('registry-project', $this->reloadClient($id)->oa4mp_dynamo_config->table_name);

    // Removing it restores the Default.
    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->dynamo($id, 'use-default'), ['oa4mp_oidc_client_id' => (string)$id]);

    $this->assertRedirectContains($this->dynamo($id));
    $this->assertSame(
      $this->dynamoArgs($this->parity('expected/dynamo-default/cfg.json')),
      $this->dynamoArgs($this->sentBody(1)['cfg'])
    );
    $this->assertNull($this->reloadClient($id)->oa4mp_dynamo_config);
    $this->assertSame(
      $this->dynamoArgs($this->sentBody(1)['cfg']),
      $this->dynamoArgs(json_decode($this->inSyncRead(id: $id)['body'], true)['cfg']),
      'the stored client is in sync'
    );
  }

  /**
   * A stored Claim whose source is no longer available is still listed,
   * marked so, and can be deleted; it cannot be saved again with that
   * source.
   *
   * @return void
   */
  public function testAStoredClaimWhoseSourceIsNoLongerAvailableIsListedAndCanBeDeleted(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $kept = $this->storedClaim(clientId: $id, claim: self::identifierClaim(), constraints: ['type' => 'eppn']);
    $unix = $this->storedClaim(clientId: $id, claim: [
      'claim_name' => 'unix_username',
      'source_model' => 'UnixClusterAccount',
      'source_model_claim_value_field' => 'username',
      'claim_value_selection' => 'first',
      'claim_value_json_format' => 'string',
    ]);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('index', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('unix_username');
    $this->assertResponseContains('Unix Cluster Account (not available in this Registry)');

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('edit', null, $unix));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('value="UnixClusterAccount" selected="selected"');

    $this->answer();
    $this->postForm($this->claims('edit', null, $unix), $this->claimForm(clientId: $id, claim: [
      'claim_name' => 'unix_login',
      'source_model' => 'UnixClusterAccount',
      'source_model_claim_value_field' => 'username',
      'claim_value_selection' => 'first',
      'claim_value_json_format' => 'string',
    ]));
    $this->assertNoRedirect();
    $this->assertSame([], $this->transport->requests);
    $this->assertStringContainsString('not available in this Registry', $this->flashText());

    $this->answer($this->inSyncRead(id: $id), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->claims('delete', null, $unix));

    $this->assertRedirectContains($this->claims('index', $id));
    $this->assertCount(2, $this->transport->requests);
    $this->assertSame(['eppn'], array_column($this->sentMappings(1), 'claim_name'));
    $this->assertSame([$kept], array_map(fn($c) => $c->id, $this->reloadClient($id)->oa4mp_claims));
  }

  /**
   * With no DynamoDB Default configuration on the Admin client (and none of
   * the client's own), the Claims tab says so and offers no Claim: the add
   * page is refused on GET and POST, before anything is sent.
   *
   * @return void
   */
  public function testWithNoDefaultConfigurationTheEditorSaysSoAndOffersNoClaim(): void
  {
    $adminClient = $this->createAdminClient(coId: $this->coId, settings: static::$adminSettings);
    $id = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $adminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => 'Client without DynamoDB',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => false,
    ])->id;
    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $id,
      'mail' => 'owner@example.org',
    ]);

    $this->answer($this->inSyncRead(id: $id));
    $this->getPage($this->claims('index', $id));
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains('has no DynamoDB configuration to read claims with');
    $this->assertResponseNotContains('/oa4mp-claims/add');

    $this->answer();
    $this->getPage($this->claims('add', $id));
    $this->assertRedirectContains($this->claims('index', $id));
    $this->assertStringContainsString('has no DynamoDB configuration', $this->flashText());

    $this->postForm($this->claims('add', $id), [
      'oa4mp_oidc_client_id' => (string)$id,
      'constraints' => ['Identifier' => ['type' => 'eppn']],
    ] + self::identifierClaim());
    $this->assertRedirectContains($this->claims('index', $id));
    $this->assertSame([], $this->transport->requests);
    $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);
  }

  /**
   * A hand-built post that names a Claim of another client is refused, and
   * neither client changes: an edit or delete addressed to one client for
   * the other's Claim, and an edit whose form names the other client. A
   * Claim id or constraint posted to the add page is never used. A person
   * who may not manage the other client is refused its Claim by the
   * permission check.
   *
   * @return void
   */
  public function testAHandBuiltPostNamingAClaimOfAnotherClientIsRefused(): void
  {
    $addressed = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Addressed client');
    $other = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Other client');
    $otherClaim = $this->storedClaim(clientId: $other, claim: self::identifierClaim(), constraints: ['type' => 'eppn']);
    $otherConstraint = $this->reloadClient($other)->oa4mp_claims[0]->oa4mp_claim_constraints[0]->id;
    $edit = [
      'oa4mp_oidc_client_id' => (string)$addressed,
      'constraints' => ['Identifier' => ['type' => 'uid']],
    ] + self::identifierClaim(name: 'moved');

    $this->answer();
    $this->postForm($this->claims('edit', $addressed, $otherClaim), $edit);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);
    $this->assertStringContainsString('does not belong to the client the request named', $this->flashText());

    $this->postForm($this->claims('edit', null, $otherClaim), $edit);
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);

    $this->postForm($this->claims('delete', $addressed, $otherClaim));
    $this->assertRedirectContains('/oa4mp-client/oa4mp-oidc-clients?co_id=' . $this->coId);

    $this->assertSame([], $this->transport->requests);
    $this->assertSame(['eppn'], array_map(fn($c) => $c->claim_name, $this->reloadClient($other)->oa4mp_claims));
    $this->assertSame([], $this->reloadClient($addressed)->oa4mp_claims);

    // Ids posted to the add page are ignored: a new Claim of the addressed
    // client is written, and the other client's rows are untouched.
    $this->answer($this->inSyncRead(id: $addressed), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->claims('add', $addressed), [
      'id' => (string)$otherClaim,
      'oa4mp_claim_constraints' => [['id' => (string)$otherConstraint, 'constraint_value' => 'uid']],
    ] + $edit);
    $this->assertRedirectContains($this->claims('index', $addressed));
    $added = $this->reloadClient($addressed)->oa4mp_claims;
    $this->assertCount(1, $added);
    $this->assertNotSame($otherClaim, $added[0]->id);
    $this->assertNotSame($otherConstraint, $added[0]->oa4mp_claim_constraints[0]->id);
    $otherStored = $this->reloadClient($other)->oa4mp_claims[0];
    $this->assertSame('eppn', $otherStored->claim_name);
    $this->assertSame('eppn', $otherStored->oa4mp_claim_constraints[0]->constraint_value);

    // An editor of the addressed client only is refused the other's Claim.
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $this->setEditorGroup(clientId: $addressed, groupId: $editors);
    $editor = $this->login('editor');
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);
    $this->signIn($editor);

    $this->answer();
    $this->postForm($this->claims('edit', null, $otherClaim), ['oa4mp_oidc_client_id' => (string)$other] + $edit);
    $this->assertRedirectNotContains('/oa4mp-client/');
    $this->postForm($this->claims('delete', null, $otherClaim));
    $this->assertRedirectNotContains('/oa4mp-client/');
    $this->assertSame([], $this->transport->requests);
    $this->assertSame(['eppn'], array_map(fn($c) => $c->claim_name, $this->reloadClient($other)->oa4mp_claims));
  }

  /**
   * A signed-in member with no role on a client is refused its Claims and
   * DynamoDB configuration pages on GET and POST, and an editor of one
   * client is refused the other client's DynamoDB configuration. Nothing is
   * sent and nothing changes.
   *
   * @return void
   */
  public function testAPersonWhoMayNotManageTheClientIsRefusedTheNewTabs(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Managed client');
    $other = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Other client');
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpDynamoConfigs')->updateAll(
      ['own_configuration' => true],
      ['oa4mp_oidc_client_id' => $other]
    );
    $before = [$this->reloadClient($id), $this->reloadClient($other)];

    $member = $this->login('member');
    $this->createPerson(coId: $this->coId, login: $member);
    $editors = $this->createGroup(coId: $this->coId, name: 'Editors');
    $this->setEditorGroup(clientId: $id, groupId: $editors);
    $editor = $this->login('editor');
    $this->createPerson(coId: $this->coId, login: $editor, groupIds: [$editors]);

    $dynamoPost = ['oa4mp_oidc_client_id' => (string)$other] + static::$dynamoSettings;

    foreach ([$member => [$id, $other], $editor => [$other]] as $login => $clients) {
      $this->signIn($login);

      foreach ($clients as $clientId) {
        $this->answer();
        $this->getPage($this->claims('index', $clientId));
        $this->assertRedirectNotContains('/oa4mp-client/', "$login claims index");
        $this->getPage($this->claims('add', $clientId));
        $this->assertRedirectNotContains('/oa4mp-client/', "$login claims add");
        $this->postForm(
          $this->claims('add', $clientId),
          $this->claimForm(clientId: $clientId, claim: self::identifierClaim() + [
            'Oa4mpClientClaimConstraint' => [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
            'source_model' => 'Identifier',
          ])
        );
        $this->assertRedirectNotContains('/oa4mp-client/', "$login claims add post");
        $this->getPage($this->dynamo($clientId));
        $this->assertRedirectNotContains('/oa4mp-client/', "$login dynamo index");
        $this->postForm($this->dynamo($clientId), ['oa4mp_oidc_client_id' => (string)$clientId] + $dynamoPost);
        $this->assertRedirectNotContains('/oa4mp-client/', "$login dynamo post");
        $this->postForm($this->dynamo($clientId, 'use-default'), ['oa4mp_oidc_client_id' => (string)$clientId]);
        $this->assertRedirectNotContains('/oa4mp-client/', "$login use-default");
        $this->assertSame([], $this->transport->requests, "$login sent nothing");
      }
    }

    foreach ([$id, $other] as $i => $clientId) {
      $after = $this->reloadClient($clientId);
      $this->assertSame([], $after->oa4mp_claims);
      $this->assertEquals($before[$i]->oa4mp_dynamo_config->toArray(), $after->oa4mp_dynamo_config->toArray());
    }
  }

  /**
   * Returning to the Default does nothing for a client that already uses
   * it, and keeps the client's own configuration when the Admin client has
   * no Default to return to. Saving the own configuration again with the
   * secret left blank keeps the stored secret and still sends it.
   *
   * @return void
   */
  public function testUseDefaultBranchesAndAKeptSecret(): void
  {
    $configs = $this->getTableLocator()->get('Oa4mpClient.Oa4mpDynamoConfigs');

    // A client on a copy of the Default.
    $copy = $this->storedClient(adminClientId: $this->adminClient->id, name: 'Copy client');
    $copyRow = $this->reloadClient($copy)->oa4mp_dynamo_config->toArray();
    $this->answer();
    $this->postForm($this->dynamo($copy, 'use-default'), ['oa4mp_oidc_client_id' => (string)$copy]);
    $this->assertRedirectContains($this->dynamo($copy));
    $this->assertStringContainsString('reads its claims with its OA4MP Admin Client', $this->flashText());
    $this->assertSame([], $this->transport->requests);
    $this->assertEquals($copyRow, $this->reloadClient($copy)->oa4mp_dynamo_config->toArray());

    // A client with its own configuration under an Admin client with no Default.
    $bare = $this->createAdminClient(coId: $this->coId, settings: static::$adminSettings);
    $own = $this->storedClient(adminClientId: $bare->id, name: 'Own client');
    $configs->updateAll(['own_configuration' => true], ['oa4mp_oidc_client_id' => $own]);
    $ownRow = $this->reloadClient($own)->oa4mp_dynamo_config->toArray();
    $this->answer();
    $this->postForm($this->dynamo($own, 'use-default'), ['oa4mp_oidc_client_id' => (string)$own]);
    $this->assertRedirectContains($this->dynamo($own));
    $this->assertStringContainsString('has no DynamoDB Default Configuration to return to', $this->flashText());
    $this->assertSame([], $this->transport->requests);
    $this->assertEquals($ownRow, $this->reloadClient($own)->oa4mp_dynamo_config->toArray());

    // Saving that own configuration again with a blank secret keeps it.
    $configs->updateAll(
      ['aws_secret_access_key' => 'placeholder-aws-secret-kept'],
      ['oa4mp_oidc_client_id' => $own]
    );
    $this->answer($this->inSyncRead(id: $own), FakeTransport::answer(status: 200, body: '{}'));
    $this->postForm($this->dynamo($own), [
      'oa4mp_oidc_client_id' => (string)$own,
      'table_name' => 'renamed-table',
      'aws_secret_access_key' => '',
    ] + static::$dynamoSettings);

    $this->assertRedirectContains($this->dynamo($own), $this->flashText());
    $this->assertCount(2, $this->transport->requests);
    $sent = (string)$this->transport->requests[1]['body'];
    $this->assertStringContainsString('renamed-table', $sent);
    $this->assertStringContainsString('placeholder-aws-secret-kept', $sent);
    $stored = $this->reloadClient($own)->oa4mp_dynamo_config;
    $this->assertSame('renamed-table', $stored->table_name);
    $this->assertSame('placeholder-aws-secret-kept', $stored->aws_secret_access_key);
  }

  /**
   * When OA4MP refuses a Claim or DynamoDB configuration change, the form
   * is shown again with what was typed and nothing is stored.
   *
   * @return void
   */
  public function testRefusedWritesOnTheNewTabsStoreNothing(): void
  {
    $id = $this->storedClient(adminClientId: $this->adminClient->id);
    $claim = self::identifierClaim(name: 'refused_claim') + [
      'Oa4mpClientClaimConstraint' => [['constraint_field' => 'type', 'constraint_value' => 'eppn']],
    ];
    $refusal = FakeTransport::answer(status: 500, body: 'Internal Server Error', contentType: 'text/html');

    $this->answer($this->inSyncRead(id: $id), $refusal);
    $this->postForm($this->claims('add', $id), $this->claimForm(clientId: $id, claim: $claim));
    $this->assertNoRedirect();
    $this->assertStringContainsString('Unable to edit OIDC client', $this->flashText());
    $this->assertResponseContains('refused_claim');
    $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);

    $before = $this->reloadClient($id)->oa4mp_dynamo_config->toArray();
    $this->answer($this->inSyncRead(id: $id), $refusal);
    $this->postForm($this->dynamo($id), ['oa4mp_oidc_client_id' => (string)$id, 'table_name' => 'refused-table']
      + static::$dynamoSettings);
    $this->assertNoRedirect();
    $this->assertStringContainsString('Unable to edit OIDC client', $this->flashText());
    $this->assertEquals($before, $this->reloadClient($id)->oa4mp_dynamo_config->toArray());
  }

  /**
   * A confidential client's tab bar has the Claims and DynamoDB
   * configuration tabs. A public client's has neither, and their pages are
   * refused on GET and POST before anything is sent, as they are while a
   * Named configuration is applied.
   *
   * @return void
   */
  public function testThePublicClientAndNamedConfigurationRefusals(): void
  {
    $confidential = $this->storedClient(adminClientId: $this->adminClient->id);
    $this->answer($this->inSyncRead(id: $confidential));
    $this->getPage('/oa4mp-client/oa4mp-callbacks?oa4mp_oidc_client_id=' . $confidential);
    $this->assertResponseOk($this->flashText());
    $this->assertResponseContains($this->claims('index', $confidential));
    $this->assertResponseContains($this->dynamo($confidential));

    $public = $this->create(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'oa4mp_identifier' => 'cilogon:/client_id/' . bin2hex(random_bytes(6)),
      'name' => 'Public client',
      'home_url' => 'https://app.example.org/',
      'proxy_limited' => false,
      'public_client' => true,
    ])->id;
    $this->create(alias: 'Oa4mpClient.Oa4mpEmailAddresses', data: [
      'oa4mp_oidc_client_id' => $public,
      'mail' => 'owner@example.org',
    ]);
    $this->create(alias: 'Oa4mpClient.Oa4mpScopes', data: [
      'oa4mp_oidc_client_id' => $public,
      'scope' => 'openid',
    ]);

    $this->answer($this->inSyncRead(id: $public));
    $this->getPage('/oa4mp-client/oa4mp-callbacks?oa4mp_oidc_client_id=' . $public);
    $this->assertResponseOk($this->flashText());
    $this->assertResponseNotContains($this->claims('index', $public));
    $this->assertResponseNotContains($this->dynamo($public));

    $configId = $this->create(alias: 'Oa4mpClient.Oa4mpNamedConfigs', data: [
      'oa4mp_admin_client_id' => $this->adminClient->id,
      'config_name' => 'Project configuration',
      'config' => '{"tokens": {}}',
    ])->id;
    $applied = $this->storedClient(adminClientId: $this->adminClient->id);
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients')
      ->updateAll(['oa4mp_named_config_id' => $configId], ['id' => $applied]);

    $pages = [
      $public => '/oa4mp-client/oa4mp-oidc-clients/edit/' . $public,
      $applied => '/oa4mp-client/oa4mp-oidc-clients/named-config/' . $applied,
    ];

    foreach ($pages as $id => $target) {
      foreach ([$this->claims('index', $id), $this->claims('add', $id), $this->dynamo($id)] as $page) {
        $this->answer();
        $this->getPage($page);
        $this->assertRedirectContains($target, $page);

        $this->postForm($page, [
          'oa4mp_oidc_client_id' => (string)$id,
          'constraints' => ['Identifier' => ['type' => 'eppn']],
          'aws_region' => 'us-east-2',
        ] + self::identifierClaim());
        $this->assertRedirectContains($target, $page);
        $this->assertSame([], $this->transport->requests, $page);
      }

      $this->postForm($this->dynamo($id, 'use-default'), ['oa4mp_oidc_client_id' => (string)$id]);
      $this->assertRedirectContains($target);
      $this->assertSame([], $this->transport->requests);
      $this->assertSame([], $this->reloadClient($id)->oa4mp_claims);
    }
  }
}
