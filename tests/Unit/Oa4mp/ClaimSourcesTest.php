<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claim Sources Test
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

namespace Oa4mpClient\Test\Unit\Oa4mp;

use LogicException;
use Oa4mpClient\Lib\Oa4mp\CfgContract;
use Oa4mpClient\Lib\Oa4mp\ClaimSources;
use Oa4mpClient\Lib\Oa4mp\ClientState;
use PHPUnit\Framework\TestCase;

/**
 * The Claims editor offers each claim source in cfg_contract.json that the
 * running Registry can supply, and checks a claim against what it offers.
 */
class ClaimSourcesTest extends TestCase
{
  /**
   * The sources Registry 5 supplies itself, whatever plugins are active.
   */
  private const CORE_SOURCES = [
    'EmailAddress',
    'CoGroupMember',
    'Identifier',
    'Name',
    'CoPersonRole',
    'CoTAndCAgreement',
  ];

  /**
   * Stop reporting Unix cluster conditions.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    ClaimSources::reportUnixCluster(null);
  }

  /**
   * The sources cfg_contract.json declares.
   *
   * @return array<int, string>
   */
  private function contractSources(): array
  {
    return CfgContract::shipped()->names(group: 'source_model_values');
  }

  /**
   * Sources with the given plugins active and Unix cluster conditions.
   *
   * @param array<int, string> $plugins     Active plugins
   * @param bool               $registry    Whether the Registry has Unix cluster accounts
   * @param bool               $provisioner Whether DynamoProvisioner writes their records
   * @return ClaimSources
   */
  private function sources(array $plugins, bool $registry = false, bool $provisioner = false): ClaimSources
  {
    return new ClaimSources(
      contractSources: $this->contractSources(),
      activePlugins: $plugins,
      registryUnixClusters: $registry,
      provisionerUnixClusters: $provisioner
    );
  }

  /**
   * Every source the contract declares is described, so none can be
   * offered without the settings the editor needs for it, and nothing is
   * described that the contract does not declare.
   */
  public function testEveryContractSourceIsDescribed(): void
  {
    $declared = $this->contractSources();
    $known = ClaimSources::known();
    sort($declared);
    sort($known);

    $this->assertSame($declared, $known);

    foreach (ClaimSources::known() as $source) {
      $this->assertNotEmpty(ClaimSources::valueFields(source: $source), $source);
    }
  }

  /**
   * With no Unix cluster support, Unix cluster accounts are not offered;
   * one condition alone is not enough; with both reported met, they are.
   */
  public function testUnixClusterAccountsNeedBothConditions(): void
  {
    $plugins = [ClaimSources::SSH_KEY_PLUGIN];

    $this->assertFalse($this->sources(plugins: $plugins)->offers(source: 'UnixClusterAccount'));
    $this->assertFalse($this->sources(plugins: $plugins, registry: true)->offers(source: 'UnixClusterAccount'));
    $this->assertFalse($this->sources(plugins: $plugins, provisioner: true)->offers(source: 'UnixClusterAccount'));
    $this->assertTrue(
      $this->sources(plugins: $plugins, registry: true, provisioner: true)->offers(source: 'UnixClusterAccount')
    );
    $this->assertSame(
      array_merge(self::CORE_SOURCES, ['SshKey', 'UnixClusterAccount']),
      $this->sorted($this->sources(plugins: $plugins, registry: true, provisioner: true)->offered())
    );
  }

  /**
   * The running Registry reports neither Unix cluster condition today, so
   * Unix cluster accounts are not offered until a test reports both met.
   */
  public function testTheRunningRegistryOffersUnixClusterAccountsOnlyWhenBothConditionsAreReported(): void
  {
    $contract = CfgContract::shipped();

    $this->assertSame([false, false], ClaimSources::unixClusterConditions());
    $offered = fn(): array => ClaimSources::running(contract: $contract, activePlugins: [])->offered();

    $this->assertNotContains('UnixClusterAccount', $offered());

    ClaimSources::reportUnixCluster([true, false]);
    $this->assertNotContains('UnixClusterAccount', $offered());

    ClaimSources::reportUnixCluster([true, true]);
    $this->assertContains('UnixClusterAccount', $offered());

    ClaimSources::reportUnixCluster(null);
    $this->assertSame([false, false], ClaimSources::unixClusterConditions());
  }

  /**
   * Outside a test run the conditions cannot be reported.
   */
  public function testTheConditionsCannotBeReportedOutsideATestRun(): void
  {
    $saved = getenv('OA4MP_TEST_SUITE');
    putenv('OA4MP_TEST_SUITE');

    try {
      $this->expectException(LogicException::class);
      ClaimSources::reportUnixCluster([true, true]);
    } finally {
      putenv('OA4MP_TEST_SUITE=' . $saved);
    }
  }

  /**
   * With the SSH key plugin inactive, SSH keys are not offered; the sources
   * Registry supplies itself are offered either way.
   */
  public function testSshKeysNeedTheSshKeyPlugin(): void
  {
    $this->assertSame(self::CORE_SOURCES, $this->sorted($this->sources(plugins: ['CoreServer'])->offered()));
    $this->assertFalse($this->sources(plugins: [])->offers(source: 'SshKey'));
    $this->assertTrue($this->sources(plugins: [ClaimSources::SSH_KEY_PLUGIN])->offers(source: 'SshKey'));
  }

  /**
   * A source the contract does not declare is never offered, even one this
   * class describes; nor is a source it does not describe.
   */
  public function testOnlyDeclaredSourcesAreOffered(): void
  {
    $sources = new ClaimSources(
      contractSources: ['Identifier', 'LdapAttribute'],
      activePlugins: [ClaimSources::SSH_KEY_PLUGIN],
      registryUnixClusters: true,
      provisionerUnixClusters: true
    );

    $this->assertSame(['Identifier'], $sources->offered());
    $this->assertFalse($sources->offers(source: 'LdapAttribute'));
  }

  /**
   * Every claim of the claims Parity fixtures passes the checks, with the
   * types its constraints name offered: the editor can write each of them.
   */
  public function testEveryParityFixtureClaimPassesTheChecks(): void
  {
    $sources = $this->sources(plugins: [ClaimSources::SSH_KEY_PLUGIN], registry: true, provisioner: true);
    $checked = 0;

    foreach (MarshallerParityTest::fixtureNames() as $name) {
      if (!str_starts_with($name, 'claims-')) {
        continue;
      }

      foreach (MarshallerParityTest::fixture(name: $name)['data']['Oa4mpClientClaim'] as $claim) {
        $constraints = [];
        $types = [];

        foreach ($claim['Oa4mpClientClaimConstraint'] as $constraint) {
          $constraints[$constraint['constraint_field']] = $constraint['constraint_value'];

          if ($constraint['constraint_field'] === 'type') {
            $types[$claim['source_model']][] = $constraint['constraint_value'];
          }
        }

        $this->assertSame(
          [],
          $sources->problems(claim: $claim, constraints: $constraints, types: $types),
          $name . ' ' . $claim['claim_name']
        );
        $checked++;
      }
    }

    $this->assertSame(15, $checked, 'two claims for each source but Terms and Conditions, which has one');
  }

  /**
   * A constraint without a value, a constraint that does not apply to the
   * source, a type the CO does not have, and a setting the editor does not
   * offer are each refused, by field.
   */
  public function testAClaimTheEditorDoesNotOfferIsRefused(): void
  {
    $sources = $this->sources(plugins: []);
    $claim = [
      'claim_name' => 'email',
      'source_model' => 'EmailAddress',
      'source_model_claim_value_field' => 'mail',
      'claim_value_selection' => 'first',
      'claim_value_json_format' => 'string',
    ];
    $types = ['EmailAddress' => ['official']];

    $this->assertSame([], $sources->problems(
      claim: $claim,
      constraints: ['type' => 'official', 'verified' => 'true'],
      types: $types
    ));
    $this->assertSame([], $sources->problems(claim: $claim, constraints: ['type' => 'all'], types: $types));

    $this->assertSame(
      ['constraints.type' => ['error.Oa4mpClaims.constraint.empty', ['type']]],
      $sources->problems(claim: $claim, constraints: ['type' => '', 'verified' => 'true'], types: $types)
    );
    $this->assertSame(
      ['constraints.type' => ['error.Oa4mpClaims.constraint.value', ['type']]],
      $sources->problems(claim: $claim, constraints: ['type' => 'personal'], types: $types)
    );
    $this->assertSame(
      ['constraints.verified' => ['error.Oa4mpClaims.constraint.value', ['verified']]],
      $sources->problems(claim: $claim, constraints: ['verified' => 'yes'], types: $types)
    );
    $this->assertSame(
      ['constraints.owner' => ['error.Oa4mpClaims.constraint.field', ['owner']]],
      $sources->problems(claim: $claim, constraints: ['owner' => 'true'], types: $types)
    );
    $this->assertSame(
      [
        'source_model_claim_value_field' => ['error.Oa4mpClaims.offered', []],
        'claim_value_json_format' => ['error.Oa4mpClaims.offered', []],
        'claim_value_string_serialization_delimiter' => ['error.Oa4mpClaims.delimiter', []],
      ],
      $sources->problems(
        claim: [
          'source_model_claim_value_field' => 'identifier',
          'claim_value_json_format' => 'boolean',
          'claim_multiple_value_serialization' => 'delimited_string',
        ] + $claim,
        constraints: [],
        types: $types
      )
    );
    $this->assertSame(
      ['source_model' => ['error.Oa4mpClaims.source_model', ['SshKey']]],
      $sources->problems(
        claim: ['source_model' => 'SshKey', 'source_model_claim_value_field' => 'all'] + $claim,
        constraints: [],
        types: $types
      )
    );
  }

  /**
   * The reserved claim name follows the key claim of the configuration the
   * cfg is built from: the client's own when it has one, otherwise the
   * Default; with neither there is none.
   */
  public function testTheReservedClaimNameFollowsTheEffectiveDynamoConfiguration(): void
  {
    $default = MarshallerParityTest::fixture(name: 'dynamo-default')['data'];
    $perClient = MarshallerParityTest::fixture(name: 'dynamo-per-client')['data'];

    $this->assertSame('cilogon_sub', ClientState::reservedClaimName(data: $default));
    $this->assertSame('cilogon_uid', ClientState::reservedClaimName(data: $perClient));

    $perClient['Oa4mpClientDynamoConfig'] = array_fill_keys(array_keys($perClient['Oa4mpClientDynamoConfig']), null);
    $this->assertSame('cilogon_sub', ClientState::reservedClaimName(data: $perClient));

    $perClient['Oa4mpClientCoAdminClient']['DefaultDynamoConfig'] = [];
    $this->assertNull(ClientState::reservedClaimName(data: $perClient));
  }

  /**
   * Sources in the order of CORE_SOURCES, then the others.
   *
   * @param array<int, string> $sources Sources
   * @return array<int, string>
   */
  private function sorted(array $sources): array
  {
    $core = array_values(array_intersect(self::CORE_SOURCES, $sources));
    $other = array_values(array_diff($sources, self::CORE_SOURCES));
    sort($other);

    return array_merge($core, $other);
  }
}
