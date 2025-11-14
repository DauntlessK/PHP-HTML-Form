<?php
require_once __DIR__.'/lib.php';

$app_start = session_start();
function app_exit(){ if(defined('TASKPAD_TEST')) return; exit; }
$storage = storage_path('tasks.json');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// ---------------------------------------------------
// ROUTES
// ---------------------------------------------------

if ($uri === '/add' && $method === 'GET') {
    $csrf = generate_csrf();
    render_form([], [], $csrf);
    app_exit();
}

if ($uri === '/add' && $method === 'POST') {
    $errors = validate_task($_POST);

    if (empty($_POST['csrf']) || !check_csrf($_POST['csrf'])) {
        $errors['csrf'] = 'Invalid CSRF token.';
    }

    if ($errors) {
        $csrf = generate_csrf();
        render_form($_POST, $errors, $csrf);
        app_exit();
    }

    $tasks = load_tasks($storage);
    $tasks[] = make_task($_POST);
    save_tasks($storage, $tasks);

    // PRG redirect
    header('Location: /?msg=added');
    app_exit();
}

if ($uri === '/action' && $method === 'POST') {

    if (empty($_POST['csrf']) || !check_csrf($_POST['csrf'])) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Invalid CSRF.';
        app_exit();
    }

    $tasks = load_tasks($storage);
    $id = $_POST['id'] ?? '';
    $act = $_POST['act'] ?? '';
    $new = [];

    foreach ($tasks as $t) {
        if ($t['id'] === $id) {
            if ($act === 'complete') {
                $t['completed'] = true;
                $new[] = $t;
            }
            if ($act === 'delete') {
                // skip (delete)
            }
        } else {
            $new[] = $t;
        }
    }

    save_tasks($storage, $new);
    header('Location: /');
    app_exit();
}

// Default: LIST VIEW
if ($uri === '/') {
    $q = $_GET['q'] ?? '';
    $priority = $_GET['priority'] ?? '';
    $tasks = load_tasks($storage);

    $filtered = array_filter($tasks, function($t) use ($q, $priority) {
        $ok = true;

        if ($q !== '') {
            $ok = stripos($t['title'] . ' ' . $t['description'], $q) !== false;
        }

        if ($ok && $priority !== '') {
            $ok = $t['priority'] === $priority;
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


// ---------------------------------------------------
// VIEW HELPERS
// ---------------------------------------------------

function esc($s){
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ===================================================
// RENDER: ADD FORM (DARK MODE + MENU)
// ===================================================
function render_form($vals, $errors, $csrf){
    header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Kyle's Task Planner - Add Task</title>
</head>
<body style="background:#111; color:#eee; font-family:Arial;">

<!-- Top Menu -->
<div style="
    background:#222;
    color:#fff;
    padding:15px 25px;
    font-size:20px;
    margin-bottom:30px;
    border-bottom: 2px solid #444;
">
    Kyle's Task Planner &nbsp; | &nbsp;
    <a href="/" style="color:#9cf; text-decoration:none;">Home</a> &nbsp;
    <a href="/add" style="color:#9cf; text-decoration:none;">Add Task</a>
</div>

<div style="max-width:700px; margin:0 auto; background:#1a1a1a; padding:25px; border-radius:10px; box-shadow:0 0 20px #000;">

<h1>Add Task</h1>

<?php if ($errors): ?>
<div style="color:#f66;">
    <ul>
    <?php foreach($errors as $e) echo '<li>'.esc($e).'</li>'; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" action="/add">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">

    <label>Title*:<br>
        <input name="title" value="<?=esc($vals['title'] ?? '')?>"
            style="width:100%; padding:6px; background:#333; color:#eee; border:1px solid #555;">
    </label><br><br>

    <label>Description:<br>
        <textarea name="description"
            style="width:100%; height:80px; padding:6px; background:#333; color:#eee; border:1px solid #555;"><?=esc($vals['description'] ?? '')?></textarea>
    </label><br><br>

    <label>Priority:
        <select name="priority"
            style="padding:6px; background:#333; color:#eee; border:1px solid #555;">
            <?php foreach(['Low','Med','High'] as $p):
                $sel = (($vals['priority'] ?? '') === $p) ? 'selected' : '';
                echo "<option $sel>$p</option>";
            endforeach; ?>
        </select>
    </label><br><br>

    <label>Due date:
        <input name="due_date" type="date"
            value="<?=esc($vals['due_date'] ?? '')?>"
            style="padding:6px; background:#333; color:#eee; border:1px solid #555;">
    </label><br><br>

    <button style="padding:8px 20px;">Add Task</button>
</form>

</div>
</body>
</html>
<?php
}

// ===================================================
// RENDER: LIST PAGE (CENTERED DARK THEME + MENU)
// ===================================================
function render_list($tasks, $totalCount){
    header('Content-Type: text/html; charset=utf-8');
    $csrf = generate_csrf();
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Kyle's Task Planner - Tasks</title>
</head>
<body style="background:#111; color:#eee; font-family:Arial;">

<!-- Fake Menu -->
<div style="
    background:#222;
    color:#fff;
    padding:15px 25px;
    font-size:20px;
    margin-bottom:30px;
    border-bottom: 2px solid #444;
">
    Kyle's Task Planner &nbsp; | &nbsp;
    <a href="/" style="color:#9cf; text-decoration:none;">Home</a> &nbsp;
    <a href="/add" style="color:#9cf; text-decoration:none;">Add Task</a>
</div>

<!-- Centered main container -->
<div style="max-width:800px; margin:0 auto; background:#1a1a1a; padding:25px; border-radius:10px; box-shadow:0 0 20px #000;">

<h1 style="text-align:center;">
    Tasks (<?=count($tasks)?> shown, <?=$totalCount?> total)
</h1>

<form method="get" action="/" style="text-align:center; margin-bottom:20px;">
    <input name="q" placeholder="search" value="<?=esc($_GET['q']??'')?>"
        style="padding:6px; background:#333; color:#eee; border:1px solid #555; border-radius:4px;">

    <select name="priority"
        style="padding:6px; background:#333; color:#eee; border:1px solid #555; border-radius:4px;">
        <option value="">Any</option>
        <?php foreach(['Low','Med','High'] as $p){
            $sel = (($_GET['priority']??'') === $p) ? ' selected' : '';
            echo "<option value=\"$p\"$sel>$p</option>";
        } ?>
    </select>

    <button style="padding:6px 12px;">Filter</button>
</form>

<table border="0" cellpadding="10" cellspacing="0"
       style="width:100%; border-collapse:collapse; color:#eee;">
<tr style="border-bottom:1px solid #444;">
    <th style="text-align:left;">Title</th>
    <th>Priority</th>
    <th>Due</th>
    <th>Status</th>
    <th>Actions</th>
</tr>

<?php foreach ($tasks as $t): ?>
<tr style="border-bottom:1px solid #333;">
<td><?=esc($t['title'])?><br>
    <small style="color:#aaa;"><?=esc($t['description'])?></small></td>
<td><?=esc($t['priority'])?></td>
<td><?=esc($t['due_date'])?></td>
<td><?= $t['completed'] ? '<span style="color:#6f6;">Done</span>' : 'Open' ?></td>

<td>
<form method="post" action="/action" style="display:inline">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
    <input type="hidden" name="id" value="<?=esc($t['id'])?>">
    <?php if (!$t['completed']): ?>
    <button name="act" value="complete"
        style="background:#333; color:#eee; border:1px solid #555; border-radius:4px;">
        Complete
    </button>
    <?php endif; ?>
</form>

<form method="post" action="/action" style="display:inline">
    <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
    <input type="hidden" name="id" value="<?=esc($t['id'])?>">
    <button name="act" value="delete"
        style="background:#922; color:#eee; border:1px solid #555; border-radius:4px;"
        onclick="return confirm('Delete?')">
        Delete
    </button>
</form>
</td>
</tr>
<?php endforeach; ?>

</table>

</div><!-- main -->
</body>
</html>
<?php
}
