<?php
/** POST actions for notifications: open (mark read + go to the task), read, read_all. Own notifications only. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
require_post();
$pdo = db();
$uid = (int)$u['id'];
$action = post('action');
$id = ctype_digit(post('id')) ? (int)post('id') : 0;

if ($action === 'read_all') {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
    flash('success', 'All notifications marked as read.');
    redirect('notifications.php');
}

if (!in_array($action, ['open', 'read'], true)) {
    flash('error', 'Unknown action.');
    redirect('notifications.php');
}

// "user_id = ?" is the permission check: someone else's notification looks exactly like a missing one.
$st = $pdo->prepare('SELECT id, task_id FROM notifications WHERE id = ? AND user_id = ?');
$st->execute([$id, $uid]);
$n = $st->fetch();
if (!$n) {
    render_error_page(404, 'Notification not found', 'This notification does not exist or does not belong to you.');
}

$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$id, $uid]);

if ($action === 'open') {
    if ($n['task_id'] && find_task_for_user((int)$n['task_id'], $u)) {
        redirect('task_view.php?id=' . (int)$n['task_id']);
    }
    flash('warning', 'You no longer have access to that task.');
    redirect('notifications.php');
}

redirect('notifications.php' . (post('back') === 'unread' ? '?show=unread' : ''));
