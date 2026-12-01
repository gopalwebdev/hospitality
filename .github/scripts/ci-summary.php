<?php

/*
 * The run's one summary, built from what each CI job leaves behind.
 *
 *   php ci-summary.php fragment   (in every check and test job, if: always())
 *   php ci-summary.php report     (in the report job, after downloading them)
 *
 * `fragment` writes $RUNNER_TEMP/ci-summary/<leg>.json: the job's status, its
 * test counts (from a JUnit report), and — only when something failed — the
 * failure details. Inputs come from the environment:
 *
 *   LEG       leg id, e.g. backend
 *   STATUS    ${{ job.status }}
 *   CHECKS    one per line, "Title|<step outcome>|<log file>"; a failed
 *             step contributes the tail of its log
 *   JUNIT     a JUnit report; each failing test contributes its message
 *   TEST_LOG  the suite's console log, read for its duration
 *   ANNOTATE  "true" to also annotate each failing test on its file and line
 *             (Pest has no GitHub reporter; Vitest's annotates by itself)
 *
 * `report` reads every fragment in CI_SUMMARY_DIR and prints the markdown: a
 * table of every leg, and failure details only for legs that failed. A green
 * run is the table and nothing else. DEPLOY carries the deploy job's result.
 *
 * Runs on the runner's own PHP as well as the one the jobs install, so it
 * stays within PHP 8.3. See .ai/rules/workflows.md.
 */

const LEGS = [
    'php-style' => ['Checks', 'Code style', 'Pint + Rector (PHP 8.5)'],
    'php-types' => ['Checks', 'Static analysis', 'PHPStan + Larastan, level max'],
    'js' => ['Checks', 'Frontend checks', 'Lint + TypeScript'],
    'frontend' => ['Tests', 'Frontend tests', 'Vitest'],
    'backend' => ['Tests', 'Backend tests', 'Pest, in parallel'],
];

const MAX_FAILURES = 25;
const MAX_LINES = 15;
const LOG_TAIL = 60;

match ($argv[1] ?? '') {
    'fragment' => fragment(),
    'report' => report(),
    default => fwrite(STDERR, "Usage: php ci-summary.php fragment|report\n"),
};

function fragment(): void
{
    $leg = (string) getenv('LEG');
    $dir = rtrim((string) getenv('RUNNER_TEMP'), '/').'/ci-summary';

    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $failures = '';

    foreach (array_filter(explode("\n", (string) getenv('CHECKS'))) as $check) {
        [$title, $outcome, $log] = array_pad(explode('|', trim($check), 3), 3, '');

        if ($outcome === 'failure') {
            $failures .= details($title, logTail($log));
        }
    }

    $junit = (string) getenv('JUNIT');
    [$totals, $testFailures] = is_file($junit) ? readJunit($junit, getenv('ANNOTATE') === 'true') : ['', ''];
    $failures .= $testFailures;

    $duration = durationFrom((string) getenv('TEST_LOG'));

    file_put_contents("{$dir}/{$leg}.json", json_encode([
        'leg' => $leg,
        'status' => (string) getenv('STATUS'),
        'totals' => trim($totals.($duration !== '' ? " · {$duration}" : ''), ' ·'),
        'failures' => $failures,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function report(): void
{
    $dir = (string) getenv('CI_SUMMARY_DIR');
    $fragments = [];

    foreach (glob(rtrim($dir, '/').'/*.json') ?: [] as $file) {
        $fragment = json_decode((string) file_get_contents($file), true);

        if (is_array($fragment) && isset($fragment['leg'])) {
            $fragments[$fragment['leg']] = $fragment;
        }
    }

    $rows = [];
    $failed = [];
    $sections = '';

    foreach (LEGS as $leg => [$stage, $title, $what]) {
        $fragment = $fragments[$leg] ?? null;
        // A leg with no fragment never started: its stage was never reached.
        $status = is_array($fragment) ? (string) $fragment['status'] : 'skipped';
        $detail = is_array($fragment) && $fragment['totals'] !== '' ? $fragment['totals'] : $what;

        $rows[] = "| {$stage} | {$title} | ".mark($status)." | {$detail} |";

        if ($status === 'failure') {
            $failed[] = $title;
        }

        if (is_array($fragment) && $fragment['failures'] !== '') {
            $sections .= "### {$title}\n\n{$fragment['failures']}\n";
        }
    }

    $deploy = (string) getenv('DEPLOY');
    $rows[] = '| Deploy | Staging | '.mark($deploy).' | Laravel Cloud |';

    $sha = substr((string) getenv('GITHUB_SHA'), 0, 7);

    echo "## CI summary\n\n";
    echo $failed === []
        ? "✅ **All checks passed.**\n\n"
        : '❌ **'.implode(' and ', $failed)." failed.** Everything after it was cancelled.\n\n";
    echo "| Stage | Job | Result | Detail |\n| --- | --- | --- | --- |\n".implode("\n", $rows)."\n\n";

    if ($sections !== '') {
        echo $sections;
    }

    echo match ($deploy) {
        'success' => "🚀 Staging deployed from `{$sha}`.\n\n",
        'failure' => "❌ Staging deploy failed — CI was green but the hook did not fire.\n\n",
        default => '',
    };

    echo "Commit `{$sha}` on `".getenv('GITHUB_REF_NAME').'`, by `'.getenv('GITHUB_ACTOR')."`.\n";
}

/**
 * Counts and failure details out of a JUnit report, Pest's or Vitest's.
 *
 * @return array{0: string, 1: string}
 */
function readJunit(string $path, bool $annotate): array
{
    $xml = simplexml_load_file($path);

    if ($xml === false) {
        return ['', ''];
    }

    $cases = $xml->xpath('//testcase') ?: [];
    $failing = [];
    $skipped = 0;

    foreach ($cases as $case) {
        if (isset($case->skipped)) {
            $skipped++;

            continue;
        }

        $problem = $case->failure ?? $case->error;

        if ($problem !== null && $problem->getName() !== '') {
            $failing[] = [$case, $problem];
        }
    }

    $passed = count($cases) - count($failing) - $skipped;
    $totals = implode(' · ', array_filter([
        "{$passed} passed",
        $failing !== [] ? count($failing).' failed' : '',
        $skipped > 0 ? "{$skipped} skipped" : '',
    ]));

    $markdown = '';

    foreach (array_slice($failing, 0, MAX_FAILURES) as [$case, $problem]) {
        $name = (string) $case['name'];
        $class = (string) ($case['classname'] ?? '');
        $file = (string) preg_replace('/::.*$/', '', (string) ($case['file'] ?? ''));
        $detail = trim((string) $problem) !== '' ? trim((string) $problem) : trim((string) ($problem['message'] ?? ''));

        // Pest opens the message with the test's own name, already in the heading.
        if ($name !== '' && str_starts_with($detail, $name)) {
            $detail = ltrim(substr($detail, strlen($name)));
        }

        $detail = implode("\n", array_slice(explode("\n", $detail), 0, MAX_LINES));
        $title = $class !== '' ? "{$class} › {$name}" : $name;

        $markdown .= details($title, ($file !== '' ? "{$file}\n\n" : '').$detail);

        if ($annotate) {
            annotate($title, $file, $detail);
        }
    }

    if (count($failing) > MAX_FAILURES) {
        $markdown .= "\n…and ".(count($failing) - MAX_FAILURES)." more. See the job log.\n";
    }

    return [$totals, $markdown];
}

/**
 * The last lines of a step's log, readable: no colours, and PHPStan's
 * `::error file=…,line=…::message` annotations as `file:line message`.
 */
function logTail(string $path): string
{
    if (! is_file($path)) {
        return 'No log was written. See the job log.';
    }

    $lines = explode("\n", (string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', (string) file_get_contents($path)));
    $lines = array_map(static function (string $line): string {
        if (preg_match('/^::(?:error|warning) file=([^,]+),line=(\d+)[^:]*::(.*)$/', $line, $m) === 1) {
            return "{$m[1]}:{$m[2]}  ".str_replace(['%0A', '%0D', '%25'], [' ', '', '%'], $m[3]);
        }

        return $line;
    }, $lines);

    return trim(implode("\n", array_slice(array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== '')), -LOG_TAIL)));
}

function durationFrom(string $log): string
{
    if (! is_file($log)) {
        return '';
    }

    $plain = (string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', (string) file_get_contents($log));

    return preg_match_all('/Duration:?\s+([0-9.]+\s?m?s)\b/', $plain, $m) > 0 ? (string) end($m[1]) : '';
}

function details(string $title, string $body): string
{
    return '<details><summary>❌ '.htmlspecialchars($title)."</summary>\n\n```\n".str_replace('```', "'''", $body)."\n```\n\n</details>\n";
}

function annotate(string $title, string $file, string $detail): void
{
    $line = $file !== '' && preg_match('/\bat '.preg_quote($file, '/').':(\d+)/', $detail, $at) === 1 ? ",line={$at[1]}" : '';
    $where = $file !== '' ? "file={$file}{$line}," : '';
    $message = str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $detail);

    fwrite(STDERR, "::error {$where}title=".str_replace([',', ':'], ' ', $title)."::{$message}\n");
}

function mark(string $status): string
{
    return match ($status) {
        'success' => '✅ passed',
        'failure' => '❌ failed',
        'cancelled' => '⛔ cancelled',
        'skipped', '' => '⏭️ not run',
        default => "❔ {$status}",
    };
}
