<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
$pdo = db();
$uid = (int)$u['id'];

$filter = get('show') === 'unread' ? 'unread' : 'all';
$where = 'n.user_id = ?';
if ($filter === 'unread') $where .= ' AND n.is_read = 0';

// Every query below is limited to the logged-in user's own notifications.
$cnt = $pdo->prepare("SELECT COUNT(*) FROM notifications n WHERE $where"); $cnt->execute([$uid]);
$pg = paginate((int)$cnt->fetchColumn());
$st = $pdo->prepare(
    "SELECT n.* FROM notifications n WHERE $where ORDER BY n.created_at DESC, n.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}"
);
$st->execute([$uid]);
$rows = $st->fetchAll();
$unread = unread_count($uid);

render_header('Notifications', 'notifications.php');
?>
<div class="page-actions">
  <a class="btn <?= $filter === 'all' ? '' : 'btn-light' ?>" href="<?= e(url('notifications.php')) ?>">All</a>
  <a class="btn <?= $filter === 'unread' ? '' : 'btn-light' ?>" href="<?= e(url('notifications.php?show=unread')) ?>">Unread (<?= $unread ?>)</a>
  <?php if ($unread > 0): ?>
  <form method="post" action="<?= e(url('notification_action.php')) ?>" class="inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="read_all">
    <button class="btn btn-light" type="submit">Mark all as read</button>
  </form>
  <?php endif; ?>
</div>

<?php if (!$rows): ?>
  <div class="empty">
    <strong><?= $filter === 'unread' ? 'No unread notifications' : 'No notifications yet' ?></strong>
    You will be notified about new tasks, reassignments, deadlines, submitted work and reviews.
  </div>
<?php else: ?>
  <p class="result-count"><?= (int)$pg['total'] ?> notification<?= $pg['total'] === 1 ? '' : 's' ?></p>
  <?php foreach ($rows as $n): ?>
    <div class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
      <div>
        <p><?= notification_badge($n['type']) ?> <?= $n['is_read'] ? '' : '<strong class="small">New</strong>' ?></p>
        <p style="margin-top:6px"><?= e($n['message']) ?></p>
        <p class="muted small"><?= e(fmt_datetime($n['created_at'])) ?></p>
      </div>
      <div class="actions nowrap">
        <?php if ($n['task_id']): ?>
        <form method="post" action="<?= e(url('notification_action.php')) ?>" class="inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
          <button class="btn btn-sm" type="submit" data-multi>View task</button>
        </form>
        <?php endif; ?>
        <?php if (!$n['is_read']): ?>
        <form method="post" action="<?= e(url('notification_action.php')) ?>" class="inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
          <input type="hidden" name="back" value="<?= e($filter) ?>">
          <button class="btn btn-sm btn-light" type="submit">Mark as read</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  <?= render_pagination($pg) ?>
<?php endif; ?>
<?php render_footer();
