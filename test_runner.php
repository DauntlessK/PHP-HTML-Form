<?php

$BASE = "http://localhost:8080";

$results = [];

/* Utility: run HTTP request */
function http_get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
    ]);
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$response, $info];
}

function http_post($url, $fields) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$response, $info];
}

/* Helper: simple assertion */
function test($name, $condition) {
    global $results;
    $results[] = [$name, $condition];
}

//TESTS---------

// GET
list($body, $info) = http_get("$BASE/");
test("List view loads", strpos($body, "Kyle's Task Planner") !== false);

// LOADS
list($body, $info) = http_get("$BASE/add");
test("Add form loads", strpos($body, "Add Task") !== false);

// 3) Extract
preg_match('/name="csrf" value="([^"]+)"/', $body, $m);
$csrf = $m[1] ?? "";
test("Extract CSRF token", strlen($csrf) > 5);

// SUBMIT VALID
list($body, $info) = http_post("$BASE/add", [
    "csrf" => $csrf,
    "title" => "Test Task",
    "description" => "Testing",
    "priority" => "Med",
    "due_date" => "2025-01-01",
]);
test("Add task returns redirect (303)", $info['http_code'] == 303);


list($body, $info) = http_get("$BASE/");
test("List contains new task", strpos($body, "Test Task") !== false);


list($body, $info) = http_get("$BASE/?priority=Med");
test("Filtering works", strpos($body, "Test Task") !== false);


preg_match('/name="csrf" value="([^"]+)"/', $body, $m);
$csrf2 = $m[1] ?? "";
preg_match('/name="id" value="([^"]+)"/', $body, $idMatch);
$id = $idMatch[1] ?? "";

list($body, $info) = http_post("$BASE/action", [
    "csrf" => $csrf2,
    "act" => "complete",
    "id" => $id,
]);

test("Complete task returns redirect (303)", $info['http_code'] == 303);

list($body, $info) = http_get("$BASE/");
test("Task marked complete", strpos($body, "Done") !== false);


preg_match('/name="csrf" value="([^"]+)"/', $body, $m);
$csrf3 = $m[1] ?? "";

list($body, $info) = http_post("$BASE/action", [
    "csrf" => $csrf3,
    "act" => "delete",
    "id" => $id,
]);

test("Delete task returns redirect (303)", $info['http_code'] == 303);

list($body, $info) = http_get("$BASE/");
test("Task removed from list", strpos($body, "Test Task") === false);


list($body, $info) = http_post("$BASE/add", [
    "csrf" => $csrf3,
    "title" => "",
    "description" => "",
    "priority" => "Low"
]);
test("Missing title triggers error", strpos($body, "Title is required") !== false);

list($body, $info) = http_post("$BASE/add", [
    "title" => "Should Not Work"
]);
test("Reject missing CSRF", $info["http_code"] == 400);


//PRINT RESULTS---------

echo "\nTest Report\n";
$passCount = 0;

foreach ($results as [$name, $pass]) {
    if ($pass) {
        echo "[PASS] $name\n";
        $passCount++;
    } else {
        echo "[FAIL] $name\n";
    }
}

echo "\n$passCount / " . count($results) . " tests passed.\n";

if ($passCount === count($results)) {
    echo "PASSED!\n";
} else {
    echo "Some Issues...\n";
}
