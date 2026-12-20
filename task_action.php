<?php
/** Handles POST actions from the task page: status changes (incl. submit / approve / corrections) and comments. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/tasks.php';

$u = require_login();
require_post();
$taskId = (int)post('task_id');

// A user must be able to see the task before anything else happens.
if ($taskId <= 0 || !find_task_for_user($taskId, $u)) {
    render_error_page(404, 'Task not found', 'This task does not exist or you do not have access to it.');
}

$action = post('action');
if ($action === 'status') {
    $res = task_change_status($taskId, $u, post('to'), post('note'));
} elseif ($action === 'comment') {
    $res = task_add_comment($taskId, $u, post('comment'));
} else {
    $res = ['ok' => false, 'message' => 'Unknown action.'];
}
flash($res['ok'] ? 'success' : 'error', $res['message']);
redirect('task_view.php?id=' . $taskId);
