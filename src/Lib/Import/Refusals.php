<?php
/**
 * COmanage Registry Oa4mpClient Plugin Import Refusals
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

namespace Oa4mpClient\Lib\Import;

use Cake\ORM\Locator\LocatorAwareTrait;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\ClaimSources;
use Oa4mpClient\Lib\Oa4mp\ClientState;
use Oa4mpClient\Lib\Oa4mp\Comparator;
use Oa4mpClient\Lib\Oa4mp\EntityAdapter;
use Oa4mpClient\Lib\Oa4mp\ServerClient;
use Oa4mpClient\Lib\Oa4mp\Transport;
use Oa4mpClient\Lib\Oa4mp\Unmarshaller;
use Oa4mpClient\Lib\Oa4mp\Verdict;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Decides which Registry 4 records the import cannot carry into Registry 5,
 * and why. Every check runs before anything is written, and the import
 * carries nothing while any record is refused.
 *
 * A client is refused when it:
 *
 * - uses LDAP claim sourcing, which Registry 5 does not offer;
 * - has a claim whose source Registry 5 cannot supply, or whose type
 *   constraint names a type its CO does not have in Registry 5;
 * - has a claim named cilogon_ followed by its DynamoDB key claim, the name
 *   the DynamoDB claims script keeps for itself (cilogon/Oa4mpClient#67);
 * - lists the same Callback URL twice, which Registry 5 does not allow;
 * - points at a CO or group Registry 5 does not have (Transmogrify keeps CO
 *   and group ids, so the same id must name a group of the same CO);
 * - is already in Registry 5, which is how a second run looks;
 * - has its cfg on the OA4MP server in one of the older formats this edition
 *   does not read;
 * - is out of sync with OA4MP, or could not be checked.
 *
 * The OA4MP checks make read calls only.
 */
class Refusals
{
  use LocatorAwareTrait;

  /**
   * The Registry type attribute a "type" constraint of each source names, as
   * the Claims editor offers them.
   */
  private const TYPE_ATTRIBUTES = [
    'EmailAddress' => 'EmailAddresses.type',
    'Identifier' => 'Identifiers.type',
    'Name' => 'Names.type',
  ];

  /**
   * The longest name a Registry 5 Server description holds (the core column
   * library sizes description at 128); an Admin client's name becomes it.
   */
  private const SERVER_DESCRIPTION_SIZE = 128;

  /**
   * The SSH key types of the SshKeyAuthenticator plugin.
   */
  private const SSH_KEY_TYPE_ENUM = '\SshKeyAuthenticator\Lib\Enum\SshKeyTypeEnum';

  /**
   * Every refusal: what is refused, and why.
   *
   * @var array<int, array{subject: string, reason: string}>
   */
  private array $refusals = [];

  /**
   * Types already looked up, by CO.
   *
   * @var array<int, array<string, array<int, string>>>
   */
  private array $typesByCo = [];

  /**
   * The claim sources the running Registry can supply.
   */
  private ClaimSources $sources;

  /**
   * @param CfgContract $contract  The cfg capability contract
   * @param Transport   $transport The OA4MP transport, used for reads only
   */
  public function __construct(private CfgContract $contract, private Transport $transport)
  {
    $active = $this->fetchTable('Plugins')->find('active')->all()->extract('plugin')->toList();
    $this->sources = ClaimSources::running(contract: $contract, activePlugins: $active);
  }

  /**
   * Every refusal found so far.
   *
   * @return array<int, array{subject: string, reason: string}>
   */
  public function all(): array
  {
    return $this->refusals;
  }

  /**
   * Whether anything is refused.
   *
   * @return bool
   */
  public function any(): bool
  {
    return !empty($this->refusals);
  }

  /**
   * Run every check on a translated plan.
   *
   * @param array{adminClients: array<int, array<string, mixed>>, orphans: array<int, array<string, mixed>>} $plan
   *        As Translator::translate() returns it
   * @return void
   */
  public function check(array $plan): void
  {
    foreach ($plan['orphans'] as $orphan) {
      $this->refuse(
        subject: self::clientSubject(client: $orphan),
        reason: 'its Admin client (Registry 4 id ' . $orphan['adminR4Id'] . ') does not exist in Registry 4'
      );
    }

    foreach ($plan['adminClients'] as $admin) {
      $this->checkAdminClient(admin: $admin);
    }
  }

  /**
   * Name an Admin client for the operator.
   *
   * @param array<string, mixed> $admin An Admin client plan
   * @return string
   */
  public static function adminSubject(array $admin): string
  {
    return 'Admin client "' . $admin['description'] . '" (Registry 4 id ' . $admin['r4Id']
      . ', CO ' . $admin['coId'] . ')';
  }

  /**
   * Name an OIDC client for the operator.
   *
   * @param array<string, mixed> $client A client plan
   * @return string
   */
  public static function clientSubject(array $client): string
  {
    return 'OIDC client "' . $client['fields']['name'] . '" (OA4MP client ID '
      . ($client['fields']['oa4mp_identifier'] ?? 'none') . ', Registry 4 id ' . $client['r4Id'] . ')';
  }

  /**
   * The checks on one Admin client and each of its clients.
   *
   * @param array<string, mixed> $admin An Admin client plan
   * @return void
   */
  private function checkAdminClient(array $admin): void
  {
    $subject = self::adminSubject(admin: $admin);
    $coId = $admin['coId'];
    $coExists = $coId !== null
      && $this->fetchTable('Cos')->find()->where(['Cos.id' => $coId])->count() > 0;

    if (!$coExists) {
      $this->refuse(subject: $subject, reason: 'its CO ' . var_export($coId, true) . ' is not in Registry 5');

      return;
    }

    $nameLength = mb_strlen((string)$admin['description']);

    if ($nameLength > self::SERVER_DESCRIPTION_SIZE) {
      $this->refuse(
        subject: $subject,
        reason: 'its name is ' . $nameLength . ' characters and a Registry 5 Server description holds '
          . self::SERVER_DESCRIPTION_SIZE . '; shorten it in Registry 4'
      );
    }

    $manageGroupId = $admin['fields']['manage_group_id'];

    if ($manageGroupId !== null && !$this->groupExists(groupId: $manageGroupId, coId: $coId)) {
      $this->refuse(
        subject: $subject,
        reason: 'its manager group (group id ' . $manageGroupId . ') is not a group of CO ' . $coId . ' in Registry 5'
      );
    }

    if ($admin['defaultDynamoCount'] > 1) {
      $this->refuse(
        subject: $subject,
        reason: 'it has ' . $admin['defaultDynamoCount'] . ' DynamoDB Default configurations; Registry 5 keeps one'
      );
    }

    $existing = $this->fetchTable('Oa4mpClient.Oa4mpAdminClients')->find()
      ->innerJoinWith('Servers')
      ->where([
        'Servers.co_id' => $coId,
        'Oa4mpAdminClients.serverurl' => (string)$admin['fields']['serverurl'],
        'Oa4mpAdminClients.admin_identifier' => (string)$admin['fields']['admin_identifier'],
      ])
      ->count();

    if ($existing > 0) {
      $this->refuse(
        subject: $subject,
        reason: 'CO ' . $coId . ' already has an Admin client in Registry 5 for the same OA4MP server and'
          . ' admin identifier; it was imported before or configured by hand'
      );
    }

    $namedIds = array_map(fn(array $named): int => $named['r4Id'], $admin['namedConfigs']);
    $adminEntity = Translator::adminClientEntity(plan: $admin);
    $adminShape = null;

    foreach ($admin['clients'] as $client) {
      $data = EntityAdapter::clientData(
        client: Translator::clientEntity(client: $client, adminR4Id: $admin['r4Id']),
        adminClient: $adminEntity
      );

      if ($this->checkClient(client: $client, data: $data, coId: $coId, namedIds: $namedIds)) {
        $adminShape ??= EntityAdapter::adminClient(adminClient: $adminEntity, withSecret: true);
        $this->checkServer(client: $client, data: $data, adminShape: $adminShape);
      }
    }
  }

  /**
   * The checks on one client that need no OA4MP call.
   *
   * @param array<string, mixed> $client   A client plan
   * @param array<string, mixed> $data     The client as EntityAdapter::clientData() gives it
   * @param int                  $coId     Its CO
   * @param array<int, int>      $namedIds The Registry 4 ids of its Admin client's Named configurations
   * @return bool True when none of them refused the client, so it is worth
   *              reading from OA4MP
   */
  private function checkClient(array $client, array $data, int $coId, array $namedIds): bool
  {
    $subject = self::clientSubject(client: $client);
    $before = count($this->refusals);

    if ($client['ldapConfigCount'] > 0) {
      $this->refuse(
        subject: $subject,
        reason: 'it uses LDAP claim sourcing, which the Registry 5 plugin does not offer'
      );
    }

    if ($client['dynamoConfigCount'] > 1) {
      $this->refuse(
        subject: $subject,
        reason: 'it has ' . $client['dynamoConfigCount'] . ' DynamoDB configurations; Registry 5 keeps one'
      );
    }

    if ($client['namedConfigR4Id'] !== null && !in_array($client['namedConfigR4Id'], $namedIds, true)) {
      $this->refuse(
        subject: $subject,
        reason: 'it uses Named configuration ' . $client['namedConfigR4Id'] . ', which its Admin client does not have'
      );
    }

    $groups = [
      'Editor group' => $client['accessControl']['fields']['group_id'] ?? null,
      'authorization group' => $client['authorization']['fields']['authz_group_id'] ?? null,
    ];

    foreach ($groups as $role => $groupId) {
      if ($groupId !== null && !$this->groupExists(groupId: $groupId, coId: $coId)) {
        $this->refuse(
          subject: $subject,
          reason: 'its ' . $role . ' (group id ' . $groupId . ') is not a group of CO ' . $coId . ' in Registry 5'
        );
      }
    }

    $reserved = ClientState::reservedClaimName(data: $data);

    foreach ($client['claims'] as $claim) {
      $this->checkClaim(subject: $subject, claim: $claim, coId: $coId, reserved: $reserved);
    }

    $urls = array_map(fn(array $callback): string => (string)$callback['fields']['url'], $client['callbacks']);

    foreach (array_unique(array_diff_assoc($urls, array_unique($urls))) as $url) {
      $this->refuse(
        subject: $subject,
        reason: 'it lists the Callback URL ' . $url . ' more than once, and Registry 5 allows each once; remove'
          . ' the repeat in Registry 4'
      );
    }

    $identifier = $client['fields']['oa4mp_identifier'];

    if ($identifier === null || $identifier === '') {
      $this->refuse(subject: $subject, reason: 'it has no OA4MP client ID');
    } elseif (
      $this->fetchTable('Oa4mpClient.Oa4mpOidcClients')->find()->where(['oa4mp_identifier' => $identifier])->count() > 0
    ) {
      $this->refuse(
        subject: $subject,
        reason: 'a client with this OA4MP client ID is already in Registry 5; it was imported before'
      );
    }

    return count($this->refusals) === $before;
  }

  /**
   * The checks on one claim: its name, its source, and the types its
   * constraints name.
   *
   * @param string               $subject  The client, named
   * @param array<string, mixed> $claim    A claim record
   * @param int                  $coId     The client's CO
   * @param string|null          $reserved The claim name the client's DynamoDB key claim keeps, if any
   * @return void
   */
  private function checkClaim(string $subject, array $claim, int $coId, ?string $reserved): void
  {
    $source = (string)($claim['fields']['source_model'] ?? '');
    $name = (string)($claim['fields']['claim_name'] ?? '');

    if ($reserved !== null && $name === $reserved) {
      $this->refuse(
        subject: $subject,
        reason: 'its claim "' . $name . '" has the name the DynamoDB claims script keeps for the key claim;'
          . ' rename the claim in Registry 4'
      );
    }

    if (!$this->sources->offers(source: $source)) {
      $this->refuse(
        subject: $subject,
        reason: 'its claim "' . $name . '" takes its value from ' . var_export($source, true)
          . ', which Registry 5 cannot supply'
      );

      return;
    }

    foreach ($claim['constraints'] as $constraint) {
      $field = (string)$constraint['fields']['constraint_field'];
      $value = (string)$constraint['fields']['constraint_value'];

      $spec = ClaimSources::constraints(source: $source)[$field] ?? null;

      if (
        ($spec['kind'] ?? null) === 'type'
        && !in_array($value, ClaimSources::constraintValues(
          source: $source,
          field: $field,
          types: $this->types(coId: $coId)[$source] ?? []
        ), true)
      ) {
        $this->refuse(
          subject: $subject,
          reason: 'its claim "' . $name . '" is limited to the ' . $source . ' type "' . $value
            . '", which CO ' . $coId . ' does not have in Registry 5'
        );
      }
    }
  }

  /**
   * Read the client from OA4MP and hold it against the record as it will be
   * stored: refuse a cfg in an older format, a client out of sync, and a
   * check that could not run.
   *
   * @param array<string, mixed> $client     A client plan
   * @param array<string, mixed> $data       The client as EntityAdapter::clientData() gives it
   * @param array<string, mixed> $adminShape Its Admin client, as EntityAdapter::adminClient() gives it with its
   *                                         secret
   * @return void
   */
  private function checkServer(array $client, array $data, array $adminShape): void
  {
    $subject = self::clientSubject(client: $client);

    try {
      $request = ServerClient::buildRequest(
        kind: 'read',
        adminClient: $adminShape,
        clientIdentifier: (string)$client['fields']['oa4mp_identifier']
      );
      $response = $this->transport->send(request: $request);
    } catch (RuntimeException $e) {
      $this->refuse(subject: $subject, reason: 'the check against OA4MP failed: the OA4MP server did not answer');

      return;
    }

    if ($response['status'] != 200) {
      $this->refuse(
        subject: $subject,
        reason: 'the check against OA4MP failed: the OA4MP server answered the client read with status '
          . $response['status']
      );

      return;
    }

    $object = Unmarshaller::decodeServerResponse(body: $response['body'], contentType: $response['contentType']);

    if (is_array($object) && !ClientState::usesNamedConfig(data: $data)) {
      try {
        $older = (new Unmarshaller(contract: $this->contract))
          ->unmarshallContent(oa4mpObject: $object)[Unmarshaller::OLDER_CFG_FORMAT_KEY] ?? null;
      } catch (Throwable $e) {
        // The comparison below reports a representation it cannot read.
        $older = null;
      }

      if ($older !== null) {
        $this->refuse(
          subject: $subject,
          reason: 'OA4MP holds its cfg in the older ' . $older . ' format, which the Registry 5 plugin does not read'
        );

        return;
      }
    }

    $verdict = Verdict::fromComparison(
      comparison: (new Comparator(contract: $this->contract))->compareToServerObject(
        curClient: $data,
        oa4mpObject: $object
      )
    );

    if ($verdict->checkFailed()) {
      $this->refuse(subject: $subject, reason: 'the check against OA4MP failed: ' . $verdict->reason);
    } elseif (!$verdict->isInSync()) {
      $this->refuse(
        subject: $subject,
        reason: 'it is out of sync with OA4MP (' . ($verdict->reason ?? 'no difference named') . ')'
      );
    }
  }

  /**
   * Whether a group of a CO exists in Registry 5.
   *
   * @param int $groupId Group id
   * @param int $coId    CO id
   * @return bool
   */
  private function groupExists(int $groupId, int $coId): bool
  {
    return $this->fetchTable('Groups')->find()
      ->where(['Groups.id' => $groupId, 'Groups.co_id' => $coId])
      ->count() > 0;
  }

  /**
   * The types of a CO a "type" constraint may name, by claim source: every
   * type of the CO for email addresses, identifiers and names, whatever its
   * status, and the SSH key types.
   *
   * @param int $coId CO id
   * @return array<string, array<int, string>>
   */
  private function types(int $coId): array
  {
    if (isset($this->typesByCo[$coId])) {
      return $this->typesByCo[$coId];
    }

    $types = [];

    foreach (self::TYPE_ATTRIBUTES as $source => $attribute) {
      $types[$source] = $this->fetchTable('Types')->find()
        ->where(['Types.co_id' => $coId, 'Types.attribute' => $attribute])
        ->all()
        ->extract('value')
        ->map(fn($value): string => (string)$value)
        ->toList();
    }

    $types['SshKey'] = [];

    if ($this->sources->offers(source: 'SshKey') && class_exists(self::SSH_KEY_TYPE_ENUM)) {
      $types['SshKey'] = array_map('strval', array_values(
        (new ReflectionClass(self::SSH_KEY_TYPE_ENUM))->getConstants()
      ));
    }

    return $this->typesByCo[$coId] = $types;
  }

  /**
   * Record a refusal.
   *
   * @param string $subject What is refused
   * @param string $reason  Why
   * @return void
   */
  private function refuse(string $subject, string $reason): void
  {
    $this->refusals[] = ['subject' => $subject, 'reason' => $reason];
  }
}
