<?php
/**
 * COmanage Registry Oa4mpClient Plugin Catch-up Check Test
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

namespace Oa4mpClient\Test\Unit;

use Oa4mpClient\Tool\CatchUpCheck;
use PHPUnit\Framework\TestCase;

/**
 * The Catch-up record check. Changes on main are injected, and git is
 * replaced by a recording runner, so these run with no git and no network.
 */
class CatchUpCheckTest extends TestCase
{
  private const SHA_A = 'aaaaaaa111111111111111111111111111111111';
  private const BASE = '1111111111111111111111111111111111111111';
  private const SHA_B = 'bbbbbbb222222222222222222222222222222222';

  /**
   * A change on main with no row fails the check, and the report names it.
   */
  public function testChangeWithNoRowFailsAndIsNamed(): void
  {
    $result = $this->checkRecord(
      $this->record(['aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100']),
      [$this->change(self::SHA_A, 90), $this->change(self::SHA_B, 91)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(['bbbbbbb cilogon/Oa4mpClient#91 has no row in the record'], $result['problems']);
    $this->assertStringContainsString('bbbbbbb cilogon/Oa4mpClient#91: NO ROW', $this->render($result));
  }

  /**
   * A pending row holds the check back.
   */
  public function testPendingRowFails(): void
  {
    $result = $this->checkRecord(
      $this->record(['aaaaaaa | cilogon/Oa4mpClient#90 | pending | not yet looked at']),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertCount(1, $result['problems']);
    $this->assertStringContainsString('is still pending', $result['problems'][0]);
    $this->assertStringEndsWith("FAIL: 1 problem(s); see docs/catch-up.md.\n", $this->render($result));
  }

  /**
   * A record where every change is ported or not applicable passes.
   */
  public function testEveryRowPortedOrNotApplicablePasses(): void
  {
    $result = $this->checkRecord(
      $this->record([
        'aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
        '`bbbbbbb2` | cilogon/Oa4mpClient#91 | not-applicable | LDAP claim sourcing is not part of Registry 5',
      ]),
      [$this->change(self::SHA_A, 90), $this->change(self::SHA_B, 91)]
    );

    $this->assertSame([], $result['problems']);
    $this->assertTrue($result['passed']);
    $this->assertStringContainsString('PASS: every change on main', $this->render($result));
  }

  /**
   * A status other than ported, not-applicable or pending fails.
   */
  public function testUnknownStatusFails(): void
  {
    $result = $this->checkRecord(
      $this->record(['aaaaaaa | cilogon/Oa4mpClient#90 | done | cilogon/Oa4mpClient#100']),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertCount(1, $result['problems']);
    $this->assertStringContainsString("unknown status 'done'", $result['problems'][0]);
  }

  /**
   * A change to the shared cfg contract is named in its own section,
   * whatever its status.
   */
  public function testContractChangeIsNamedSeparately(): void
  {
    $result = $this->checkRecord(
      $this->record([
        'aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
        'bbbbbbb | cilogon/Oa4mpClient#91 | ported | cilogon/Oa4mpClient#101',
      ]),
      [
        $this->change(self::SHA_A, 90, ['src/Lib/Oa4mp/Marshaller.php']),
        $this->change(self::SHA_B, 91, ['cfg_contract.json', 'cfg_format.md']),
      ]
    );

    $this->assertTrue($result['passed']);
    $this->assertSame([self::SHA_B], array_column($result['contract'], 'sha'));

    $report = $this->render($result);
    $section = substr($report, strpos($report, 'Changes to cfg_contract.json'));
    $this->assertStringContainsString('bbbbbbb cilogon/Oa4mpClient#91', $section);
    $this->assertStringNotContainsString('aaaaaaa', $section);
  }

  /**
   * The record kept in this repository parses, with known statuses only.
   * Whether it is level with main needs git and main, which the fast suite
   * does not have; bin/catch-up-check.php answers that.
   */
  public function testRepositoryRecordParses(): void
  {
    $markdown = file_get_contents(dirname(__DIR__, 2) . '/docs/catch-up.md');
    $this->assertIsString($markdown);

    $record = CatchUpCheck::parseRecord($markdown);

    $this->assertSame([], $record['problems']);
    $this->assertNotEmpty($record['rows']);

    foreach ($record['rows'] as $row) {
      $this->assertContains($row['status'], [...CatchUpCheck::DONE_STATUSES, CatchUpCheck::PENDING]);
    }
  }

  /**
   * Changes come from main's first-parent history after the baseline tag,
   * oldest first, with each change's files taken against its first parent.
   */
  public function testChangesAreReadFromFirstParentHistory(): void
  {
    $calls = [];
    $runner = function (array $args) use (&$calls): array {
      $calls[] = $args;
      $command = implode(' ', array_slice($args, 2));

      $log = self::SHA_A . "\tp1 p2\tMerge pull request #90 from someone/branch\n"
        . self::SHA_B . "\tp3\tFix a typo (#91)\n";

      return match (true) {
        str_starts_with($command, 'rev-parse') && str_contains($command, 'upstream/main') => [0, self::SHA_B . "\n"],
        str_starts_with($command, 'rev-parse') => [0, self::BASE . "\n"],
        str_starts_with($command, 'merge-base') => [0, ''],
        str_starts_with($command, 'log') => [0, $log],
        str_contains($command, self::SHA_A) => [0, "cfg_contract.json\nREADME.md\n"],
        default => [0, "README.md\n"],
      };
    };

    $listed = CatchUpCheck::listChanges('/repo', 'upstream/main', $runner);

    $this->assertSame(self::SHA_B, $listed['sha']);
    $this->assertSame([90, 91], array_column($listed['changes'], 'pr'));
    $this->assertSame(['cfg_contract.json', 'README.md'], $listed['changes'][0]['files']);
    $this->assertContains(
      ['-C', '/repo', 'rev-parse', '--verify', '--end-of-options', '7.0.0^{commit}'],
      $calls
    );
    $this->assertContains(
      ['-C', '/repo', 'log', '--first-parent', '--reverse', '--format=%H%x09%P%x09%s',
        self::BASE . '..' . self::SHA_B],
      $calls
    );
    $this->assertContains(
      ['-C', '/repo', 'diff-tree', '--no-commit-id', '--name-only', '-r', 'p1', self::SHA_A],
      $calls
    );
  }

  /**
   * Two rows for one change hold the check back.
   */
  public function testDuplicateRowsFail(): void
  {
    $result = $this->checkRecord(
      $this->record([
        'aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
        'aaaaaaa111 | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
      ]),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(
      ['aaaaaaa cilogon/Oa4mpClient#90 has 2 rows in the record; keep one'],
      $result['problems']
    );
  }

  /**
   * A row must cite the change's upstream pull request, owner-qualified.
   */
  public function testWrongPullRequestCitationFails(): void
  {
    $result = $this->checkRecord(
      $this->record(['aaaaaaa | #90 | ported | cilogon/Oa4mpClient#100']),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(
      ["aaaaaaa cilogon/Oa4mpClient#90 is cited as '#90' (line 5); expected cilogon/Oa4mpClient#90"],
      $result['problems']
    );
  }

  /**
   * A row must name the Registry 5 change or the reason it does not apply.
   */
  public function testRowWithoutChangeOrReasonFails(): void
  {
    $result = $this->checkRecord(
      $this->record(['aaaaaaa | cilogon/Oa4mpClient#90 | not-applicable | -']),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(
      ['aaaaaaa cilogon/Oa4mpClient#90 names neither the Registry 5 change nor the reason it does not '
        . 'apply (line 5)'],
      $result['problems']
    );
  }

  /**
   * A row naming no change on main after the baseline holds the check back.
   */
  public function testRowNamingNoChangeFails(): void
  {
    $result = $this->checkRecord(
      $this->record([
        'aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
        'ccccccc | cilogon/Oa4mpClient#92 | ported | cilogon/Oa4mpClient#101',
      ]),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(
      ['the row for ccccccc (line 6) names no change on main after 7.0.0'],
      $result['problems']
    );
  }

  /**
   * Malformed rows and a record with no table are reported, and reported
   * problems fail the check even when every change has a good row.
   */
  public function testMalformedRecordIsReported(): void
  {
    $result = $this->checkRecord(
      $this->record([
        'aaaaaaa | cilogon/Oa4mpClient#90 | ported | cilogon/Oa4mpClient#100',
        'bbbbbbb | cilogon/Oa4mpClient#91 | ported',
        'zzzzzzz | cilogon/Oa4mpClient#91 | ported | cilogon/Oa4mpClient#101',
      ]),
      [$this->change(self::SHA_A, 90)]
    );

    $this->assertFalse($result['passed']);
    $this->assertSame(
      [
        'line 6: a record row has four cells (merge, pull request, status, Registry 5 change or reason); '
          . 'this one has 3',
        "line 7: 'zzzzzzz' is not a commit id of at least seven hex digits",
      ],
      $result['problems']
    );

    $this->assertSame(
      ["the record has no table whose first column is 'Merge'"],
      CatchUpCheck::parseRecord("# Catch-up record\n\nNo table here.\n")['problems']
    );
  }

  /**
   * A ref whose history does not contain the baseline is refused, so a
   * wrong or shallow ref cannot pass with no changes listed.
   */
  public function testRefWithoutTheBaselineIsRefused(): void
  {
    $runner = fn (array $args): array => match ($args[2]) {
      'rev-parse' => [0, self::BASE . "\n"],
      'merge-base' => [1, ''],
      default => [0, ''],
    };

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('other does not contain release 7.0.0');

    CatchUpCheck::listChanges('/repo', 'other', $runner);
  }

  /**
   * Parse a record and check it against changes.
   *
   * @param string                     $markdown The record
   * @param list<array<string, mixed>> $changes  Changes on main
   * @return array<string, mixed> The check result
   */
  private function checkRecord(string $markdown, array $changes): array
  {
    $record = CatchUpCheck::parseRecord($markdown);

    return CatchUpCheck::check($record['rows'], $changes, $record['problems']);
  }

  /**
   * Render a result the way the command does.
   *
   * @param array<string, mixed> $result A check result
   * @return string The report
   */
  private function render(array $result): string
  {
    return CatchUpCheck::report($result, 'test', count($result['lines']));
  }

  /**
   * A Catch-up record with the given rows.
   *
   * @param list<string> $rows Cells separated by pipes, without the outer pipes
   * @return string The record
   */
  private function record(array $rows): string
  {
    $lines = [
      '# Catch-up record',
      '',
      '| Merge | Pull request | Status | Registry 5 change or reason |',
      '|---|---|---|---|',
    ];

    foreach ($rows as $row) {
      $lines[] = "| $row |";
    }

    return implode("\n", [...$lines, '', 'Trailing text.']) . "\n";
  }

  /**
   * A change merged to main.
   *
   * @param string       $sha   Its full commit id
   * @param int          $pr    Its upstream pull request
   * @param list<string> $files The files it changed
   * @return array<string, mixed> The change
   */
  private function change(string $sha, int $pr, array $files = ['README.md']): array
  {
    return [
      'sha' => $sha,
      'subject' => "Merge pull request #$pr from someone/branch",
      'pr' => $pr,
      'files' => $files,
    ];
  }
}
