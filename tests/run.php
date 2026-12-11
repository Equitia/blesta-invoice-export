<?php
/**
 * Dependency-free test runner for the plugin's pure PHP libraries.
 *
 *   php tests/run.php
 *
 * Exits non-zero on failure. Kept free of PHPUnit so it runs on every PHP version
 * Blesta 5 and 6 support (7.2 – 8.4) without Composer.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$lib = dirname(__DIR__) . '/plugins/invoice_export/lib/';
foreach (glob($lib . '*.php') as $file) {
    require_once $file;
}

$failures = 0;
$count = 0;

function check($condition, $label)
{
    global $failures, $count;
    $count++;
    if (!$condition) {
        $failures++;
        $trace = debug_backtrace();
        echo "FAIL: {$label} (line {$trace[0]['line']})\n";
    }
}

function same($expected, $actual, $label)
{
    $ok = $expected === $actual;
    check($ok, $label . ($ok ? '' : "\n   expected: " . var_export($expected, true) . "\n   actual:   " . var_export($actual, true)));
}

foreach (glob(__DIR__ . '/*Test.php') as $test) {
    require $test;
}

echo $failures ? "\n{$failures} of {$count} checks failed\n" : "All {$count} checks passed (PHP " . PHP_VERSION . ")\n";
exit($failures ? 1 : 0);
