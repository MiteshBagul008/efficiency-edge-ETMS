<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/reports.php';

$u = require_role('admin', 'manager');
$options = report_options($u);
$f = report_filters($u, $_GET, $options);
$v = $f['values'];

// ---- CSV export (same validated filters as the page) ----
$export = get('export');
if ($export !== '') {
    if ($f['errors'] || !in_array($export, ['tasks', 'employees', 'projects'], true)) {
        render_error_page(400, 'Cannot export', 'The report filters are not valid. Please go back, fix them and try again.');
    }
    $stamp = date('Ymd');
    if ($export === 'tasks') {
        $rows = [];
        foreach (report_task_rows($f) as $r) {
            $rows[] = [(int)$r['id'], $r['title'], $r['project_name'], $r['assignee'], $r['creator'], PRIORITIES[$r['priority']],
                       TASK_STATUSES[$r['status']], task_is_overdue($r) ? 'Yes' : 'No', $r['start_date'], $r['deadline'], $r['created_at'], $r['completed_at']];
        }
        send_csv("efficiency-edge-tasks-$stamp.csv",
            ['Task ID', 'Title', 'Project', 'Assigned To', 'Created By', 'Priority', 'Status', 'Overdue', 'Start Date', 'Deadline', 'Created', 'Completed'], $rows);
    }
    if ($export === 'employees') {
        $rows = [];
        foreach (report_by_employee($f) as $r) {
            $rows[] = [$r['full_name'], (int)$r['total'], (int)$r['completed'], (int)$r['pending'], (int)$r['in_progress'], (int)$r['submitted'],
                       (int)$r['on_hold'], (int)$r['overdue'], progress_percent((int)$r['total'], (int)$r['completed'])];
        }
        send_csv("efficiency-edge-employee-progress-$stamp.csv",
            ['Employee', 'Total Tasks', 'Completed', 'Pending', 'In Progress', 'Submitted for Review', 'On Hold', 'Overdue', 'Completion %'], $rows);
    }
    $rows = [];
    foreach (report_by_project($u, $f) as $r) {
        $rows[] = [$r['name'], $r['manager_name'], PROJECT_STATUSES[$r['status']], (int)$r['total'], (int)$r['completed'], (int)$r['pending'],
                   (int)$r['in_progress'], (int)$r['submitted'], (int)$r['on_hold'], (int)$r['overdue'], progress_percent((int)$r['total'], (int)$r['completed'])];
    }
    send_csv("efficiency-edge-project-progress-$stamp.csv",
        ['Project', 'Manager', 'Project Status', 'Total Tasks', 'Completed', 'Pending', 'In Progress', 'Submitted for Review', 'On Hold', 'Overdue', 'Completion %'], $rows);
}

// ---- page ----
$sum = $byEmp = $byProj = null;
if (!$f['errors']) {
    $sum = report_summary($f);
    $byEmp = report_by_employee($f);
    $byProj = report_by_project($u, $f);
}
$active = array_filter($v, fn($x) => $x !== '');
$exportQuery = fn(string $type) => http_build_query(array_merge($active, ['export' => $type]));

render_header('Reports', 'reports.php');
?>
<form class="filters" method="get" action="<?= e(url('reports.php')) ?>">
  <div class="<?= field_class($f['errors'], 'from') ?>"><label for="from">Deadline from</label>
    <input type="date" id="from" name="from" value="<?= e($v['from']) ?>"><?= field_error($f['errors'], 'from') ?></div>
  <div class="<?= field_class($f['errors'], 'to') ?>"><label for="to">Deadline to</label>
    <input type="date" id="to" name="to" value="<?= e($v['to']) ?>"><?= field_error($f['errors'], 'to') ?></div>
  <div class="<?= field_class($f['errors'], 'project') ?>"><label for="project">Project</label>
    <select id="project" name="project"><?= select_options($options['projects'], $v['project'], 'All projects') ?></select><?= field_error($f['errors'], 'project') ?></div>
  <div class="<?= field_class($f['errors'], 'employee') ?>"><label for="employee">Employee</label>
    <select id="employee" name="employee"><?= select_options($options['employees'], $v['employee'], 'All employees') ?></select><?= field_error($f['errors'], 'employee') ?></div>
  <div class="actions">
    <button class="btn" type="submit">Apply filters</button>
    <?php if ($active): ?><a class="btn btn-light" href="<?= e(url('reports.php')) ?>">Clear</a><?php endif; ?>
  </div>
</form>

<?php if ($f['errors']): ?>
  <div class="alert alert-error" role="alert">Please fix the filters above. No report is shown until they are valid.</div>
<?php else: ?>
  <p class="muted small">
    <?= is_admin($u) ? 'Showing all tasks in the organization.' : 'Showing tasks in your projects and tasks assigned to you.' ?>
    The date range filters by task <strong>deadline</strong>.
    <?php if ($active): ?>Filters are applied.<?php endif; ?>
  </p>

  <?php if ($sum['total'] === 0): ?>
    <div class="empty"><strong>No tasks match these filters</strong><?= $active ? 'Try a wider date range or clear the filters.' : 'Create a project and some tasks to see reports here.' ?></div>
  <?php else: ?>
  <div class="stats">
    <div class="stat"><div class="num"><?= $sum['total'] ?></div><div class="lbl">Total Tasks</div></div>
    <div class="stat green"><div class="num"><?= $sum['completed'] ?></div><div class="lbl">Completed</div></div>
    <div class="stat orange"><div class="num"><?= $sum['pending'] ?></div><div class="lbl">Pending</div></div>
    <div class="stat"><div class="num"><?= $sum['in_progress'] ?></div><div class="lbl">In Progress</div></div>
    <div class="stat purple"><div class="num"><?= $sum['submitted'] ?></div><div class="lbl">Submitted for Review</div></div>
    <div class="stat"><div class="num"><?= $sum['on_hold'] ?></div><div class="lbl">On Hold</div></div>
    <div class="stat red"><div class="num"><?= $sum['overdue'] ?></div><div class="lbl">Overdue</div></div>
  </div>

  <div class="page-actions">
    <a class="btn btn-light" href="<?= e(url('reports.php?' . $exportQuery('tasks'))) ?>">Download tasks (CSV)</a>
    <a class="btn btn-light" href="<?= e(url('reports.php?' . $exportQuery('employees'))) ?>">Download employee progress (CSV)</a>
    <a class="btn btn-light" href="<?= e(url('reports.php?' . $exportQuery('projects'))) ?>">Download project progress (CSV)</a>
  </div>

  <div class="card">
    <div class="card-head"><h2>Employee task progress</h2></div>
    <p class="muted small">Completion % = completed tasks &divide; all tasks of that employee.</p>
    <div class="table-wrap"><table>
      <thead><tr><th>Employee</th><th>Total</th><th>Completed</th><th>Pending</th><th>In progress</th><th>Submitted</th><th>On hold</th><th>Overdue</th><th>Completion</th></tr></thead>
      <tbody>
      <?php foreach ($byEmp as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?><?= $r['user_status'] === 'disabled' ? ' <span class="badge gray">Disabled</span>' : '' ?></td>
          <td><?= (int)$r['total'] ?></td><td class="text-green"><?= (int)$r['completed'] ?></td><td><?= (int)$r['pending'] ?></td>
          <td><?= (int)$r['in_progress'] ?></td><td><?= (int)$r['submitted'] ?></td><td><?= (int)$r['on_hold'] ?></td>
          <td class="<?= (int)$r['overdue'] ? 'text-red' : '' ?>"><?= (int)$r['overdue'] ?></td>
          <td class="nowrap"><?= progress_bar(progress_percent((int)$r['total'], (int)$r['completed'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Project progress</h2></div>
    <p class="muted small">Progress = completed tasks &divide; all tasks of the project (only tasks matching the filters are counted).</p>
    <?php if (!$byProj): ?><div class="empty"><strong>No projects</strong></div><?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Project</th><th>Manager</th><th>Status</th><th>Total</th><th>Completed</th><th>Pending</th><th>Overdue</th><th>Progress</th></tr></thead>
      <tbody>
      <?php foreach ($byProj as $r): ?>
        <tr>
          <td><a href="<?= e(url('project_view.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a></td>
          <td><?= e($r['manager_name']) ?></td><td><?= project_badge($r['status']) ?></td>
          <td><?= (int)$r['total'] ?></td><td class="text-green"><?= (int)$r['completed'] ?></td><td><?= (int)$r['pending'] ?></td>
          <td class="<?= (int)$r['overdue'] ? 'text-red' : '' ?>"><?= (int)$r['overdue'] ?></td>
          <td class="nowrap"><?= progress_bar(progress_percent((int)$r['total'], (int)$r['completed'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php render_footer();
