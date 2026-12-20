<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
$pdo = db();
[$cond, $params] = task_scope($u);

// ---- task counts (one query, all numbers come from the database) ----
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(t.status = 'pending'), 0)     AS pending,
            COALESCE(SUM(t.status = 'in_progress'), 0) AS in_progress,
            COALESCE(SUM(t.status = 'submitted'), 0)   AS submitted,
            COALESCE(SUM(t.status = 'completed'), 0)   AS completed,
            COALESCE(SUM(" . SQL_OVERDUE . "), 0)      AS overdue
       FROM tasks t WHERE $cond"
);
$stmt->execute($params);
$c = array_map('intval', $stmt->fetch());

$awaiting = 0;
if (is_manager($u)) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM tasks t JOIN projects p ON p.id = t.project_id WHERE t.status = 'submitted' AND p.manager_id = ?");
    $st->execute([(int)$u['id']]);
    $awaiting = (int)$st->fetchColumn();
}
$cards = [];
if (is_admin($u)) {
    $employees = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('manager','employee') AND status = 'active'")->fetchColumn();
    $projects  = (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
    $cards = [
        ['Total Employees', $employees, '', 'employees.php'],
        ['Total Projects',  $projects,  '', 'projects.php'],
        ['Total Tasks',     $c['total'], '', 'tasks.php'],
        ['Pending Tasks',   $c['pending'], 'orange', 'tasks.php?status=pending'],
        ['Completed Tasks', $c['completed'], 'green', 'tasks.php?status=completed'],
        ['Overdue Tasks',   $c['overdue'], 'red', 'tasks.php?overdue=1'],
    ];
    $note = 'Showing the whole organization. "Total Employees" counts active managers and employees.';
} elseif (is_manager($u)) {
    [$pc, $pp] = project_scope($u);
    $st = $pdo->prepare("SELECT COUNT(*) FROM projects p WHERE $pc"); $st->execute($pp);
    $projects = (int)$st->fetchColumn();
    $cards = [
        ['My Projects',     $projects, '', 'projects.php'],
        ['Total Tasks',     $c['total'], '', 'tasks.php'],
        ['Pending Tasks',   $c['pending'], 'orange', 'tasks.php?status=pending'],
        ['Awaiting My Review', $awaiting, 'purple', 'tasks.php?status=submitted&review=1'],
        ['Completed Tasks', $c['completed'], 'green', 'tasks.php?status=completed'],
        ['Overdue Tasks',   $c['overdue'], 'red', 'tasks.php?overdue=1'],
    ];
    $note = 'Showing tasks in your projects and tasks assigned to you.';
} else {
    $cards = [
        ['My Tasks',        $c['total'], '', 'tasks.php'],
        ['Pending',         $c['pending'], 'orange', 'tasks.php?status=pending'],
        ['In Progress',     $c['in_progress'], '', 'tasks.php?status=in_progress'],
        ['Submitted for Review', $c['submitted'], 'purple', 'tasks.php?status=submitted'],
        ['Completed',       $c['completed'], 'green', 'tasks.php?status=completed'],
        ['Overdue',         $c['overdue'], 'red', 'tasks.php?overdue=1'],
    ];
    $note = 'Showing only the tasks assigned to you.';
}

// ---- lists ----
$list = function (string $extraWhere, string $order, int $limit, array $extraParams = []) use ($pdo, $cond, $params): array {
    $s = $pdo->prepare(
        "SELECT t.id, t.title, t.deadline, t.status, t.priority, p.name AS project_name, a.full_name AS assignee_name
           FROM tasks t JOIN projects p ON p.id = t.project_id JOIN users a ON a.id = t.assigned_to
          WHERE $cond $extraWhere ORDER BY $order LIMIT $limit"
    );
    $s->execute(array_merge($params, $extraParams));
    return $s->fetchAll();
};
$overdueList = $list('AND ' . SQL_OVERDUE, 't.deadline ASC', 5);
$recent = $list('', 't.created_at DESC, t.id DESC', 5);
// Work waiting for THIS user to review: admin = all submitted; manager = submitted tasks in projects they manage
$reviewList = [];
if (is_admin($u)) {
    $reviewList = $list("AND t.status = 'submitted'", 't.submitted_at ASC', 5);
} elseif (is_manager($u)) {
    $reviewList = $list("AND t.status = 'submitted' AND p.manager_id = ?", 't.submitted_at ASC', 5, [(int)$u['id']]);
}

function dash_table(array $rows, bool $showAssignee): void { ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Task</th><th>Project</th><?php if ($showAssignee): ?><th>Assigned to</th><?php endif; ?><th>Deadline</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= task_is_overdue($r) ? 'row-overdue' : '' ?>">
        <td><a href="<?= e(url('task_view.php?id=' . (int)$r['id'])) ?>"><?= e($r['title']) ?></a></td>
        <td><?= e($r['project_name']) ?></td>
        <?php if ($showAssignee): ?><td><?= e($r['assignee_name']) ?></td><?php endif; ?>
        <td class="nowrap"><?= e(fmt_date($r['deadline'])) ?></td>
        <td><?= status_badge($r['status'], task_is_overdue($r)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
<?php }

$showAssignee = $u['role'] !== 'employee';
render_header('Dashboard', 'dashboard.php');
?>
<p class="muted">Welcome back, <strong><?= e($u['full_name']) ?></strong>. <?= e($note) ?></p>

<div class="stats">
  <?php foreach ($cards as [$label, $value, $color, $link]): ?>
    <a class="stat <?= e($color) ?>" href="<?= e(url($link)) ?>">
      <div class="num"><?= (int)$value ?></div>
      <div class="lbl"><?= e($label) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($u['role'] !== 'employee'): ?>
<div class="page-actions">
  <?php if (is_admin($u)): ?>
    <a class="btn" href="<?= e(url('employee_form.php')) ?>"><?= icon('plus') ?> Add Employee</a>
    <a class="btn btn-light" href="<?= e(url('project_form.php')) ?>"><?= icon('plus') ?> New Project</a>
  <?php endif; ?>
  <a class="btn btn-light" href="<?= e(url('task_form.php')) ?>"><?= icon('plus') ?> New Task</a>
  <a class="btn btn-light" href="<?= e(url('reports.php')) ?>">View Reports</a>
</div>
<?php endif; ?>

<?php if ($u['role'] !== 'employee'): ?>
<div class="card">
  <div class="card-head"><h2>Waiting for review</h2><a href="<?= e(url('tasks.php?status=submitted')) ?>" class="small">View all</a></div>
  <?php if ($reviewList): dash_table($reviewList, true); else: ?>
    <div class="empty"><strong>Nothing to review</strong>Submitted work will appear here.</div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h2>Overdue tasks</h2><a href="<?= e(url('tasks.php?overdue=1')) ?>" class="small">View all</a></div>
  <?php if ($overdueList): dash_table($overdueList, $showAssignee); else: ?>
    <div class="empty"><strong>No overdue tasks</strong>Great - everything is on schedule.</div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h2><?= $u['role'] === 'employee' ? 'Newest tasks assigned to me' : 'Recently created tasks' ?></h2><a href="<?= e(url('tasks.php')) ?>" class="small">View all</a></div>
  <?php if ($recent): dash_table($recent, $showAssignee); else: ?>
    <div class="empty"><strong>No tasks yet</strong>
      <?= $u['role'] === 'employee' ? 'Tasks assigned to you will appear here.' : 'Create a project, then add your first task.' ?></div>
  <?php endif; ?>
</div>
<?php render_footer();
