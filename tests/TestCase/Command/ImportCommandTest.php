<?php
/**
 * COmanage Registry Oa4mpClient Plugin Import Command Test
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

namespace Oa4mpClient\Test\TestCase\Command;

use Cake\Command\Command;
use Cake\Console\CommandCollection;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Log\Log;
use Cake\TestSuite\TestCase;
use Oa4mpClient\Command\ImportCommand;
use Oa4mpClient\Lib\Import\Registry4Reader;
use Oa4mpClient\Lib\Import\Translator;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\Marshaller;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Oa4mpClient\Lib\Oa4mp\TransportSeam;
use Oa4mpClient\Oa4mpClientPlugin;
use Oa4mpClient\Test\TestCase\Support\RegistryRecordsTrait;
use Oa4mpClient\Test\Unit\Oa4mp\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

/**
 * The import of a Registry 4 deployment's plugin records, run as an operator
 * runs it (bin/cake oa4mp_client import), against a Registry 4 source
 * database built from data/registry4-plugin.sql in a schema of its own and
 * read through a "transmogrify" connection, as Transmogrify reads it. OA4MP
 * is a fake transport that answers each client read with the client as
 * Registry 4 holds it.
 */
class ImportCommandTest extends TestCase
{
  use ConsoleIntegrationTestTrait;
  use RegistryRecordsTrait;

  /**
   * The plugin tables, and core's Servers, whose rows the tests count.
   */
  private const COUNTED_TABLES = [
    'Servers',
    'Oa4mpClient.Oa4mpAdminClients',
    'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
    'Oa4mpClient.Oa4mpNamedConfigs',
    'Oa4mpClient.Oa4mpOidcClients',
    'Oa4mpClient.Oa4mpCallbacks',
    'Oa4mpClient.Oa4mpScopes',
    'Oa4mpClient.Oa4mpEmailAddresses',
    'Oa4mpClient.Oa4mpAccessTokens',
    'Oa4mpClient.Oa4mpRefreshTokens',
    'Oa4mpClient.Oa4mpAuthorizations',
    'Oa4mpClient.Oa4mpAccessControls',
    'Oa4mpClient.Oa4mpDynamoConfigs',
    'Oa4mpClient.Oa4mpClaims',
    'Oa4mpClient.Oa4mpClaimConstraints',
  ];

  /**
   * The CO the Registry 4 records belong to, created in Registry 5 with the
   * same id, as Transmogrify keeps it.
   */
  private int $coId;

  /**
   * The groups the Registry 4 records point at.
   *
   * @var array<string, int>
   */
  private array $groups;

  /**
   * Keeps this test's OA4MP client IDs apart from every other test's.
   */
  private string $run;

  /**
   * The schema that holds this test's Registry 4 tables.
   */
  private string $schema;

  /**
   * The fake transport the command uses.
   */
  private FakeTransport $transport;

  /**
   * Build the Registry 4 source database and the Registry 5 records it
   * points at.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();

    ConnectionManager::dropAlias('default');
    $this->getTableLocator()->clear();

    $this->coId = $this->createCo();
    $this->groups = [
      'MANAGE_GROUP_ID' => $this->createGroup(coId: $this->coId, name: 'Registry 4 managers'),
      'AUTHZ_GROUP_ID' => $this->createGroup(coId: $this->coId, name: 'Registry 4 authorized'),
      'EDITOR_GROUP_ID' => $this->createGroup(coId: $this->coId, name: 'Registry 4 editors'),
    ];
    $this->run = bin2hex(random_bytes(4));
    $this->schema = 'oa4mp_r4_' . $this->run;

    $this->registry5()->execute('CREATE SCHEMA ' . $this->schema);

    $config = ConnectionManager::getConfig('default');
    unset($config['name']);
    ConnectionManager::setConfig(Registry4Reader::CONNECTION, ['schema' => $this->schema] + $config);

    $sql = (string)file_get_contents(__DIR__ . '/data/registry4-plugin.sql');
    $this->loadRegistry4(sql: strtr($sql, $this->placeholders()));

    $this->answer();
  }

  /**
   * Remove the Registry 4 source database, the connection and the fake
   * transport, and restore the test alias.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    TransportSeam::replace(null);

    if (ConnectionManager::getConfig(Registry4Reader::CONNECTION) !== null) {
      ConnectionManager::get(Registry4Reader::CONNECTION)->getDriver()->disconnect();
      ConnectionManager::drop(Registry4Reader::CONNECTION);
    }

    $this->registry5()->execute('DROP SCHEMA IF EXISTS ' . $this->schema . ' CASCADE');

    ConnectionManager::alias('test', 'default');
    $this->getTableLocator()->clear();

    parent::tearDown();
  }

  /**
   * With only supported clients, the dry run lists every one and writes
   * nothing, and the import then stores every one: the counts match.
   *
   * @return void
   */
  public function testTheDryRunListsEverySupportedClientAndTheImportStoresThemAll(): void
  {
    $answers = $this->inSyncAnswers();
    $before = $this->rowCounts();

    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_SUCCESS, $this->allOutput());
    foreach (['Registry 4 full client', 'Registry 4 public client', 'Registry 4 named client'] as $name) {
      $this->assertOutputContains('OIDC client "' . $name . '"');
    }
    $this->assertOutputContains('would import 1 Admin client(s) and 3 OIDC client(s)');
    $this->assertSame($before, $this->rowCounts(), 'the dry run wrote nothing');

    $this->answer(...array_values($answers), ...array_values($answers));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_SUCCESS, $this->allOutput());
    $this->assertOutputContains('Imported 1 Admin client(s) and 3 OIDC client(s)');
    $this->assertCount(3, $this->importedClients());
    $this->assertSame(1, $this->adminClientCount());
  }

  /**
   * Every setting arrives in its Registry 5 column: the Admin client with its
   * Server row, contact, Default configuration and Named configuration, and
   * each client with its callbacks, scopes, contact, tokens, authorization,
   * Editor group, DynamoDB copy and claims. The deprecated refresh token
   * lifetime becomes a refresh token record, as the 7.0.0 edit page made it.
   *
   * @return void
   */
  public function testTheImportCarriesEverySettingIntoItsRegistry5Column(): void
  {
    $this->import();

    $admin = $this->importedAdminClient();
    $this->assertSame($this->coId, $admin->server->co_id);
    $this->assertSame('Registry 4 sample admin client', $admin->server->description);
    $this->assertSame(Translator::SERVER_PLUGIN, $admin->server->plugin);
    $this->assertSame($this->groups['MANAGE_GROUP_ID'], $admin->manage_group_id);
    $this->assertSame('oa4mp-ops@example.org', $admin->mail);
    $this->assertSame('https://oa4mp.example.org/oauth2/oidc-cm', $admin->serverurl);
    $this->assertSame('COmanageRegistry/default/dynamodb_claims.qdl', $admin->qdl_claim_source);
    $this->assertSame('PartitionKey', $admin->oa4mp_default_dynamo_config->partition_key);
    $this->assertCount(1, $admin->oa4mp_named_configs);
    $named = $admin->oa4mp_named_configs[0];
    $this->assertSame('r4-named', $named->config_name);
    $this->assertSame(['openid', 'email'], array_map(fn($s) => $s->scope, $named->oa4mp_scopes));

    $clients = $this->importedClients();

    $full = $clients['Registry 4 full client'];
    $this->assertFalse($full->public_client);
    $this->assertSame(
      ['https://full.example.org/callback', 'https://full.example.org/other'],
      array_map(fn($c) => $c->url, $full->oa4mp_callbacks)
    );
    $this->assertSame(['openid', 'email', 'profile'], array_map(fn($s) => $s->scope, $full->oa4mp_scopes));
    $this->assertSame('full-owner@example.org', $full->oa4mp_email_addresses[0]->mail);
    $this->assertTrue($full->oa4mp_access_token->is_jwt);
    $this->assertSame(3600, $full->oa4mp_refresh_token->token_lifetime);
    $this->assertSame($this->groups['AUTHZ_GROUP_ID'], $full->oa4mp_authorization->authz_group_id);
    $this->assertTrue($full->oa4mp_authorization->require_active);
    $this->assertSame('https://full.example.org/no-record', $full->oa4mp_authorization->no_record_redirect_url);
    $this->assertSame($this->groups['EDITOR_GROUP_ID'], $full->oa4mp_access_control->group_id);
    $this->assertSame('identifier#oidcsub#%%CLAIM_VALUE%%', $full->oa4mp_dynamo_config->partition_key_template);
    $this->assertFalse($full->oa4mp_dynamo_config->own_configuration);
    $this->assertSame(['name', 'isMemberOf', 'eppn'], array_map(fn($c) => $c->claim_name, $full->oa4mp_claims));
    $this->assertSame('json_array', $full->oa4mp_claims[1]->claim_multiple_value_serialization);
    $this->assertSame(
      [['type', 'official'], ['primary', 'true']],
      array_map(
        fn($c) => [$c->constraint_field, $c->constraint_value],
        $full->oa4mp_claims[0]->oa4mp_claim_constraints
      )
    );

    $this->assertTrue($clients['Registry 4 public client']->public_client);
    $this->assertNull($clients['Registry 4 public client']->oa4mp_dynamo_config);

    $namedClient = $clients['Registry 4 named client'];
    $this->assertSame($named->id, $namedClient->oa4mp_named_config_id);
    $this->assertSame(7200, $namedClient->oa4mp_refresh_token->token_lifetime);
    $this->assertSame('{"rt_grace_period":0}', $namedClient->oa4mp_server_extra);
  }

  /**
   * An LDAP-sourced client is named as refused, with the reason, and no row
   * is stored.
   *
   * @return void
   */
  public function testAnLdapSourcedClientIsRefusedAndNothingIsStored(): void
  {
    $answers = $this->inSyncAnswers();
    $this->loadRegistry4(sql: "
      INSERT INTO cm_oa4mp_client_co_ldap_configs
        (id, client_id, admin_id, enabled, authorization_type, serverurl, binddn, password, basedn, search_name)
      VALUES (1, 2, NULL, true, 'simple', 'ldaps://ldap.example.org', 'cn=reader', 'placeholder-ldap-bind',
        'ou=people,o=example', 'uid');
      INSERT INTO cm_oa4mp_client_co_search_attributes (id, ldap_id, name, return_as_list, return_name, claim_id)
      VALUES (1, 1, 'mail', false, 'email', NULL);
    ");
    $before = $this->rowCounts();

    $this->answer($answers[1], $answers[3]);
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: OIDC client "Registry 4 public client"');
    $this->assertErrorContains('it uses LDAP claim sourcing');
    $this->assertStringNotContainsString('Registry 4 full client', implode("\n", $this->_err->messages()));
    $this->assertErrorContains('Nothing was imported');
    $this->assertSame($before, $this->rowCounts());
    $this->assertStringNotContainsString('placeholder-ldap-bind', $this->allOutput());
  }

  /**
   * An imported client keeps its OA4MP client ID, and Sync verification of
   * the stored client against OA4MP's copy finds it in sync.
   *
   * @return void
   */
  public function testAnImportedClientKeepsItsClientIdAndVerifiesInSync(): void
  {
    $answers = $this->inSyncAnswers();
    $this->import();

    $stored = $this->importedClients()['Registry 4 full client'];
    $this->assertSame('cilogon:/client_id/r4-' . $this->run . '-1', $stored->oa4mp_identifier);

    $admin = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')
      ->getForServer((int)$stored->oa4mp_admin_client_id);
    $transport = new FakeTransport($answers[1]);
    $verdict = (new ServerClient(transport: $transport, contract: CfgContract::shipped()))->verifyClient(
      adminClient: EntityAdapter::adminClient(adminClient: $admin, withSecret: true),
      curClient: EntityAdapter::clientData(client: $stored, adminClient: $admin)
    );

    $this->assertTrue($verdict->isInSync(), (string)$verdict->reason);
  }

  /**
   * A second run after a successful import refuses every record instead of
   * storing duplicates.
   *
   * @return void
   */
  public function testASecondRunRefusesInsteadOfStoringDuplicates(): void
  {
    $this->import();
    $after = $this->rowCounts();

    $this->answer();
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('already has an Admin client in Registry 5');
    foreach (['Registry 4 full client', 'Registry 4 public client', 'Registry 4 named client'] as $name) {
      $this->assertErrorContains('REFUSED: OIDC client "' . $name . '"');
    }
    $this->assertErrorContains('already in Registry 5; it was imported before');
    $this->assertSame($after, $this->rowCounts());
    $this->assertSame([], $this->transport->requests, 'a duplicate is not read from OA4MP');
  }

  /**
   * A client whose Editor group is not a group of its CO in Registry 5 is
   * refused, and the group is named.
   *
   * @return void
   */
  public function testAClientPointingAtAGroupRegistry5DoesNotHaveIsRefusedAndTheGroupNamed(): void
  {
    $answers = $this->inSyncAnswers();
    $otherGroup = $this->createGroup(coId: $this->createCo(), name: 'Another CO');
    $this->loadRegistry4(sql: 'UPDATE cm_oa4mp_client_access_controls SET co_group_id = ' . $otherGroup . ';');
    $before = $this->rowCounts();

    $this->answer($answers[2], $answers[3]);
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains(
      'REFUSED: OIDC client "Registry 4 full client" (OA4MP client ID cilogon:/client_id/r4-' . $this->run . '-1'
    );
    $this->assertErrorContains(
      'its Editor group (group id ' . $otherGroup . ') is not a group of CO ' . $this->coId . ' in Registry 5'
    );
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * A client whose copy on OA4MP differs from its Registry 4 record is named
   * as refused, and no row is stored.
   *
   * @return void
   */
  public function testAClientOutOfSyncWithOa4mpIsRefusedAndNothingIsStored(): void
  {
    $answers = $this->inSyncAnswers(changes: [3 => ['client_name' => 'Renamed on OA4MP']]);
    $before = $this->rowCounts();

    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: OIDC client "Registry 4 named client"');
    $this->assertErrorContains('it is out of sync with OA4MP (Oa4mpClientCoOidcClient name is out of sync');
    $this->assertStringNotContainsString('"Registry 4 full client"', implode("\n", $this->_err->messages()));
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * A client whose cfg OA4MP holds in an older format is refused, and the
   * format is named.
   *
   * @return void
   */
  public function testAClientWhoseCfgIsInAnOlderFormatIsRefused(): void
  {
    $answers = $this->inSyncAnswers(changes: [1 => ['cfg' => [
      'tokens' => ['identity' => ['qdl' => [['load' => 'ldap.qdl', 'args' => ['server' => 'ldap.example.org']]]]],
    ]]]);
    $before = $this->rowCounts();

    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: OIDC client "Registry 4 full client"');
    $this->assertErrorContains('OA4MP holds its cfg in the older QDLv2 format');
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * A claim whose source Registry 5 cannot supply, and a claim limited to a
   * type its CO does not have in Registry 5, are each refused.
   *
   * @return void
   */
  public function testClaimsRegistry5CannotSupplyAreRefused(): void
  {
    $answers = $this->inSyncAnswers();
    $this->loadRegistry4(sql: "
      UPDATE cm_oa4mp_client_claim_constraints SET constraint_value = 'r4-only-type' WHERE id = 3;
      INSERT INTO cm_oa4mp_client_claims (id, client_id, claim_name, source_model, source_model_claim_value_field)
      VALUES (4, 1, 'uidNumber', 'UnixClusterAccount', 'uid');
    ");
    $before = $this->rowCounts();

    $this->answer($answers[2], $answers[3]);
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains(
      'its claim "uidNumber" takes its value from \'UnixClusterAccount\', which Registry 5 cannot supply'
    );
    $this->assertErrorContains(
      'its claim "eppn" is limited to the Identifier type "r4-only-type", which CO ' . $this->coId
      . ' does not have in Registry 5'
    );
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * The Admin client secret and the AWS keys are stored as Registry 4 held
   * them, and none of them appears in anything the command prints.
   *
   * @return void
   */
  public function testCredentialsAreStoredAndNeverPrinted(): void
  {
    $secrets = [
      'placeholder-r4-admin-secret-' . $this->run,
      'placeholder-r4-access-key-id-' . $this->run,
      'placeholder-r4-aws-secret-' . $this->run,
    ];

    $answers = $this->inSyncAnswers();
    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import');
    $output = $this->allOutput();

    $this->import();
    $output .= $this->allOutput();

    $admin = $this->importedAdminClient();
    $this->assertSame($secrets[0], $admin->secret);
    $this->assertSame($secrets[1], $admin->oa4mp_default_dynamo_config->aws_access_key_identifier);
    $this->assertSame($secrets[2], $admin->oa4mp_default_dynamo_config->aws_secret_access_key);
    $full = $this->importedClients()['Registry 4 full client'];
    $this->assertSame($secrets[1], $full->oa4mp_dynamo_config->aws_access_key_identifier);
    $this->assertSame($secrets[2], $full->oa4mp_dynamo_config->aws_secret_access_key);

    $this->assertNotSame('', $output);
    foreach ($secrets as $secret) {
      $this->assertStringNotContainsString($secret, $output);
    }
  }

  /**
   * A failure partway through the writes leaves no plugin row behind: the
   * second Callback save fails, after the Admin client and the first client
   * are written.
   *
   * @return void
   */
  public function testAFailurePartwayThroughLeavesNoPluginRowBehind(): void
  {
    $answers = $this->inSyncAnswers();
    $before = $this->rowCounts();
    $saves = 0;
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpCallbacks')->getEventManager()->on(
      'Model.beforeSave',
      function (EventInterface $event) use (&$saves): void {
        if (++$saves === 2) {
          $event->stopPropagation();
          $event->setResult(false);
        }
      }
    );

    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertSame(2, $saves);
    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('The import failed and was rolled back; nothing was imported');
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * An Admin client whose name is longer than a Registry 5 Server
   * description holds is refused by the dry run, before anything is written.
   *
   * @return void
   */
  public function testAnAdminClientNameTooLongForRegistry5IsRefusedByTheDryRun(): void
  {
    $this->loadRegistry4(sql: "
      UPDATE cm_oa4mp_client_co_admin_clients SET name = '" . str_repeat('n', 129) . "' WHERE id = 1;
    ");
    $this->answer(...array_values($this->inSyncAnswers()));
    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains(
      'its name is 129 characters and a Registry 5 Server description holds 128; shorten it in Registry 4'
    );
  }

  /**
   * A client OA4MP cannot be read for is refused, whether OA4MP answers with
   * an error or does not answer, and nothing is stored.
   *
   * @return void
   */
  public function testAClientOa4mpCannotBeReadForIsRefusedAndNothingIsStored(): void
  {
    $answers = $this->inSyncAnswers();
    $answers[2] = FakeTransport::answer(status: 500);
    $answers[3] = FakeTransport::timeout();
    $before = $this->rowCounts();

    $this->answer(...array_values($answers));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains(
      'REFUSED: OIDC client "Registry 4 public client"'
    );
    $this->assertErrorContains(
      'the check against OA4MP failed: the OA4MP server answered the client read with status 500'
    );
    $this->assertErrorContains('the check against OA4MP failed: the OA4MP server did not answer');
    $this->assertStringNotContainsString('"Registry 4 full client"', implode("\n", $this->_err->messages()));
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * A client OA4MP cannot be read for after writing rolls the whole import
   * back.
   *
   * @return void
   */
  public function testAFailedReadAfterWritingRollsTheImportBack(): void
  {
    $answers = $this->inSyncAnswers();
    $after = $answers;
    $after[2] = FakeTransport::answer(status: 500);
    $before = $this->rowCounts();

    $this->answer(...array_values($answers), ...array_values($after));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('NOT VERIFIED: OIDC client "Registry 4 public client"');
    $this->assertErrorContains('the check against OA4MP failed');
    $this->assertErrorContains('the import was rolled back; nothing was imported');
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * A client that does not verify after writing rolls the whole import back.
   *
   * @return void
   */
  public function testAClientThatDoesNotVerifyAfterWritingRollsTheImportBack(): void
  {
    $answers = $this->inSyncAnswers();
    $drifted = $this->inSyncAnswers(changes: [2 => ['client_name' => 'Renamed meanwhile']]);
    $before = $this->rowCounts();

    $this->answer(...array_values($answers), ...array_values($drifted));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('NOT VERIFIED: OIDC client "Registry 4 public client"');
    $this->assertErrorContains('the import was rolled back; nothing was imported');
    $this->assertSame($before, $this->rowCounts());
    $this->assertCount(6, $this->transport->requests);
  }

  /**
   * The import sends OA4MP read calls only, one before writing and one after
   * for each client.
   *
   * @return void
   */
  public function testTheTransportRecordsOnlyReadCalls(): void
  {
    $this->import();

    $this->assertCount(6, $this->transport->requests);
    foreach ($this->transport->requests as $request) {
      $this->assertSame('GET', $request['method']);
      $this->assertArrayNotHasKey('body', $request);
      $this->assertSame('latest', $request['uri']['query']['api_version']);
    }
  }

  /**
   * A client under a Named configuration loses its own claims, scopes,
   * authorization settings and DynamoDB copy, and a public client its claims
   * and authorization and access token settings. The dry run lists what each
   * loses; a client that loses nothing gets no line. Neither leftover claim
   * is checked, so the Named configuration client's claim named for the
   * DynamoDB key claim refuses nothing. The Named configuration client keeps
   * its JWT access token setting, which OA4MP holds next to the Named
   * configuration's cfg.
   *
   * @return void
   */
  public function testTheImportLeavesOutWhatRegistry5WouldNotKeepAndTheDryRunListsIt(): void
  {
    $byClient = $this->inSyncAnswers();
    $namedOnOa4mp = json_decode($byClient[3]['body'], true);
    $this->assertSame('access', $namedOnOa4mp['cfg']['tokens']['access']['type'], 'OA4MP issues it JWT access tokens');
    $answers = array_values($byClient);

    $this->answer(...$answers);
    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_SUCCESS, $this->allOutput());
    $this->assertOutputContains(
      'Not carried, because it uses a Named configuration: 1 claim(s), 1 scope(s), its authorization settings,'
      . ' its DynamoDB configuration'
    );
    $this->assertStringNotContainsString('settings, its access token setting, its DynamoDB', $this->allOutput());
    $this->assertOutputContains(
      'Not carried, because it is a public client: 1 claim(s), its authorization settings, its access token setting'
    );
    $this->assertSame(2, substr_count($this->allOutput(), 'Not carried'), 'the full client loses nothing');

    $this->answer(...$answers, ...$answers);
    $this->runCommand('oa4mp_client import --execute');
    $this->assertExitCode(Command::CODE_SUCCESS, $this->allOutput());

    $clients = $this->importedClients();

    $named = $clients['Registry 4 named client'];
    $this->assertSame([], $named->oa4mp_claims);
    $this->assertSame([], $named->oa4mp_scopes);
    $this->assertNull($named->oa4mp_authorization);
    $this->assertTrue($named->oa4mp_access_token->is_jwt, 'the JWT access token setting is carried');
    $this->assertNull($named->oa4mp_dynamo_config);
    $this->assertSame(7200, $named->oa4mp_refresh_token->token_lifetime, 'a record Named configurations keep');

    $public = $clients['Registry 4 public client'];
    $this->assertSame([], $public->oa4mp_claims);
    $this->assertNull($public->oa4mp_authorization);
    $this->assertNull($public->oa4mp_access_token);
    $this->assertSame(['openid'], array_map(fn($s) => $s->scope, $public->oa4mp_scopes));
    $this->assertSame('https://public.example.org/callback', $public->oa4mp_callbacks[0]->url);

    $full = $clients['Registry 4 full client'];
    $this->assertCount(3, $full->oa4mp_claims);
    $this->assertNotNull($full->oa4mp_authorization);
  }

  /**
   * A carried claim named cilogon_ followed by the client's DynamoDB key
   * claim is refused, as the Claims tab refuses it.
   *
   * @return void
   */
  public function testAClaimNamedForTheDynamoKeyClaimIsRefused(): void
  {
    $answers = $this->inSyncAnswers();
    $this->loadRegistry4(sql: "
      INSERT INTO cm_oa4mp_client_claims (id, client_id, claim_name, source_model, source_model_claim_value_field)
      VALUES (20, 1, 'cilogon_sub', 'Identifier', 'identifier');
    ");

    $this->answer($answers[2], $answers[3]);
    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: OIDC client "Registry 4 full client"');
    $this->assertErrorContains(
      'its claim "cilogon_sub" has the name the DynamoDB claims script keeps for the key claim; rename the claim'
      . ' in Registry 4'
    );
    $this->assertSame(1, substr_count(implode("\n", $this->_err->messages()), 'REFUSED'));
    $this->assertCount(2, $this->transport->requests, 'a refused client is not read from OA4MP');
  }

  /**
   * A Callback URL listed twice on one client is refused by the dry run,
   * rather than failing the real run when Registry 5's rule rejects it.
   *
   * @return void
   */
  public function testARepeatedCallbackUrlIsRefusedByTheDryRun(): void
  {
    $answers = $this->inSyncAnswers();
    $this->loadRegistry4(sql: "
      INSERT INTO cm_oa4mp_client_co_callbacks (id, client_id, url)
      VALUES (20, 1, 'https://full.example.org/callback'), (21, 1, 'https://full.example.org/callback');
    ");

    $this->answer($answers[2], $answers[3]);
    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: OIDC client "Registry 4 full client"');
    $this->assertErrorContains(
      'it lists the Callback URL https://full.example.org/callback more than once, and Registry 5 allows each once'
    );
    $this->assertSame(1, substr_count(implode("\n", $this->_err->messages()), 'Callback URL'), 'named once');
  }

  /**
   * Each refusal that has no test of its own: the record is refused with
   * the reason named, only the clients nobody refused are read from OA4MP,
   * and nothing is stored.
   *
   * @param string          $sql     Changes to the Registry 4 sample; {{OTHER_GROUP_ID}} is a group of another CO
   * @param string          $refused The refused record, as the command names it
   * @param string          $reason  The reason, with the same placeholders
   * @param array<int, int> $reads   The Registry 4 ids of the clients read from OA4MP, in order
   * @return void
   */
  #[DataProvider('refusalProvider')]
  public function testEachRefusalNamesTheRecordAndItsReason(
    string $sql,
    string $refused,
    string $reason,
    array $reads
  ): void {
    $answers = $this->inSyncAnswers();
    $placeholders = $this->placeholders() + [
      '{{OTHER_GROUP_ID}}' => (string)$this->createGroup(coId: $this->createCo(), name: 'Another CO'),
    ];
    $this->loadRegistry4(sql: strtr($sql, $placeholders));
    $before = $this->rowCounts();

    $this->answer(...array_map(fn(int $id): array => $answers[$id], $reads));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('REFUSED: ' . strtr($refused, $placeholders) . ': ' . strtr($reason, $placeholders));
    $this->assertErrorContains('Nothing was imported');
    $this->assertCount(count($reads), $this->transport->requests);
    $this->assertSame($before, $this->rowCounts());
  }

  /**
   * The refusals testEachRefusalNamesTheRecordAndItsReason() runs.
   *
   * @return array<string, array{0: string, 1: string, 2: string, 3: array<int, int>}>
   */
  public static function refusalProvider(): array
  {
    $admin = 'Admin client "Registry 4 sample admin client" (Registry 4 id 1, CO {{CO_ID}})';

    return [
      'a CO missing in Registry 5' => [
        'UPDATE cm_oa4mp_client_co_admin_clients SET co_id = 2147483000;',
        'Admin client "Registry 4 sample admin client" (Registry 4 id 1, CO 2147483000)',
        'its CO 2147483000 is not in Registry 5',
        [],
      ],
      'a manager group of another CO' => [
        'UPDATE cm_oa4mp_client_co_admin_clients SET manage_co_group_id = {{OTHER_GROUP_ID}};',
        $admin,
        'its manager group (group id {{OTHER_GROUP_ID}}) is not a group of CO {{CO_ID}} in Registry 5',
        [1, 2, 3],
      ],
      'an authorization group of another CO' => [
        'UPDATE cm_oa4mp_client_authorizations SET authz_co_group_id = {{OTHER_GROUP_ID}} WHERE id = 1;',
        'OIDC client "Registry 4 full client" (OA4MP client ID cilogon:/client_id/r4-{{RUN}}-1, Registry 4 id 1)',
        'its authorization group (group id {{OTHER_GROUP_ID}}) is not a group of CO {{CO_ID}} in Registry 5',
        [2, 3],
      ],
      'two DynamoDB Default configurations' => [
        "INSERT INTO cm_oa4mp_client_dynamo_configs (id, client_id, admin_id, aws_region, table_name)
         VALUES (20, NULL, 1, 'us-west-2', 'second-default');",
        $admin,
        'it has 2 DynamoDB Default configurations; Registry 5 keeps one',
        [1, 2, 3],
      ],
      'a Named configuration of another Admin client' => [
        "INSERT INTO cm_oa4mp_client_co_admin_clients (id, co_id, serverurl, name, admin_identifier)
         VALUES (2, {{CO_ID}}, 'https://oa4mp.example.org/oauth2/oidc-cm', 'Another admin client',
           'admin:r4-other-{{RUN}}');
         INSERT INTO cm_oa4mp_client_co_named_configs (id, admin_id, config_name, config)
         VALUES (2, 2, 'other-named', '{}');
         UPDATE cm_oa4mp_client_co_oidc_clients SET named_config_id = 2 WHERE id = 3;",
        'OIDC client "Registry 4 named client" (OA4MP client ID cilogon:/client_id/r4-{{RUN}}-3, Registry 4 id 3)',
        'it uses Named configuration 2, which its Admin client does not have',
        [1, 2],
      ],
      'a client with no OA4MP client ID' => [
        'UPDATE cm_oa4mp_client_co_oidc_clients SET oa4mp_identifier = NULL WHERE id = 2;',
        'OIDC client "Registry 4 public client" (OA4MP client ID none, Registry 4 id 2)',
        'it has no OA4MP client ID',
        [1, 3],
      ],
    ];
  }

  /**
   * A failure whose message carries a credential prints it masked.
   *
   * @return void
   */
  public function testAFailureMessageCarryingACredentialIsPrintedMasked(): void
  {
    $secret = 'placeholder-r4-admin-secret-' . $this->run;
    $this->getTableLocator()->get('Oa4mpClient.Oa4mpCallbacks')->getEventManager()->on(
      'Model.beforeSave',
      function () use ($secret): void {
        throw new RuntimeException('could not save, connection string had ' . $secret);
      }
    );

    $this->answer(...array_values($this->inSyncAnswers()));
    $this->runCommand('oa4mp_client import --execute');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('The import failed and was rolled back; nothing was imported');
    $this->assertErrorContains('connection string had ********');
    $this->assertStringNotContainsString($secret, $this->allOutput());
  }

  /**
   * Without Transmogrify's source connection the command stops and names
   * the settings it reads.
   *
   * @return void
   */
  public function testWithoutTheTransmogrifyConnectionTheCommandStops(): void
  {
    ConnectionManager::get(Registry4Reader::CONNECTION)->getDriver()->disconnect();
    ConnectionManager::drop(Registry4Reader::CONNECTION);

    $this->runCommand('oa4mp_client import');

    $this->assertExitCode(Command::CODE_ERROR);
    $this->assertErrorContains('No database connection named "transmogrify" is configured');
    $this->assertErrorContains('COMANAGE_REGISTRY_TRANSMOGRIFY_DATABASE');
  }

  /**
   * Registry finds the command as bin/cake oa4mp_client import, and never
   * as a bare "import".
   *
   * @return void
   */
  public function testTheCommandIsRegisteredUnderItsFullNameOnly(): void
  {
    $commands = (new Oa4mpClientPlugin())->console(new CommandCollection());

    $this->assertSame(ImportCommand::class, $commands->get('oa4mp_client import'));
    $this->assertFalse($commands->has('import'));
  }

  /**
   * Run a command line the way bin/cake does, through the command the
   * plugin registers under that name, with its output captured.
   *
   * ConsoleIntegrationTestTrait::exec() is not used: it bootstraps Registry's
   * Application again, which leaves a logger writing every later test's
   * debug lines to the real standard output.
   *
   * @param string $command The command line, without bin/cake
   * @return void
   */
  private function runCommand(string $command): void
  {
    $words = explode(' ', $command);
    $class = (new Oa4mpClientPlugin())->console(new CommandCollection())->get($words[0] . ' ' . $words[1]);

    $this->_out = new StubConsoleOutput();
    $this->_err = new StubConsoleOutput();
    $this->_in = new StubConsoleInput([]);

    try {
      $this->_exitCode = (new $class())->run(
        array_slice($words, 2),
        new ConsoleIo($this->_out, $this->_err, $this->_in)
      );
    } finally {
      // The loggers the command's ConsoleIo added write to these stubs.
      Log::drop('stdout');
      Log::drop('stderr');
    }
  }

  /**
   * Run a successful import of the sample.
   *
   * @return void
   */
  private function import(): void
  {
    $answers = array_values($this->inSyncAnswers());
    $this->answer(...$answers, ...$answers);
    $this->runCommand('oa4mp_client import --execute');
    $this->assertExitCode(Command::CODE_SUCCESS, $this->allOutput());
  }

  /**
   * What OA4MP answers to a read of each Registry 4 client: the client as
   * Registry 4 sent it, with what the server adds, by Registry 4 client id.
   *
   * @param array<int, array<string, mixed>> $changes Keys a client's copy holds differently, by client id
   * @return array<int, array{status: int, body: string, contentType: string|null}>
   */
  private function inSyncAnswers(array $changes = []): array
  {
    $plan = Translator::translate(rows: Registry4Reader::fromTransmogrify()->read());
    $marshaller = new Marshaller(contract: CfgContract::shipped());
    $answers = [];

    foreach ($plan['adminClients'] as $adminPlan) {
      $admin = Translator::adminClientEntity(plan: $adminPlan);

      foreach ($adminPlan['clients'] as $clientPlan) {
        $content = $marshaller->marshallContent(
          adminClient: EntityAdapter::adminClient(adminClient: $admin),
          data: EntityAdapter::clientData(
            client: Translator::clientEntity(client: $clientPlan, adminR4Id: $adminPlan['r4Id']),
            adminClient: $admin
          ),
          clientIndexAddress: 'https://registry4.example.org/registry/oa4mp_client/oa4mp_client_co_oidc_clients'
            . '/index/co:' . $this->coId,
          namedConfigAddress: 'https://registry4.example.org/registry/oa4mp_client/oa4mp_client_co_named_configs'
            . '/edit/1'
        );

        $identifier = (string)$clientPlan['fields']['oa4mp_identifier'];
        $response = json_decode((string)json_encode($content), true, 512, JSON_THROW_ON_ERROR);
        $response['client_id'] = $identifier;
        $response['client_id_issued_at'] = 1787601383;
        $response['registration_client_uri'] = 'https://oa4mp.example.org/oauth2/oidc-cm?client_id=' . $identifier;

        $answers[$clientPlan['r4Id']] = FakeTransport::answer(
          status: 200,
          body: (string)json_encode(array_replace($response, $changes[$clientPlan['r4Id']] ?? []))
        );
      }
    }

    return $answers;
  }

  /**
   * Give the command a fresh fake transport with these answers, in order.
   *
   * @param array<string, mixed>|\Throwable ...$answers The answers, or what the transport throws
   * @return void
   */
  private function answer(array|Throwable ...$answers): void
  {
    $this->transport = new FakeTransport(...$answers);
    TransportSeam::replace($this->transport);
  }

  /**
   * Run statements against the Registry 4 source database.
   *
   * @param string $sql Statements, each ending in a semicolon at the end of a line
   * @return void
   */
  private function loadRegistry4(string $sql): void
  {
    $connection = ConnectionManager::get(Registry4Reader::CONNECTION);
    $sql = (string)preg_replace('/^\s*--.*$/m', '', $sql);

    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
      if (trim($statement) !== '') {
        $connection->execute($statement);
      }
    }
  }

  /**
   * The values that replace the sample's placeholders.
   *
   * @return array<string, string>
   */
  private function placeholders(): array
  {
    $placeholders = ['{{CO_ID}}' => (string)$this->coId, '{{RUN}}' => $this->run];

    foreach ($this->groups as $name => $id) {
      $placeholders['{{' . $name . '}}'] = (string)$id;
    }

    return $placeholders;
  }

  /**
   * The Registry 5 database connection.
   *
   * @return Connection
   */
  private function registry5(): Connection
  {
    $connection = ConnectionManager::get('default');
    assert($connection instanceof Connection);

    return $connection;
  }

  /**
   * The number of rows in each counted table.
   *
   * @return array<string, int>
   */
  private function rowCounts(): array
  {
    $this->getTableLocator()->clear();
    $counts = [];

    foreach (self::COUNTED_TABLES as $alias) {
      $counts[$alias] = $this->getTableLocator()->get($alias)->find()->count();
    }

    return $counts;
  }

  /**
   * The number of Admin clients of the CO.
   *
   * @return int
   */
  private function adminClientCount(): int
  {
    return $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients')->find()
      ->innerJoinWith('Servers')
      ->where(['Servers.co_id' => $this->coId])
      ->count();
  }

  /**
   * The imported Admin client, as the plugin loads it for OA4MP.
   *
   * @return EntityInterface
   */
  private function importedAdminClient(): EntityInterface
  {
    $this->getTableLocator()->clear();
    $table = $this->getTableLocator()->get('Oa4mpClient.Oa4mpAdminClients');
    $admin = $table->find()->innerJoinWith('Servers')->where(['Servers.co_id' => $this->coId])->firstOrFail();

    return $table->getForServer((int)$admin->id);
  }

  /**
   * This test's imported clients, as the plugin loads them for OA4MP, by
   * name.
   *
   * @return array<string, EntityInterface>
   */
  private function importedClients(): array
  {
    $this->getTableLocator()->clear();
    $table = $this->getTableLocator()->get('Oa4mpClient.Oa4mpOidcClients');
    $clients = [];

    $found = $table->find()
      ->where(['oa4mp_identifier LIKE' => 'cilogon:/client_id/r4-' . $this->run . '-%'])
      ->all();

    foreach ($found as $client) {
      $clients[$client->name] = $table->getForServer((int)$client->id);
    }

    return $clients;
  }

  /**
   * Everything the last command printed, both streams.
   *
   * @return string
   */
  private function allOutput(): string
  {
    return implode("\n", array_merge($this->_out->messages(), $this->_err->messages()));
  }
}
