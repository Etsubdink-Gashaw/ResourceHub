<?php
/**
 * ResourceHub PHP test harness (dependency-free).
 *
 * Creates a disposable `resourcehub_test` database from db/schema.sql and
 * db/seed.sql, points every component at it through RH_DB_NAME, runs all
 * tests/php/*Test.php files, and prints a pass/fail summary.
 *
 * Usage: php tests/php/run_tests.php
 */

putenv('RH_DB_NAME=resourcehub_test');

$repoRoot = dirname(dirname(__DIR__));
require $repoRoot . '/backend/components/common/autoload.php';

// ---------------------------------------------------------------------------
// Assertion helpers
// ---------------------------------------------------------------------------

$GLOBALS['__rh_failures'] = 0;
$GLOBALS['__rh_checks']   = 0;

function describe($name) {
    echo "\n== $name ==\n";
}

function it($name) {
    echo "- $name: ";
}

function rh_record($ok, $detail = '') {
    $GLOBALS['__rh_checks']++;
    if ($ok) {
        echo "ok\n";
    } else {
        $GLOBALS['__rh_failures']++;
        echo "FAIL" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

function assert_true($value, $detail = '')    { rh_record($value === true || $value === 1 || $value, $detail); }
function assert_false($value, $detail = '')  { rh_record(!$value, $detail); }
function assert_equals($expected, $actual, $detail = '') {
    rh_record($expected === $actual, $detail !== '' ? $detail : ("expected [" . var_export($expected, true) . "] got [" . var_export($actual, true) . "]"));
}
function assert_not_null($value, $detail = '') { rh_record($value !== null, $detail); }
function assert_null($value, $detail = '')    { rh_record($value === null, $detail); }
function assert_contains($haystack, $needle, $detail = '') {
    rh_record(strpos((string) $haystack, (string) $needle) !== false, $detail);
}

// ---------------------------------------------------------------------------
// Disposable schema bootstrap
// ---------------------------------------------------------------------------

/** Split SQL text into executable statements, honoring DELIMITER blocks. */
function rh_split_sql($sqlText) {
    $statements = [];
    $buffer = '';
    $delimiter = ';';

    foreach (preg_split('/\r\n|\r|\n/', $sqlText) as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') continue;
        if (strpos($trimmed, '--') === 0) continue;

        if (preg_match('/^DELIMITER\s+(\S+)\s*$/i', $trimmed, $m)) {
            $delimiter = $m[1];
            continue;
        }

        $buffer .= ($buffer === '' ? '' : "\n") . $line;

        if (substr($trimmed, -strlen($delimiter)) === $delimiter) {
            $statement = substr($buffer, 0, -strlen($delimiter));
            $statements[] = trim($statement);
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }

    // Skip database selection statements; the harness manages the DB itself.
    return array_values(array_filter($statements, function ($statement) {
        return !preg_match('/^(CREATE DATABASE|USE)\b/i', $statement);
    }));
}

/** Create the test database and apply schema + seed. */
function rh_bootstrap_database() {
    global $repoRoot;

    $config = rh_config();
    $db = $config['db'];

    $rootPdo = new PDO(
        'mysql:host=' . $db['host'] . ';charset=utf8mb4',
        $db['username'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $rootPdo->exec('DROP DATABASE IF EXISTS resourcehub_test');
    $rootPdo->exec('CREATE DATABASE resourcehub_test DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    $rootPdo = null;

    $pdo = new PDO(
        'mysql:host=' . $db['host'] . ';dbname=resourcehub_test;charset=utf8mb4',
        $db['username'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    foreach (['schema.sql', 'seed.sql'] as $file) {
        $statements = rh_split_sql(file_get_contents($repoRoot . '/db/' . $file));
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
    }

    return $pdo;
}

echo "ResourceHub PHP tests\n";
echo "Bootstrapping resourcehub_test database...\n";

$pdo = rh_bootstrap_database();

echo "Database ready.\n";

// ---------------------------------------------------------------------------
// Run every unit test file
// ---------------------------------------------------------------------------

foreach (glob(__DIR__ . '/*Test.php') as $testFile) {
    require $testFile;
}

echo "\n----------------------------------------\n";
echo "Checks: {$GLOBALS['__rh_checks']}  Failures: {$GLOBALS['__rh_failures']}\n";
exit($GLOBALS['__rh_failures'] === 0 ? 0 : 1);
