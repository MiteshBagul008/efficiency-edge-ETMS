<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/projects.php';

$u = require_login();
$id = (int)get('id');
$p = $id > 0 ? find_project($id, $u) : null;
if (!$p) { render_error_page(404, 'Project not found', 'This project does not exist or you do not have access to it.'); }

$stats = project_stats($id);
$members = project_members($id);
[$cond, $params] = task_scope($u);
$stmt = db()->prepare(
    "SELECT t.id, t.title, t.deadline, t.status, t.priority, a.full_name AS assignee_name
       FROM tasks t JOIN users a ON a.id = t.assigned_to
      WHERE t.project_id = ? AND $cond ORDER BY t.deadline ASC, t.id ASC LIMIT 100"
);
$stmt->execute(array_merge([$id], $params));
$tasks = $stmt->fetchAll();
$canManage = can_manage_project($u, $p);

render_header('Project: ' . $p['name'], 'projects.php');
?>
<div class="page-actions">
  <a class="btn btn-light" href="<?= e(url('projects.php')) ?>">&larr; All projects</a>
  <?php if ($canManage): ?>
    <a class="btn" href="<?= e(url('task_form.php?project_id=' . $id)) ?>"><?= icon('plus') ?> Add Task</a>
    <a class="btn btn-light" href="<?= e(url('project_form.php?id=' . $id)) ?>">Edit Project</a>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h2><?= e($p['name']) ?></h2><?= project_badge($p['status']) ?></div>
  <?php if ($p['description']): ?><p class="prewrap"><?= e($p['description']) ?></p><?php endif; ?>
  <dl class="detail-grid">
    <div><dt>Project manager</dt><dd><?= e($p['manager_name']) ?></dd></div>
    <div><dt>Start date</dt><dd><?= e(fmt_date($p['start_date'])) ?></dd></div>
    <div><dt>End date</dt><dd><?= e(fmt_date($p['end_date'])) ?></dd></div>
    <div><dt>Created by</dt><dd><?= e($p['creator_name']) ?></dd></div>
  </dl>
</div>

<div class="card">
  <h2>Progress</h2>
  <?php if ($stats['total'] === 0): ?>
    <div class="empty"><strong>No tasks yet</strong>Progress appears here once tasks are added.</div>
  <?php else: ?>
    <div class="progress lg"><div class="progress-fill" style="width:<?= $stats['percent'] ?>%"></div></div>
    <p><strong><?= $stats['percent'] ?>% complete</strong> <span class="muted">&mdash; <?= $stats['completed'] ?> of <?= $stats['total'] ?> tasks completed</span></p>
    <p class="small muted">Progress = completed tasks &divide; all tasks in the project.</p>
    <div class="stats" style="margin-bottom:0">
      <div class="stat orange"><div class="num"><?= $stats['pending'] ?></div><div class="lbl">Pending</div></div>
      <div class="stat"><div class="num"><?= $stats['in_progress'] ?></div><div class="lbl">In Progress</div></div>
      <div class="stat purple"><div class="num"><?= $stats['submitted'] ?></div><div class="lbl">Submitted for Review</div></div>
      <div class="stat"><div class="num"><?= $stats['on_hold'] ?></div><div class="lbl">On Hold</div></div>
      <div class="stat green"><div class="num"><?= $stats['completed'] ?></div><div class="lbl">Completed</div></div>
      <div class="stat red"><div class="num"><?= $stats['overdue'] ?></div><div class="lbl">Overdue</div></div>
    </div>
  <?php endif; ?>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h2><?= $u['role'] === 'employee' ? 'My tasks in this project' : 'Tasks' ?></h2></div>
    <?php if (!$tasks): ?>
      <div class="empty"><strong>No tasks to show</strong><?= $canManage ? 'Use "Add Task" to create the first one.' : 'Tasks assigned to you in this project will appear here.' ?></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Task</th><th>Assigned to</th><th>Deadline</th><th>Priority</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($tasks as $t): $od = task_is_overdue($t); ?>
          <tr class="<?= $od ? 'row-overdue' : '' ?>">
            <td><a href="<?= e(url('task_view.php?id=' . (int)$t['id'])) ?>"><?= e($t['title']) ?></a></td>
            <td><?= e($t['assignee_name']) ?></td>
            <td class="nowrap"><?= e(fmt_date($t['deadline'])) ?></td>
            <td><?= priority_badge($t['priority']) ?></td>
            <td><?= status_badge($t['status'], $od) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Team (<?= count($members) ?>)</h2>
    <ul class="list-plain">
      <?php foreach ($members as $m): ?>
        <li><span><?= e($m['full_name']) ?><?= (int)$m['id'] === (int)$p['manager_id'] ? ' <span class="badge blue">Manager</span>' : '' ?><?= $m['status'] === 'disabled' ? ' <span class="badge gray">Disabled</span>' : '' ?></span>
            <span class="muted small"><?= e($m['department_name'] ?? '') ?></span></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php render_footer();
