<?php
/**
 * UEMP - PHP Model Test CLI Runner
 * Sets up the environment and includes the specified model test file.
 */

define('UEMP_ALLOWED', true);

// Configure error reporting to catch everything as exceptions
error_reporting(E_ALL);
set_error_handler(function($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
});

// Assertion helpers
$tests_passed = 0;
$tests_failed = 0;

function assert_true($condition, $description) {
    global $tests_passed, $tests_failed;
    if ($condition) {
        echo "  [PASS] $description\n";
        $tests_passed++;
    } else {
        echo "  [FAIL] $description (Assertion failed)\n";
        $tests_failed++;
    }
}

function assert_equals($expected, $actual, $description) {
    global $tests_passed, $tests_failed;
    if ($expected === $actual) {
        echo "  [PASS] $description\n";
        $tests_passed++;
    } else {
        echo "  [FAIL] $description (Expected: " . var_export($expected, true) . ", Actual: " . var_export($actual, true) . ")\n";
        $tests_failed++;
    }
}

function assert_not_null($val, $description) {
    global $tests_passed, $tests_failed;
    if ($val !== null) {
        echo "  [PASS] $description\n";
        $tests_passed++;
    } else {
        echo "  [FAIL] $description (Value is null)\n";
        $tests_failed++;
    }
}

// Get the test file from CLI arguments
if ($argc < 2) {
    echo "Usage: php tests/php_runner.php <path_to_test_file.php>\n";
    exit(1);
}

$test_file = $argv[1];
if (!file_exists($test_file)) {
    echo "Error: Test file '$test_file' not found.\n";
    exit(1);
}

// Include models
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers.php';

// Include the test file
try {
    echo "Running model test: " . basename($test_file) . "\n";
    require_once $test_file;
    
    echo "\nTest Finished. Passed: $tests_passed, Failed: $tests_failed\n";
    if ($tests_failed > 0) {
        exit(1);
    }
    exit(0);
} catch (Throwable $e) {
    echo "  [CRASH] Test crashed with exception: " . $e->getMessage() . "\n";
    echo "  Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
