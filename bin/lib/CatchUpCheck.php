<?php
/**
 * COmanage Registry Oa4mpClient Plugin Catch-up Check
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

namespace Oa4mpClient\Tool;

/**
 * Checks the Catch-up record (docs/catch-up.md) against the Registry 4
 * line's main branch.
 *
 * Every change that reached main after release 7.0.0 must have a row in the
 * record whose status is ported or not-applicable. A change with no row, a
 * row still pending, a row with any other status, and a row that names no
 * such change all fail the check. Changes that touch cfg_contract.json are
 * listed separately, because that contract is shared by both editions.
 *
 * A change is a commit on main's first-parent history: a pull request's
 * merge commit, or a commit pushed to main directly, which would otherwise
 * slip past a list of merges alone.
 *
 * Reading and comparing take no I/O, so the fast suite drives them with
 * injected changes. Only listChanges() runs git, through a runner that tests
 * replace.
 */
class CatchUpCheck
{
  /** The Registry 4 release this edition started from. */
  public const BASELINE = '7.0.0';

  /** The cfg capability contract both editions share. */
  public const CONTRACT_FILE = 'cfg_contract.json';

  /** The repository whose pull requests the record cites. */
  public const UPSTREAM = 'cilogon/Oa4mpClient';

  /** Statuses that let a release go ahead. */
  public const DONE_STATUSES = ['ported', 'not-applicable'];

  /** The one status that holds a release back. */
  public const PENDING = 'pending';

  /**
   * Read the record table out of the Catch-up record.
   *
   * The record is the first Markdown table whose first header cell is
   * "Merge". Its columns are the merge commit, the upstream pull request,
   * the status, and the Registry 5 change or the reason it does not apply.
   *
   * @param string $markdown The text of docs/catch-up.md
   * @return array{rows: list<array<string, string>>, problems: list<string>}
   */
  public static function parseRecord(string $markdown): array
  {
    $rows = [];
    $problems = [];
    $inTable = false;
    $seenTable = false;

    foreach (explode("\n", $markdown) as $number => $line) {
      $line = trim($line);

      if (!str_starts_with($line, '|')) {
        if ($inTable) {
          // The record ends at the first line that is not a table row.
          break;
        }

        continue;
      }

      $cells = self::cells($line);

      if (!$inTable) {
        if (!$seenTable && strcasecmp($cells[0], 'Merge') === 0) {
          $inTable = true;
          $seenTable = true;
        }

        continue;
      }

      // The separator row under the header.
      if (preg_match('/^\|[\s:|-]+\|$/', $line)) {
        continue;
      }

      $where = 'line ' . ($number + 1);

      if (count($cells) !== 4) {
        $problems[] = "$where: a record row has four cells (merge, pull request, status, "
          . "Registry 5 change or reason); this one has " . count($cells);
        continue;
      }

      $merge = strtolower(trim($cells[0], '`'));

      if (!preg_match('/^[0-9a-f]{7,40}$/', $merge)) {
        $problems[] = "$where: '{$cells[0]}' is not a commit id of at least seven hex digits";
        continue;
      }

      $rows[] = [
        'merge' => $merge,
        'pr' => $cells[1],
        'status' => strtolower(trim($cells[2], '`')),
        'note' => $cells[3],
        'where' => $where,
      ];
    }

    if (!$seenTable) {
      $problems[] = "the record has no table whose first column is 'Merge'";
    }

    return ['rows' => $rows, 'problems' => $problems];
  }

  /**
   * Compare the record's rows with the changes on main.
   *
   * @param list<array<string, string>> $rows     Rows from parseRecord()
   * @param list<array<string, mixed>>  $changes  Changes, oldest first, each
   *   with sha (full), subject, pr (int or null) and files (list of paths)
   * @param list<string>                $problems Problems already found in the record
   * @return array{passed: bool, problems: list<string>, contract: list<array<string, mixed>>,
   *   lines: list<string>}
   */
  public static function check(array $rows, array $changes, array $problems = []): array
  {
    $lines = [];
    $contract = [];
    $matched = [];

    foreach ($changes as $change) {
      $sha = $change['sha'];
      $short = substr($sha, 0, 7);
      $label = $short . ' ' . self::describeChange($change);

      if (in_array(self::CONTRACT_FILE, $change['files'], true)) {
        $contract[] = $change;
      }

      $found = array_keys(array_filter(
        $rows,
        fn (array $row): bool => str_starts_with($sha, $row['merge'])
      ));

      if (empty($found)) {
        $problems[] = "$label has no row in the record";
        $lines[] = "  $label: NO ROW";
        continue;
      }

      if (count($found) > 1) {
        $problems[] = "$label has " . count($found) . ' rows in the record; keep one';
      }

      foreach ($found as $index) {
        $matched[$index] = true;
      }

      $row = $rows[$found[0]];
      $lines[] = "  $label: {$row['status']}";

      if ($row['status'] === self::PENDING) {
        $problems[] = "$label is still pending ({$row['where']})";
      } elseif (!in_array($row['status'], self::DONE_STATUSES, true)) {
        $problems[] = "$label has the unknown status '{$row['status']}' ({$row['where']}); use "
          . implode(', ', [...self::DONE_STATUSES, self::PENDING]);
      }

      if ($change['pr'] !== null && $row['pr'] !== self::UPSTREAM . '#' . $change['pr']) {
        $problems[] = "$label is cited as '{$row['pr']}' ({$row['where']}); expected "
          . self::UPSTREAM . '#' . $change['pr'];
      }

      if (trim($row['note']) === '' || trim($row['note']) === '-') {
        $problems[] = "$label names neither the Registry 5 change nor the reason it does not "
          . "apply ({$row['where']})";
      }
    }

    foreach ($rows as $index => $row) {
      if (!isset($matched[$index])) {
        $problems[] = "the row for {$row['merge']} ({$row['where']}) names no change on main "
          . 'after ' . self::BASELINE;
      }
    }

    return [
      'passed' => empty($problems),
      'problems' => $problems,
      'contract' => $contract,
      'lines' => $lines,
    ];
  }

  /**
   * Render a check result for a terminal or a CI job summary.
   *
   * @param array<string, mixed> $result      From check()
   * @param string               $description What was compared, for the first line
   * @param int                  $count       How many changes were compared
   * @return string The report, ending with a PASS or FAIL line
   */
  public static function report(array $result, string $description, int $count): string
  {
    $out = [$description];
    $out[] = "Changes on main after " . self::BASELINE . ": $count";
    array_push($out, ...$result['lines']);

    $out[] = 'Changes to ' . self::CONTRACT_FILE . ' (shared by both editions; make the same '
      . 'change here, with the same contract_version):';

    if (empty($result['contract'])) {
      $out[] = '  none';
    }

    foreach ($result['contract'] as $change) {
      $out[] = '  ' . substr($change['sha'], 0, 7) . ' ' . self::describeChange($change);
    }

    if ($result['passed']) {
      $out[] = 'PASS: every change on main after ' . self::BASELINE
        . ' is ported or not applicable.';
    } else {
      $out[] = 'Problems:';

      foreach ($result['problems'] as $problem) {
        $out[] = "  $problem";
      }

      $out[] = 'FAIL: ' . count($result['problems']) . ' problem(s); see docs/catch-up.md.';
    }

    return implode("\n", $out) . "\n";
  }

  /**
   * List the changes on main after the baseline, oldest first.
   *
   * @param string        $repo   A checkout holding both the baseline tag and $ref
   * @param string        $ref    The Registry 4 line's main branch, as a commit-ish
   * @param callable|null $runGit Takes a list of git arguments and returns
   *   [exit status, standard output, standard error]; defaults to running git
   * @return array{sha: string, changes: list<array<string, mixed>>}
   * @throws \RuntimeException When git fails or the refs do not fit together
   */
  public static function listChanges(string $repo, string $ref, ?callable $runGit = null): array
  {
    $runGit ??= self::runGit(...);
    $git = function (array $args) use ($repo, $runGit): string {
      [$status, $out, $err] = array_pad($runGit(['-C', $repo, ...$args]), 3, '');

      if ($status !== 0) {
        throw new \RuntimeException('git ' . implode(' ', $args) . " exited $status: " . trim($err));
      }

      return $out;
    };

    $sha = trim($git(['rev-parse', '--verify', '--end-of-options', $ref . '^{commit}']));
    $base = trim($git(['rev-parse', '--verify', '--end-of-options', self::BASELINE . '^{commit}']));

    [$ancestor] = $runGit(['-C', $repo, 'merge-base', '--is-ancestor', $base, $sha]);

    if ($ancestor !== 0) {
      throw new \RuntimeException(
        "$ref does not contain release " . self::BASELINE . '; name the main branch of '
        . self::UPSTREAM
      );
    }

    $log = $git(['log', '--first-parent', '--reverse', '--format=%H%x09%P%x09%s', $base . '..' . $sha]);
    $changes = [];

    foreach (explode("\n", $log) as $line) {
      if ($line === '') {
        continue;
      }

      [$commit, $parents, $subject] = array_pad(explode("\t", $line, 3), 3, '');
      $parent = explode(' ', $parents)[0];
      $files = $git(['diff-tree', '--no-commit-id', '--name-only', '-r', $parent, $commit]);

      $changes[] = [
        'sha' => $commit,
        'subject' => $subject,
        'pr' => self::pullRequest($subject),
        'files' => array_values(array_filter(explode("\n", $files), fn (string $f): bool => $f !== '')),
      ];
    }

    return ['sha' => $sha, 'changes' => $changes];
  }

  /**
   * The command-line entry point.
   *
   * @param list<string> $argv The script's arguments, script name first
   * @return int 0 when level with main, 1 when not, 64 on a usage or git error
   */
  public static function main(array $argv): int
  {
    if (count($argv) !== 2 || str_starts_with($argv[1], '-')) {
      fwrite(STDERR, "Usage: php bin/catch-up-check.php <the Registry 4 line's main, as a commit-ish>\n"
        . "  for example upstream/main, or a ref fetched from https://github.com/"
        . self::UPSTREAM . "\n");

      return 64;
    }

    $root = dirname(__DIR__, 2);
    $recordPath = $root . '/docs/catch-up.md';
    $markdown = @file_get_contents($recordPath);

    if ($markdown === false) {
      fwrite(STDERR, "Cannot read $recordPath\n");

      return 64;
    }

    try {
      $listed = self::listChanges($root, $argv[1]);
    } catch (\RuntimeException $e) {
      fwrite(STDERR, $e->getMessage() . "\n");

      return 64;
    }

    $record = self::parseRecord($markdown);
    $result = self::check($record['rows'], $listed['changes'], $record['problems']);

    echo self::report(
      $result,
      "Catch-up record docs/catch-up.md against {$argv[1]} (" . substr($listed['sha'], 0, 12) . ')',
      count($listed['changes'])
    );

    return $result['passed'] ? 0 : 1;
  }

  /**
   * The upstream pull request a commit subject names, if any.
   *
   * @param string $subject A commit subject
   * @return int|null The pull request number
   */
  public static function pullRequest(string $subject): ?int
  {
    if (
      preg_match('/^Merge pull request #(\d+) /', $subject, $m)
      || preg_match('/\(#(\d+)\)$/', $subject, $m)
    ) {
      return (int)$m[1];
    }

    return null;
  }

  /**
   * Split a Markdown table row into trimmed cells.
   *
   * @param string $line A line starting with a pipe
   * @return list<string> The cells
   */
  private static function cells(string $line): array
  {
    $inner = trim(trim($line), '|');

    return array_map('trim', explode('|', $inner));
  }

  /**
   * Name a change by its pull request, or by its subject when it has none.
   *
   * @param array<string, mixed> $change A change from listChanges()
   * @return string The description
   */
  private static function describeChange(array $change): string
  {
    if ($change['pr'] !== null) {
      return self::UPSTREAM . '#' . $change['pr'];
    }

    return "(no pull request) {$change['subject']}";
  }

  /**
   * Run git with an argument list, never through a shell.
   *
   * @param list<string> $args Arguments after "git"
   * @return array{0: int, 1: string, 2: string} Exit status, standard output and standard error
   */
  private static function runGit(array $args): array
  {
    $process = proc_open(
      ['git', ...$args],
      [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
      $pipes
    );

    if (!is_resource($process)) {
      throw new \RuntimeException('Cannot run git');
    }

    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out, $err];
  }
}
