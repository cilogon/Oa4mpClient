<?php
/**
 * COmanage Registry Oa4mpClient Plugin Import Command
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

namespace Oa4mpClient\Command;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\EntityInterface;
use Oa4mpClient\Lib\Import\Refusals;
use Oa4mpClient\Lib\Import\Registry4Reader;
use Oa4mpClient\Lib\Import\Translator;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Oa4mpClient\Lib\Oa4mp\Transport;
use Oa4mpClient\Lib\Oa4mp\TransportSeam;
use RuntimeException;
use Throwable;

/**
 * Carries the plugin records of every CO in one Registry 4 deployment into
 * the Registry 5 plugin, after Transmogrify has copied the core records.
 *
 *     bin/cake oa4mp_client import            dry run: what would be imported, and every refusal
 *     bin/cake oa4mp_client import --execute  import
 *
 * The Registry 4 database is read through Transmogrify's source connection
 * (see Registry4Reader). Nothing is created, changed or deleted on OA4MP:
 * each client keeps its OA4MP client ID and secret, and the only OA4MP calls
 * are client reads. Every refusal is decided before anything is written, and
 * while any record is refused nothing is imported. An import writes every
 * plugin row in one transaction, then reads each imported client back from
 * the database and from OA4MP and runs Sync verification; unless every
 * client is in sync, the transaction is rolled back.
 *
 * A client under a Named configuration, and a public client, lose the
 * records Registry 5 would not keep for them (see Translator); the dry run
 * lists them under the client.
 *
 * Credentials (the Admin client secret, the AWS keys) are carried into the
 * new rows and never printed.
 */
class ImportCommand extends Command
{
  /**
   * Values to mask in everything the command prints.
   *
   * @var array<int, string>
   */
  private array $secrets = [];

  /**
   * The command's name.
   *
   * @return string
   */
  public static function defaultName(): string
  {
    return 'oa4mp_client import';
  }

  /**
   * The command's description.
   *
   * @return string
   */
  public static function getDescription(): string
  {
    return 'Import the Oa4mpClient plugin records of a Registry 4 deployment, after Transmogrify.';
  }

  /**
   * Build the option parser.
   *
   * @param ConsoleOptionParser $parser The parser
   * @return ConsoleOptionParser
   */
  protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
  {
    $parser->setDescription(
      static::getDescription() . ' Reads the Registry 4 database through the "transmogrify" connection.'
      . ' Without --execute this is a dry run that writes nothing.'
    );
    $parser->addOption('execute', [
      'boolean' => true,
      'help' => 'Import. Without it, only show what would be imported and every refusal.',
    ]);

    return $parser;
  }

  /**
   * Run the import, or the dry run.
   *
   * @param Arguments $args The arguments
   * @param ConsoleIo $io   The console
   * @return int
   */
  public function execute(Arguments $args, ConsoleIo $io): int
  {
    $execute = (bool)$args->getOption('execute');

    try {
      $reader = Registry4Reader::fromTransmogrify();
      $rows = $reader->read();
    } catch (RuntimeException $e) {
      $this->say(io: $io, line: $e->getMessage(), error: true);

      return static::CODE_ERROR;
    }

    $this->secrets = Translator::secrets(rows: $rows);
    $plan = Translator::translate(rows: $rows);

    $this->say(io: $io, line: 'Registry 4 plugin records from ' . $reader->describe() . ':');
    [$adminCount, $clientCount] = $this->describePlan(io: $io, plan: $plan);

    $contract = CfgContract::shipped();
    $transport = TransportSeam::transport();
    $refusals = new Refusals(contract: $contract, transport: $transport);
    $refusals->check(plan: $plan);

    if ($refusals->any()) {
      foreach ($refusals->all() as $refusal) {
        $this->say(io: $io, line: 'REFUSED: ' . $refusal['subject'] . ': ' . $refusal['reason'], error: true);
      }

      $this->say(
        io: $io,
        line: 'Nothing was imported: ' . count($refusals->all()) . ' refusal(s). Resolve each in Registry 4 or on'
          . ' OA4MP and run the import again.',
        error: true
      );

      return static::CODE_ERROR;
    }

    if (!$execute) {
      $this->say(
        io: $io,
        line: 'Dry run: would import ' . $adminCount . ' Admin client(s) and ' . $clientCount
          . ' OIDC client(s). Nothing was written. Run again with --execute to import.'
      );

      return static::CODE_SUCCESS;
    }

    try {
      $failures = $this->import(plan: $plan, contract: $contract, transport: $transport);
    } catch (Throwable $e) {
      $this->say(
        io: $io,
        line: 'The import failed and was rolled back; nothing was imported: ' . get_class($e) . ': ' . $e->getMessage(),
        error: true
      );

      return static::CODE_ERROR;
    }

    if (!empty($failures)) {
      foreach ($failures as $failure) {
        $this->say(io: $io, line: 'NOT VERIFIED: ' . $failure, error: true);
      }

      $this->say(
        io: $io,
        line: 'Sync verification after writing failed, so the import was rolled back; nothing was imported.',
        error: true
      );

      return static::CODE_ERROR;
    }

    $this->say(
      io: $io,
      line: 'Imported ' . $adminCount . ' Admin client(s) and ' . $clientCount
        . ' OIDC client(s); every imported client is in sync with OA4MP.'
    );

    return static::CODE_SUCCESS;
  }

  /**
   * Print the plan, and count what it carries.
   *
   * @param ConsoleIo            $io   The console
   * @param array<string, mixed> $plan As Translator::translate() returns it
   * @return array{0: int, 1: int} The number of Admin clients and of OIDC clients
   */
  private function describePlan(ConsoleIo $io, array $plan): array
  {
    $clientCount = 0;

    foreach ($plan['adminClients'] as $admin) {
      $this->say(
        io: $io,
        line: '  ' . Refusals::adminSubject(admin: $admin) . ': ' . count($admin['clients']) . ' OIDC client(s), '
          . count($admin['namedConfigs']) . ' Named configuration(s)'
      );

      if ($admin['defaultLdapCount'] > 0) {
        $this->say(
          io: $io,
          line: '    Note: its LDAP Default configuration is not carried; Registry 5 has no LDAP claim sourcing.'
        );
      }

      foreach ($admin['clients'] as $client) {
        $this->say(io: $io, line: '    ' . Refusals::clientSubject(client: $client));

        if (!empty($client['dropped'])) {
          $this->say(
            io: $io,
            line: '      Not carried, because ' . $client['droppedBecause'] . ': ' . implode(', ', $client['dropped'])
          );
        }

        $clientCount++;
      }
    }

    return [count($plan['adminClients']), $clientCount];
  }

  /**
   * Write every plugin row in one transaction, then verify each imported
   * client against OA4MP before committing.
   *
   * @param array<string, mixed> $plan      As Translator::translate() returns it
   * @param CfgContract          $contract  The cfg capability contract
   * @param Transport            $transport The OA4MP transport
   * @return array<int, string> The clients that did not verify; empty when the import was committed
   */
  private function import(array $plan, CfgContract $contract, Transport $transport): array
  {
    $failures = [];
    $connection = $this->fetchTable('Oa4mpClient.Oa4mpAdminClients')->getConnection();

    $connection->transactional(function () use ($plan, $contract, $transport, &$failures): bool {
      $written = [];

      foreach ($plan['adminClients'] as $admin) {
        $written = array_merge($written, $this->writeAdminClient(admin: $admin));
      }

      $failures = $this->verify(written: $written, contract: $contract, transport: $transport);

      return empty($failures);
    });

    return $failures;
  }

  /**
   * Write one Admin client, with its Server row, and everything below it.
   *
   * @param array<string, mixed> $admin An Admin client plan
   * @return array<int, array{adminClientId: int, clientId: int, subject: string}> The clients written
   */
  private function writeAdminClient(array $admin): array
  {
    $server = $this->save(alias: 'Servers', data: [
      'co_id' => $admin['coId'],
      'description' => $admin['description'],
      'plugin' => Translator::SERVER_PLUGIN,
      'status' => SuspendableStatusEnum::Active,
    ]);

    $adminClient = $this->save(
      alias: 'Oa4mpClient.Oa4mpAdminClients',
      data: ['server_id' => $server->id] + $admin['fields']
    );
    $adminId = (int)$adminClient->id;

    if ($admin['defaultDynamo'] !== null) {
      $this->save(
        alias: 'Oa4mpClient.Oa4mpDefaultDynamoConfigs',
        data: ['oa4mp_admin_client_id' => $adminId] + $admin['defaultDynamo']['fields']
      );
    }

    $namedIds = [];

    foreach ($admin['namedConfigs'] as $named) {
      $namedId = (int)$this->save(
        alias: 'Oa4mpClient.Oa4mpNamedConfigs',
        data: ['oa4mp_admin_client_id' => $adminId] + $named['fields']
      )->id;
      $namedIds[$named['r4Id']] = $namedId;

      foreach ($named['scopes'] as $scope) {
        $this->save(alias: 'Oa4mpClient.Oa4mpScopes', data: ['oa4mp_named_config_id' => $namedId] + $scope['fields']);
      }
    }

    $written = [];

    foreach ($admin['clients'] as $client) {
      $written[] = [
        'adminClientId' => $adminId,
        'clientId' => $this->writeClient(client: $client, adminId: $adminId, namedIds: $namedIds),
        'subject' => Refusals::clientSubject(client: $client),
      ];
    }

    return $written;
  }

  /**
   * Write one OIDC client and every setting below it.
   *
   * @param array<string, mixed> $client   A client plan
   * @param int                  $adminId  Its Admin client's new id
   * @param array<int, int>      $namedIds New Named configuration ids, by Registry 4 id
   * @return int The client's new id
   */
  private function writeClient(array $client, int $adminId, array $namedIds): int
  {
    $clientId = (int)$this->save(alias: 'Oa4mpClient.Oa4mpOidcClients', data: [
      'oa4mp_admin_client_id' => $adminId,
      'oa4mp_named_config_id' => $client['namedConfigR4Id'] === null ? null : $namedIds[$client['namedConfigR4Id']],
    ] + $client['fields'])->id;

    $parent = ['oa4mp_oidc_client_id' => $clientId];

    $many = [
      'emails' => 'Oa4mpClient.Oa4mpEmailAddresses',
      'scopes' => 'Oa4mpClient.Oa4mpScopes',
      'callbacks' => 'Oa4mpClient.Oa4mpCallbacks',
    ];

    foreach ($many as $key => $alias) {
      foreach ($client[$key] as $record) {
        $this->save(alias: $alias, data: $parent + $record['fields']);
      }
    }

    $one = [
      'accessToken' => 'Oa4mpClient.Oa4mpAccessTokens',
      'refreshToken' => 'Oa4mpClient.Oa4mpRefreshTokens',
      'authorization' => 'Oa4mpClient.Oa4mpAuthorizations',
      'accessControl' => 'Oa4mpClient.Oa4mpAccessControls',
      'dynamoConfig' => 'Oa4mpClient.Oa4mpDynamoConfigs',
    ];

    foreach ($one as $key => $alias) {
      if ($client[$key] !== null) {
        $this->save(alias: $alias, data: $parent + $client[$key]['fields']);
      }
    }

    foreach ($client['claims'] as $claim) {
      $claimId = (int)$this->save(alias: 'Oa4mpClient.Oa4mpClaims', data: $parent + $claim['fields'])->id;

      foreach ($claim['constraints'] as $constraint) {
        $this->save(
          alias: 'Oa4mpClient.Oa4mpClaimConstraints',
          data: ['oa4mp_claim_id' => $claimId] + $constraint['fields']
        );
      }
    }

    return $clientId;
  }

  /**
   * Read each written client back from the database, as the plugin's pages
   * load it, and run Sync verification against OA4MP.
   *
   * @param array<int, array{adminClientId: int, clientId: int, subject: string}> $written The clients written
   * @param CfgContract $contract  The cfg capability contract
   * @param Transport   $transport The OA4MP transport
   * @return array<int, string> One line for each client that is not in sync
   */
  private function verify(array $written, CfgContract $contract, Transport $transport): array
  {
    $failures = [];
    $server = new ServerClient(transport: $transport, contract: $contract);
    $adminClients = $this->fetchTable('Oa4mpClient.Oa4mpAdminClients');
    $clients = $this->fetchTable('Oa4mpClient.Oa4mpOidcClients');

    foreach ($written as $entry) {
      $adminClient = $adminClients->getForServer($entry['adminClientId']);
      $client = $clients->getForServer($entry['clientId']);

      $verdict = $server->verifyClient(
        adminClient: EntityAdapter::adminClient(adminClient: $adminClient, withSecret: true),
        curClient: EntityAdapter::clientData(client: $client, adminClient: $adminClient)
      );

      if ($verdict->checkFailed()) {
        $failures[] = $entry['subject'] . ': the check against OA4MP failed: ' . $verdict->reason;
      } elseif (!$verdict->isInSync()) {
        $failures[] = $entry['subject'] . ': out of sync with OA4MP (' . $verdict->reason . ')';
      }
    }

    return $failures;
  }

  /**
   * Save a new row, every field set directly, inside the caller's
   * transaction.
   *
   * @param string               $alias Table alias
   * @param array<string, mixed> $data  Fields
   * @return EntityInterface
   */
  private function save(string $alias, array $data): EntityInterface
  {
    $table = $this->fetchTable($alias);
    $entity = $table->newEmptyEntity();
    $entity->patch($data, ['guard' => false]);

    return $table->saveOrFail($entity, ['atomic' => false]);
  }

  /**
   * Print a line, with every credential the Registry 4 rows hold masked.
   *
   * @param ConsoleIo $io    The console
   * @param string    $line  The line
   * @param bool      $error Whether it goes to standard error
   * @return void
   */
  private function say(ConsoleIo $io, string $line, bool $error = false): void
  {
    $line = str_replace($this->secrets, '********', $line);

    if ($error) {
      $io->err($line);
    } else {
      $io->out($line);
    }
  }
}
