<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/users.php';

$me = require_role('admin');
require_post();

$id = (int)post('id'); $to = post('to');
$back = 'employees.php' . (post('return') !== '' ? '?' . post('return') : '');
$target = $id > 0 ? find_user($id) : null;

if (!$target || !in_array($to, ['active', 'disabled'], true)) {
    flash('error', 'That employee could not be found.');
} elseif ((int)$target['id'] === (int)$me['id']) {
    flash('error', 'You cannot disable your own account.');
} elseif ($to === 'disabled' && $target['role'] === 'admin' && $target['status'] === 'active' && active_admin_count() <= 1) {
    flash('error', 'You cannot disable the last active administrator.');
} elseif ($target['status'] === $to) {
    flash('info', $target['full_name'] . ' is already ' . ($to === 'active' ? 'active' : 'disabled') . '.');
} else {
    // Only the status column changes: tasks, comments and activity logs are never deleted.
    db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$to, $id]);
    flash('success', $target['full_name'] . ($to === 'active' ? ' has been reactivated.' : ' has been disabled. Their tasks and history were kept.'));
}
header('Location: ' . url($back));
exit;
