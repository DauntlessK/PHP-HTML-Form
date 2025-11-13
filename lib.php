<?php
// lib.php - helper functions for TaskPad
function storage_path($file=null){
    $dir = __DIR__;
    return $dir . '/' . ($file ?? 'tasks.json');
}

function load_tasks($path){
    if(!file_exists($path)) return [];
    $s = file_get_contents($path);
    $arr = json_decode($s, true);
    return is_array($arr) ? $arr : [];
}

function save_tasks($path, $tasks){
    file_put_contents($path, json_encode(array_values($tasks), JSON_PRETTY_PRINT));
}

function validate_task($data){
    $errors = [];
    $title = trim($data['title'] ?? '');
    if($title === '') $errors['title'] = 'Title is required.';
    if(!empty($data['priority']) && !in_array($data['priority'], ['Low','Med','High'])){
        $errors['priority'] = 'Invalid priority.';
    }
    if(!empty($data['due_date'])){
        $d = strtotime($data['due_date']);
        if($d === false) $errors['due_date'] = 'Invalid due date.';
    }
    return $errors;
}

function make_task($data){
    return [
        'id' => uniqid('', true),
        'title' => htmlspecialchars(trim($data['title'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'description' => htmlspecialchars(trim($data['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'priority' => $data['priority'] ?? 'Low',
        'due_date' => $data['due_date'] ?? '',
        'completed' => false,
        'created_at' => date('c')
    ];
}

function generate_csrf(){
    if(session_status() !== PHP_SESSION_ACTIVE) session_start();
    if(empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf_token'];
}

function check_csrf($token){
    if(session_status() !== PHP_SESSION_ACTIVE) session_start();
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
