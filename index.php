<?php
require_once __DIR__.'/lib.php';
$app_start = session_start();
function app_exit(){ if(defined('TASKPAD_TEST')) return; exit; }
$storage = storage_path('tasks.json');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Simple router
if($uri === '/add' && $method === 'GET'){
    $csrf = generate_csrf();
    render_form([] , [] , $csrf);
    app_exit();
}

if($uri === '/add' && $method === 'POST'){
    $errors = validate_task($_POST);
    if(empty($_POST['csrf']) || !check_csrf($_POST['csrf'])){
        $errors['csrf'] = 'Invalid CSRF token.';
    }
    if($errors){
        $csrf = generate_csrf();
        render_form($_POST, $errors, $csrf);
        app_exit();
    }
    $tasks = load_tasks($storage);
    $tasks[] = make_task($_POST);
    save_tasks($storage, $tasks);
    // PRG
    header('Location: /?msg=added');
    app_exit();
}

if($uri === '/action' && $method === 'POST'){
    // actions: complete, delete
    if(empty($_POST['csrf']) || !check_csrf($_POST['csrf'])){
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Invalid CSRF.';
        app_exit();
    }
    $tasks = load_tasks($storage);
    $id = $_POST['id'] ?? '';
    $found = false;
    foreach($tasks as &$t){
        if($t['id'] === $id){
            $found = true;
            if(($_POST['act'] ?? '') === 'complete') $t['completed'] = true;
            if(($_POST['act'] ?? '') === 'delete') { $t = null; }
        }
    }
    $tasks = array_values(array_filter($tasks));
    save_tasks($storage, $tasks);
    header('Location: /');
    app_exit();
}

// Default: list view
if($uri === '/'){
    $q = $_GET['q'] ?? '';
    $priority = $_GET['priority'] ?? '';
    $tasks = load_tasks($storage);
    $filtered = array_filter($tasks, function($t) use($q,$priority){
        $ok = true;
        if($q !== ''){
            $ok = stripos($t['title'] . ' ' . $t['description'], $q) !== false;
        }
        if($ok && $priority !== ''){
            $ok = ($t['priority'] === $priority);
        }
        return $ok;
    });
    render_list($filtered, count($tasks));
    app_exit();
}

// 404
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Not found';
app_exit();

// --- simple renderers ---
function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function render_form($vals, $errors, $csrf){
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>TaskPad - Add Task</title></head>
<body>
<h1>Add Task</h1>
<?php if($errors): ?><div style="color:red;"><ul><?php foreach($errors as $e) echo '<li>'.esc($e).'</li>'; ?></ul></div><?php endif; ?>
<form method="post" action="/add">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
    <label>Title*: <input name="title" value="<?=esc($vals['title'] ?? '')?>"></label><br>
    <label>Description: <br><textarea name="description"><?=esc($vals['description'] ?? '')?></textarea></label><br>
    <label>Priority: <select name="priority">
        <?php foreach(['Low','Med','High'] as $p): $sel = (($vals['priority'] ?? '')===$p)?'selected':''; echo "<option $sel>$p</option>"; endforeach; ?>
    </select></label><br>
    <label>Due date: <input name="due_date" type="date" value="<?=esc($vals['due_date'] ?? '')?>"></label><br>
    <button type="submit">Add</button>
</form>
<p><a href="/">Back to list</a></p>
</body>
</html>
<?php
}

function render_list($tasks, $totalCount){
    header('Content-Type: text/html; charset=utf-8');
    $csrf = generate_csrf();
    ?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>TaskPad - List</title></head>
<body>
<h1>Tasks (<?=count($tasks)?> shown, <?=$totalCount?> total)</h1>
<form method="get" action="/">
    <input name="q" placeholder="search" value="<?=esc($_GET['q']??'')?>">
    <select name="priority"><option value="">Any</option><?php foreach(['Low','Med','High'] as $p){$sel = (($_GET['priority']??'')===$p)?' selected':''; echo "<option value=\"$p\" $sel>$p</option>";}?></select>
    <button>Filter</button>
</form>
<p><a href="/add">Add task</a></p>
<table border="1" cellpadding="6"><tr><th>Title</th><th>Priority</th><th>Due</th><th>Status</th><th>Actions</th></tr>
<?php foreach($tasks as $t): ?>
<tr>
<td><?=esc($t['title'])?><br><small><?=esc($t['description'])?></small></td>
<td><?=esc($t['priority'])?></td>
<td><?=esc($t['due_date'])?></td>
<td><?= $t['completed'] ? 'Done' : 'Open' ?></td>
<td>
<form method="post" action="/action" style="display:inline">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
    <input type="hidden" name="id" value="<?=esc($t['id'])?>">
    <?php if(!$t['completed']): ?><button name="act" value="complete">Complete</button><?php endif; ?>
</form>
<form method="post" action="/action" style="display:inline">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
    <input type="hidden" name="id" value="<?=esc($t['id'])?>">
    <button name="act" value="delete" onclick="return confirm('Delete?')">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>
</body>
</html>
<?php
}
