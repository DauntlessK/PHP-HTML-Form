<?php
/**
 * TaskPad PHP - Automated Black-Box Test Runner
 *
 * This test runner simulates HTTP requests by manually setting
 * $_SERVER, $_GET, $_POST, and $_SESSION. It then includes index.php
 * in "test mode" so the app executes without exiting the whole script.
 *
 * It tests:
 *  - Adding a valid task
 *  - Validation error (missing title)
 *  - Priority filtering
 *  - Completing a task with valid CSRF
 *  - CSRF rejection
 *  - Deleting a task
 */

define('TASKPAD_TEST', true);  // Prevent index.php from calling exit()
require_once __DIR__ . '/lib.php';

echo "[TEST RUNNER START]\n";

// Use a separate storage file so we don't pollute the real tasks.json
$testStorage = __DIR__ . '/test_tasks.json';
if (file_exists($testStorage)) unlink($testStorage);

// Helper: reset superglobals before each test
function reset_env() {
    $_GET = [];
    $_POST = [];
    $_SERVER = [];
    $_SESSION = [];
}

// Helper: run index.php with current superglobals and capture output
function run_request($method, $uri, $get = [], $post = []) {
    reset_env();
    $_SERVER['REQUEST_METHOD'] = strtoupper($method);
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = $get;
    $_POST = $post;

    // Capture output
    ob_start();
    include __DIR__ . '/index.php';
    return ob_get_clean();
}

// Helper: load test storage file
function load_test_tasks() {
    global $testStorage;
    return load_tasks($testStorage);
}

// Override storage_path() so index.php uses test_tasks.json
function storage_path($file = null) {
    global $testStorage;
    return $testStorage;
}

// -------------------------
// BEGIN TESTS
// -------------------------

$testsPassed = 0;
$testsFailed = 0;

// -------------------------
// 1. Add valid task
// -------------------------

reset_env();
$csrf = generate_csrf();

run_request('POST', '/add', [], [
    'title' => 'Buy milk',
    'description' => '2% organic',
    'priority' => 'High',
    'csrf' => $csrf
]);

$tasks = load_test_tasks();

if (count($tasks) === 1 && $tasks[0]['title'] === 'Buy milk') {
    echo "[PASS] Add valid task\n";
    $testsPassed++;
} else {
    echo "[FAIL] Add valid task\n";
    $testsFailed++;
}

// -------------------------
// 2. Missing title -> validation error
// -------------------------

$csrf = generate_csrf();
$out = run_request('POST', '/add', [], [
    'title' => '',
    'description' => 'x',
    'priority' => 'Low',
    'csrf' => $csrf
]);

if (strpos($out, 'Title is required') !== false) {
    echo "[PASS] Missing title validation\n";
    $testsPassed++;
} else {
    echo "[FAIL] Missing title validation\n";
    $testsFailed++;
}

// -------------------------
// 3. Filter by priority
// -------------------------

// Add a Medium task
$csrf = generate_csrf();
run_request('POST', '/add', [], [
    'title' => 'Medium task',
    'priority' => 'Med',
    'csrf' => $csrf
]);

$out = run_request('GET', '/', ['priority' => 'High'], []);

if (strpos($out, 'Buy milk') !== false && strpos($out, 'Medium task') === false) {
    echo "[PASS] Priority filtering\n";
    $testsPassed++;
} else {
    echo "[FAIL] Priority filtering\n";
    $testsFailed++;
}

// -------------------------
// 4. Complete a task with CSRF
// -------------------------

$tasks = load_test_tasks();
$targetId = $tasks[0]['id'];
$csrf = generate_csrf();

run_request('POST', '/action', [], [
    'id' => $targetId,
    'act' => 'complete',
    'csrf' => $csrf
]);

$tasks = load_test_tasks();
if ($tasks[0]['completed'] === true) {
    echo "[PASS] Complete task with CSRF\n";
    $testsPassed++;
} else {
    echo "[FAIL] Complete task with CSRF\n";
    $testsFailed++;
}

// -------------------------
// 5. CSRF rejection test
// -------------------------

$out = run_request('POST', '/action', [], [
    'id' => $targetId,
    'act' => 'delete',
    'csrf' => 'WRONGTOKEN'
]);

if (strpos($out, 'Invalid CSRF') !== false) {
    echo "[PASS] CSRF rejection\n";
    $testsPassed++;
} else {
    echo "[FAIL] CSRF rejection\n";
    $testsFailed++;
}

// -------------------------
// 6. Delete a task
// -------------------------

$csrf = generate_csrf();
run_request('POST', '/action', [], [
    'id' => $targetId,
    'act' => 'delete',
    'csrf' => $csrf
]);

$tasks = load_test_tasks();

if (!array_filter($tasks, fn($t) => $t['id'] === $targetId)) {
    echo "[PASS] Delete task\n";
    $testsPassed++;
} else {
    echo "[FAIL] Delete task\n";
    $testsFailed++;
}

// -------------------------
// END TESTS
// -------------------------

echo "\nTests completed.\n";
echo "Passed: $testsPassed\nFailed: $testsFailed\n";

