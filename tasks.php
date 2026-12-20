<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
$pdo = db();
[$cond, $params] = task_scope($u);
$isEmployee = $u['role'] === 'employee';

$q = get('q'); $status = get('status'); $priority = get('priority'); $projectF = get('project'); $assigneeF = get('assignee');
$overdueF = get('overdue') === '1'; $reviewF = get('review') === '1';
$from = get('from'); $to = get('to'); $sort = get('sort', 'deadline');
$where = [$cond]; $args = $params;
if ($q !== '') { $where[] = "(t.title LIKE ? ESCAPE '|' OR t.description LIKE ? ESCAPE '|')"; $args[] = like_param($q); $args[] = like_param($q); }
if (isset(TASK_STATUSES[$status])) { $where[] = 't.status = ?'; $args[] = $status; } else { $status = ''; }
if (isset(PRIORITIES[$priority])) { $where[] = 't.priority = ?'; $args[] = $priority; } else { $priority = ''; }
if (ctype_digit($projectF) && $projectF !== '') { $where[] = 't.project_id = ?'; $args[] = (int)$projectF; } else { $projectF = ''; }
if (!$isEmployee && ctype_digit($assigneeF) && $assigneeF !== '') { $where[] = 't.assigned_to = ?'; $args[] = (int)$assigneeF; } else { $assigneeF = ''; }
if ($overdueF) { $where[] = SQL_OVERDUE; }
if ($reviewF && !$isEmployee) { $where[] = "t.status = 'submitted'"; if (!is_admin($u)) { $where[] = 'p.manager_id = ?'; $args[] = (int)$u['id']; } }
if ($from !== '' && valid_date($from)) { $where[] = 't.deadline >= ?'; $args[] = $from; } else { $from = ''; }
if ($to !== '' && valid_date($to)) { $where[] = 't.deadline <= ?'; $args[] = $to; } else { $to = ''; }
$order = match ($sort) {
    'created'  => 't.created_at DESC, t.id DESC',
    'priority' => "FIELD(t.priority,'high','medium','low'), t.deadline ASC",
    'title'    => 't.title ASC',
    default    => 't.deadline ASC, t.id ASC',
};
if (!in_array($sort, ['created', 'priority', 'title'], true)) $sort = 'deadline';
$w = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM tasks t JOIN projects p ON p.id = t.project_id WHERE $w"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn());
$stmt = $pdo->prepare(
    "SELECT t.id, t.title, t.deadline, t.status, t.priority, p.name AS project_name, a.full_name AS assignee_name
       FROM tasks t JOIN projects p ON p.id = t.project_id JOIN users a ON a.id = t.assigned_to
      WHERE $w ORDER BY $order LIMIT {$pg['per']} OFFSET {$pg['offset']}"
);
$stmt->execute($args);
$tasks = $stmt->fetchAll();

// dropdown values limited to what the user may see
$pc = $pdo->prepare("SELECT DISTINCT p.id, p.name FROM tasks t JOIN projects p ON p.id = t.project_id WHERE $cond ORDER BY p.name"); $pc->execute($params);
$projectOptions = $pc->fetchAll(PDO::FETCH_KEY_PAIR);
$assigneeOptions = [];
if (!$isEmployee) {
    $ac = $pdo->prepare("SELECT DISTINCT a.id, a.full_name FROM tasks t JOIN users a ON a.id = t.assigned_to WHERE $cond ORDER BY a.full_name"); $ac->execute($params);
    $assigneeOptions = $ac->fetchAll(PDO::FETCH_KEY_PAIR);
}
$filtered = ($q !== '' || $status !== '' || $priority !== '' || $projectF !== '' || $assigneeF !== '' || $overdueF || $reviewF || $from !== '' || $to !== '');

render_header($isEmployee ? 'My Tasks' : 'Tasks', 'tasks.php');
?>
<?php if (!$isEmployee): ?>
<div class="page-actions"><a class="btn" href="<?= e(url('task_form.php')) ?>"><?= icon('plus') ?> New Task</a></div>
<?php endif; ?>

<form class="filters" method="get" action="<?= e(url('tasks.php')) ?>">
  <div class="field grow"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Task title or description"></div>
  <div class="field"><label for="status">Status</label><select id="status" name="status"><?= select_options(TASK_STATUSES, $status, 'All statuses') ?></select></div>
  <div class="field"><label for="priority">Priority</label><select id="priority" name="priority"><?= select_options(PRIORITIES, $priority, 'All priorities') ?></select></div>
  <div class="field"><label for="project">Project</label><select id="project" name="project"><?= select_options($projectOptions, $projectF, 'All projects') ?></select></div>
  <?php if (!$isEmployee): ?>
  <div class="field"><label for="assignee">Assigned to</label><select id="assignee" name="assignee"><?= select_options($assigneeOptions, $assigneeF, 'Anyone') ?></select></div>
  <?php endif; ?>
  <div class="field"><label for="from">Deadline from</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label for="to">Deadline to</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="field"><label for="sort">Sort by</label><select id="sort" name="sort"><?= select_options(['deadline' => 'Deadline', 'priority' => 'Priority', 'created' => 'Newest', 'title' => 'Title'], $sort) ?></select></div>
  <div class="field"><label class="check"><input type="checkbox" name="overdue" value="1" <?= $overdueF ? 'checked' : '' ?>> Overdue only</label></div>
  <?php if ($reviewF): ?><input type="hidden" name="review" value="1"><?php endif; ?>
  <div class="actions"><button class="btn" type="submit">Filter</button><a class="btn btn-light" href="<?= e(url('tasks.php')) ?>">Reset</a></div>
</form>

<?php if (!$tasks): ?>
  <div class="empty"><strong><?= $filtered ? 'No tasks match your filters' : 'No tasks yet' ?></strong>
    <?= $filtered ? 'Try removing a filter.' : ($isEmployee ? 'Tasks assigned to you will appear here.' : 'Click "New Task" to assign the first task.') ?></div>
<?php else: ?>
  <p class="result-count"><?= $pg['total'] ?> task<?= $pg['total'] === 1 ? '' : 's' ?> found</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Task</th><th>Project</th><?php if (!$isEmployee): ?><th>Assigned to</th><?php endif; ?><th>Deadline</th><th>Priority</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): $od = task_is_overdue($t); ?>
      <tr class="<?= $od ? 'row-overdue' : '' ?>">
        <td><a href="<?= e(url('task_view.php?id=' . (int)$t['id'])) ?>"><strong><?= e($t['title']) ?></strong></a></td>
        <td><?= e($t['project_name']) ?></td>
        <?php if (!$isEmployee): ?><td><?= e($t['assignee_name']) ?></td><?php endif; ?>
        <td class="nowrap <?= $od ? 'text-red' : '' ?>"><?= e(fmt_date($t['deadline'])) ?></td>
        <td><?= priority_badge($t['priority']) ?></td>
        <td><?= status_badge($t['status'], $od) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= render_pagination($pg) ?>
<?php endif; ?>
<?php render_footer();
