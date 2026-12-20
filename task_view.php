<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/tasks.php';

$u = require_login();
$id = (int)get('id');
$t = $id > 0 ? find_task_for_user($id, $u) : null;
if (!$t) { render_error_page(404, 'Task not found', 'This task does not exist or you do not have access to it.'); }

$pdo = db();
$cm = $pdo->prepare('SELECT c.*, u.full_name FROM task_comments c JOIN users u ON u.id = c.user_id WHERE c.task_id = ? ORDER BY c.created_at ASC, c.id ASC');
$cm->execute([$id]); $comments = $cm->fetchAll();
$lg = $pdo->prepare('SELECT l.*, u.full_name FROM task_activity_logs l JOIN users u ON u.id = l.user_id WHERE l.task_id = ? ORDER BY l.created_at DESC, l.id DESC');
$lg->execute([$id]); $logs = $lg->fetchAll();

$next = allowed_next_statuses($u, $t);
$isManager = can_manage_task($u, $t);
$isAssignee = (int)$t['assigned_to'] === (int)$u['id'];
$overdue = task_is_overdue($t);
$canReview = $t['status'] === 'submitted' && count(array_intersect($next, ['completed', 'in_progress'])) === 2 && $isManager;
$canReopen = $t['status'] === 'completed' && in_array('in_progress', $next, true);

$actionText = [
    'created' => 'Task created', 'updated' => 'Updated', 'reassigned' => 'Reassigned', 'status_changed' => 'Status changed',
    'submitted' => 'Submitted for review', 'approved' => 'Approved', 'corrections_requested' => 'Corrections requested', 'reopened' => 'Reopened',
];

function status_button(string $taskId, string $to, string $label, string $class = 'btn-light'): void { ?>
  <form method="post" action="<?= e(url('task_action.php')) ?>" class="inline">
    <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= e($taskId) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="<?= e($to) ?>">
    <button class="btn <?= e($class) ?>" type="submit"><?= e($label) ?></button>
  </form>
<?php }

render_header('Task details', 'tasks.php');
?>
<div class="page-actions">
  <a class="btn btn-light" href="<?= e(url('tasks.php')) ?>">&larr; All tasks</a>
  <?php if ($isManager && $t['status'] !== 'completed'): ?><a class="btn btn-light" href="<?= e(url('task_form.php?id=' . $id)) ?>">Edit Task</a><?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h2><?= e($t['title']) ?></h2><div><?= status_badge($t['status'], $overdue) ?> <?= priority_badge($t['priority']) ?></div></div>
  <?php if ($t['description']): ?><p class="prewrap"><?= e($t['description']) ?></p><?php else: ?><p class="muted">No description.</p><?php endif; ?>
  <dl class="detail-grid">
    <div><dt>Project</dt><dd><a href="<?= e(url('project_view.php?id=' . (int)$t['project_id'])) ?>"><?= e($t['project_name']) ?></a></dd></div>
    <div><dt>Assigned to</dt><dd><?= e($t['assignee_name']) ?><?= $t['assignee_status'] === 'disabled' ? ' <span class="badge gray">Disabled</span>' : '' ?></dd></div>
    <div><dt>Created by</dt><dd><?= e($t['creator_name']) ?></dd></div>
    <div><dt>Created</dt><dd><?= e(fmt_datetime($t['created_at'])) ?></dd></div>
    <div><dt>Start date</dt><dd><?= e(fmt_date($t['start_date'])) ?></dd></div>
    <div><dt>Deadline</dt><dd class="<?= $overdue ? 'text-red' : '' ?>"><?= e(fmt_date($t['deadline'])) ?><?= $overdue ? ' (overdue)' : '' ?></dd></div>
    <?php if ($t['submitted_at']): ?><div><dt>Last submitted</dt><dd><?= e(fmt_datetime($t['submitted_at'])) ?></dd></div><?php endif; ?>
    <?php if ($t['completed_at']): ?><div><dt>Completed</dt><dd><?= e(fmt_datetime($t['completed_at'])) ?></dd></div><?php endif; ?>
  </dl>
</div>

<?php if ($t['review_feedback']): ?>
<div class="alert <?= $t['status'] === 'completed' ? 'alert-success' : 'alert-warning' ?>">
  <strong>Manager feedback:</strong> <span class="prewrap"><?= e($t['review_feedback']) ?></span>
</div>
<?php endif; ?>

<?php if ($next): ?>
<div class="card gray">
  <h2>Actions</h2>
  <?php if ($canReview): ?>
    <p>This work was submitted for review. Approve it, or send it back with feedback.</p>
    <form method="post" action="<?= e(url('task_action.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="action" value="status">
      <div class="field"><label for="note">Feedback <span class="muted small">(required when requesting corrections)</span></label>
        <textarea id="note" name="note" maxlength="2000"></textarea></div>
      <div class="form-actions">
        <button class="btn btn-success" type="submit" name="to" value="completed" data-multi>Approve work</button>
        <button class="btn btn-danger" type="submit" name="to" value="in_progress" data-multi>Request corrections</button>
      </div>
    </form>
  <?php elseif ($canReopen): ?>
    <form method="post" action="<?= e(url('task_action.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="in_progress">
      <div class="field"><label for="note">Reason for reopening <span class="req">*</span></label><textarea id="note" name="note" maxlength="2000" required></textarea></div>
      <button class="btn btn-light" type="submit">Reopen task</button>
    </form>
  <?php else: ?>
    <div class="form-actions">
    <?php if (in_array('in_progress', $next, true)) status_button((string)$id, 'in_progress', $t['status'] === 'on_hold' ? 'Resume work' : 'Start work', 'btn'); ?>
    <?php if (in_array('pending', $next, true)) status_button((string)$id, 'pending', 'Move back to Pending'); ?>
    <?php if (in_array('on_hold', $next, true)) status_button((string)$id, 'on_hold', 'Put on hold'); ?>
    </div>
    <?php if (in_array('submitted', $next, true)): ?>
      <form method="post" action="<?= e(url('task_action.php')) ?>" style="margin-top:14px" data-confirm="Submit this work for review?">
        <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="submitted">
        <div class="field"><label for="note">Note for your manager <span class="muted small">(optional)</span></label><textarea id="note" name="note" maxlength="2000" placeholder="Describe what you completed"></textarea></div>
        <button class="btn btn-success" type="submit">Submit for review</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php elseif ($t['status'] === 'submitted' && $isAssignee): ?>
  <div class="alert alert-info">Your work is waiting for review by your manager.</div>
<?php endif; ?>

<div class="two-col">
  <div class="card">
    <h2>Comments &amp; feedback</h2>
    <?php if (!$comments): ?><div class="empty"><strong>No comments yet</strong>Use the box below to start the discussion.</div><?php endif; ?>
    <?php foreach ($comments as $c): ?>
      <div class="comment <?= e($c['kind']) ?>">
        <div class="meta"><strong><?= e($c['full_name']) ?></strong> &middot; <?= e(fmt_datetime($c['created_at'])) ?>
          <?= $c['kind'] === 'feedback' ? '<span class="badge orange">Feedback</span>' : ($c['kind'] === 'submission' ? '<span class="badge purple">Submission note</span>' : '') ?></div>
        <div class="prewrap"><?= e($c['comment']) ?></div>
      </div>
    <?php endforeach; ?>
    <form method="post" action="<?= e(url('task_action.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="action" value="comment">
      <div class="field"><label for="comment">Add a comment</label><textarea id="comment" name="comment" maxlength="2000" required></textarea></div>
      <button class="btn" type="submit">Post comment</button>
    </form>
  </div>
  <div class="card">
    <h2>Activity history</h2>
    <ul class="timeline">
      <?php foreach ($logs as $l): ?>
        <li><strong><?= e($actionText[$l['action']] ?? $l['action']) ?></strong>
          <?php if ($l['old_value'] !== null || $l['new_value'] !== null): ?>
            <?= e($l['old_value'] ?? '') ?><?= $l['old_value'] !== null && $l['new_value'] !== null ? ' &rarr; ' : '' ?><?= e($l['new_value'] ?? '') ?>
          <?php endif; ?>
          <?php if ($l['details'] && !in_array($l['action'], ['updated', 'reassigned', 'status_changed'], true)): ?><div class="muted small prewrap"><?= e($l['details']) ?></div><?php endif; ?>
          <?php if ($l['action'] === 'updated' && $l['details']): ?><div class="muted small"><?= e($l['details']) ?></div><?php endif; ?>
          <div class="muted small">by <?= e($l['full_name']) ?> &middot; <?= e(fmt_datetime($l['created_at'])) ?></div></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php render_footer();
