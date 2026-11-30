<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claim Sources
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

namespace Oa4mpClient\Lib\Oa4mp;

use LogicException;

/**
 * The claim sources the Claims editor offers, and what a claim of each
 * source may hold. Framework-free.
 *
 * A source is offered when cfg_contract.json declares it and the running
 * Registry can supply its values:
 *
 * - Email addresses, group memberships, identifiers, names, person roles and
 *   Terms and Conditions agreements are part of Registry 5 itself.
 * - SSH keys come from the SshKeyAuthenticator plugin, so they are offered
 *   only while that plugin is active.
 * - Unix cluster accounts are offered only when two conditions both hold:
 *   the running Registry has Unix cluster accounts, and DynamoProvisioner on
 *   Registry 5 writes Unix cluster account records for the QDL to read.
 *   Neither holds yet, and neither has a signal the plugin can read, so
 *   both are reported as not met (see unixClusterConditions()). A test may
 *   report them met, the way TransportSeam lets a test replace the
 *   transport.
 *
 * The value fields and constraint choices are those of the 7.0.0 Claims
 * tab (View/Oa4mpClientClaims/fields.inc). A constraint of kind "type" takes
 * "all" or one of the types the caller supplies for the source: the CO's own
 * types for email addresses, identifiers and names, and the SSH key types.
 */
final class ClaimSources
{
  /**
   * The plugin that supplies SSH keys.
   */
  public const SSH_KEY_PLUGIN = 'SshKeyAuthenticator';

  /**
   * The constraint value that stands for every type.
   */
  public const ALL_TYPES = 'all';

  /**
   * What a claim of each source may hold, in the order the Claims editor
   * lists the sources. Each constraint is keyed by its constraint_field, in
   * the order a claim sends its constraints. A "type" constraint takes
   * ALL_TYPES or a type; a "checkbox" constraint takes its checked or its
   * unchecked value.
   */
  private const SPECS = [
    'EmailAddress' => [
      'valueFields' => ['mail'],
      'constraints' => [
        'type' => ['kind' => 'type'],
        'verified' => ['kind' => 'checkbox', 'checked' => 'true', 'unchecked' => 'false'],
      ],
    ],
    'CoGroupMember' => [
      'valueFields' => ['member'],
      'constraints' => [
        'owner' => ['kind' => 'checkbox', 'checked' => 'true', 'unchecked' => 'false'],
      ],
    ],
    'Identifier' => [
      'valueFields' => ['identifier'],
      'constraints' => [
        'type' => ['kind' => 'type'],
      ],
    ],
    'Name' => [
      'valueFields' => ['all', 'given', 'middle', 'family'],
      'constraints' => [
        'type' => ['kind' => 'type'],
        'primary' => ['kind' => 'checkbox', 'checked' => 'true', 'unchecked' => 'false'],
      ],
    ],
    'CoPersonRole' => [
      'valueFields' => ['all', 'affiliation', 'cou', 'title', 'o', 'ou'],
      'constraints' => [
        'status' => ['kind' => 'checkbox', 'checked' => 'active', 'unchecked' => 'any'],
      ],
    ],
    'SshKey' => [
      'valueFields' => ['all', 'skey', 'comment', 'type'],
      'constraints' => [
        'type' => ['kind' => 'type'],
      ],
    ],
    'CoTAndCAgreement' => [
      'valueFields' => ['all'],
      'constraints' => [],
    ],
    'UnixClusterAccount' => [
      'valueFields' => ['all', 'username', 'uid', 'gecos', 'login_shell', 'home_directory'],
      'constraints' => [],
    ],
  ];

  /**
   * The values a claim may take for its other enumerated settings, as the
   * 7.0.0 Claims tab offered them. An empty string means none.
   */
  public const VALUE_SELECTIONS = ['first', 'all'];

  public const JSON_FORMATS = ['string', 'number'];

  public const SERIALIZATIONS = ['json_array', 'delimited_string'];

  /**
   * The Unix cluster conditions a test reported, or null.
   *
   * @var array{0: bool, 1: bool}|null
   */
  private static ?array $reportedUnixCluster = null;

  /**
   * @param array<int, string> $contractSources       The sources cfg_contract.json declares
   * @param array<int, string> $activePlugins         The names of the Registry's active plugins
   * @param bool               $registryUnixClusters  Whether the Registry has Unix cluster accounts
   * @param bool               $provisionerUnixClusters Whether DynamoProvisioner writes Unix
   *        cluster account records
   */
  public function __construct(
    private array $contractSources,
    private array $activePlugins,
    private bool $registryUnixClusters,
    private bool $provisionerUnixClusters
  ) {
  }

  /**
   * The sources the running Registry can supply, with the Unix cluster
   * conditions as unixClusterConditions() reports them.
   *
   * @param CfgContract        $contract      The cfg capability contract
   * @param array<int, string> $activePlugins The names of the Registry's active plugins
   * @return self
   */
  public static function running(CfgContract $contract, array $activePlugins): self
  {
    [$registry, $provisioner] = self::unixClusterConditions();

    return new self(
      contractSources: $contract->names(group: 'source_model_values'),
      activePlugins: $activePlugins,
      registryUnixClusters: $registry,
      provisionerUnixClusters: $provisioner
    );
  }

  /**
   * Whether the running Registry has Unix cluster accounts, and whether
   * DynamoProvisioner on Registry 5 writes Unix cluster account records.
   *
   * Registry 5.3.0 has no Unix cluster accounts, and DynamoProvisioner's
   * registry-5 branch has its Unix cluster record code commented out, so
   * both are false. When either arrives, this is the one place that learns
   * to detect it.
   *
   * @return array{0: bool, 1: bool}
   */
  public static function unixClusterConditions(): array
  {
    return self::$reportedUnixCluster ?? [false, false];
  }

  /**
   * Report the Unix cluster conditions for the rest of a test, or stop
   * reporting them with null.
   *
   * @param array{0: bool, 1: bool}|null $conditions The Registry and the provisioner condition
   * @return void
   * @throws \LogicException Outside a test run.
   */
  public static function reportUnixCluster(?array $conditions): void
  {
    if ($conditions !== null && !CakeHttpTransport::underTest()) {
      throw new LogicException('The Unix cluster conditions can be reported only while a test suite runs');
    }

    self::$reportedUnixCluster = $conditions === null ? null : [(bool)$conditions[0], (bool)$conditions[1]];
  }

  /**
   * The sources the Claims editor offers, in the order it lists them.
   *
   * @return array<int, string>
   */
  public function offered(): array
  {
    return array_values(array_filter(
      array_keys(self::SPECS),
      fn(string $source): bool => $this->offers(source: $source)
    ));
  }

  /**
   * Whether the Claims editor offers a source.
   *
   * @param string $source The source_model value
   * @return bool
   */
  public function offers(string $source): bool
  {
    if (!isset(self::SPECS[$source]) || !in_array($source, $this->contractSources, true)) {
      return false;
    }

    return match ($source) {
      'SshKey' => in_array(self::SSH_KEY_PLUGIN, $this->activePlugins, true),
      'UnixClusterAccount' => $this->registryUnixClusters && $this->provisionerUnixClusters,
      default => true,
    };
  }

  /**
   * Every source this class describes, offered or not.
   *
   * @return array<int, string>
   */
  public static function known(): array
  {
    return array_keys(self::SPECS);
  }

  /**
   * The fields of a source a claim's value may come from.
   *
   * @param string $source The source_model value
   * @return array<int, string>
   */
  public static function valueFields(string $source): array
  {
    return self::SPECS[$source]['valueFields'] ?? [];
  }

  /**
   * The constraints a claim of a source may carry, keyed by
   * constraint_field, in the order a claim sends them.
   *
   * @param string $source The source_model value
   * @return array<string, array<string, string>>
   */
  public static function constraints(string $source): array
  {
    return self::SPECS[$source]['constraints'] ?? [];
  }

  /**
   * The values a constraint may take.
   *
   * @param string                $source The source_model value
   * @param string                $field  The constraint_field
   * @param array<int, string>    $types  The types offered for the source
   * @return array<int, string>           The values, or none when the source has no such constraint
   */
  public static function constraintValues(string $source, string $field, array $types): array
  {
    $spec = self::constraints(source: $source)[$field] ?? null;

    if ($spec === null) {
      return [];
    }

    if ($spec['kind'] === 'type') {
      return array_values(array_unique(array_merge([self::ALL_TYPES], array_map('strval', $types))));
    }

    return [$spec['checked'], $spec['unchecked']];
  }

  /**
   * Check a claim before it is sent: its source is offered, its value field
   * and enumerated settings are ones the editor offers, and each constraint
   * it carries applies to its source and has a value the editor offers.
   *
   * A constraint posted with no value is a problem, not a constraint left
   * out: the editor marks every constraint of a source as required.
   *
   * @param array<string, mixed>                $claim       The claim's settings, trimmed
   * @param array<string, string>               $constraints Constraint values by constraint_field
   * @param array<string, array<int, string>>   $types       The types offered, by source
   * @return array<string, array{0: string, 1: array<int, string>}> Problems by field: a message
   *         key and its parameters
   */
  public function problems(array $claim, array $constraints, array $types): array
  {
    $problems = [];
    $source = (string)($claim['source_model'] ?? '');

    if ($source !== '' && !$this->offers(source: $source)) {
      $problems['source_model'] = ['error.Oa4mpClaims.source_model', [$source]];

      return $problems;
    }

    $valueField = (string)($claim['source_model_claim_value_field'] ?? '');

    if ($source !== '' && $valueField !== '' && !in_array($valueField, self::valueFields(source: $source), true)) {
      $problems['source_model_claim_value_field'] = ['error.Oa4mpClaims.offered', []];
    }

    $enumerations = [
      'claim_value_selection' => self::VALUE_SELECTIONS,
      'claim_value_json_format' => self::JSON_FORMATS,
      'claim_multiple_value_serialization' => self::SERIALIZATIONS,
    ];

    foreach ($enumerations as $field => $allowed) {
      $value = (string)($claim[$field] ?? '');

      if ($value !== '' && !in_array($value, $allowed, true)) {
        $problems[$field] = ['error.Oa4mpClaims.offered', []];
      }
    }

    if (
      ($claim['claim_multiple_value_serialization'] ?? '') === 'delimited_string'
      && (string)($claim['claim_value_string_serialization_delimiter'] ?? '') === ''
    ) {
      $problems['claim_value_string_serialization_delimiter'] = ['error.Oa4mpClaims.delimiter', []];
    }

    foreach ($constraints as $field => $value) {
      $field = (string)$field;
      $value = (string)$value;

      if (!isset(self::constraints(source: $source)[$field])) {
        $problems['constraints.' . $field] = ['error.Oa4mpClaims.constraint.field', [$field]];
      } elseif ($value === '') {
        $problems['constraints.' . $field] = ['error.Oa4mpClaims.constraint.empty', [$field]];
      } elseif (
        !in_array($value, self::constraintValues(source: $source, field: $field, types: $types[$source] ?? []), true)
      ) {
        $problems['constraints.' . $field] = ['error.Oa4mpClaims.constraint.value', [$field]];
      }
    }

    return $problems;
  }
}
