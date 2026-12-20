<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/users.php';

$me = require_role('admin');
$pdo = db();

$q = get('q'); $dept = get('department'); $status = get('status'); $role = get('role');
$where = ['1=1']; $params = [];
if ($q !== '') {
    $where[] = "(u.full_name LIKE ? ESCAPE '|' OR u.email LIKE ? ESCAPE '|')";
    $params[] = like_param($q); $params[] = like_param($q);
}
if ($dept === 'none') { $where[] = 'u.department_id IS NULL'; }
elseif (ctype_digit($dept) && $dept !== '') { $where[] = 'u.department_id = ?'; $params[] = (int)$dept; }
if (in_array($status, ['active', 'disabled'], true)) { $where[] = 'u.status = ?'; $params[] = $status; } else { $status = ''; }
if (isset(ROLES[$role])) { $where[] = 'u.role = ?'; $params[] = $role; } else { $role = ''; }
$w = implode(' AND ', $where);

$count = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $w"); $count->execute($params);
$pg = paginate((int)$count->fetchColumn());
$stmt = $pdo->prepare(
    "SELECT u.*, d.name AS department_name,
            (SELECT COUNT(*) FROM tasks t WHERE t.assigned_to = u.id AND t.status <> 'completed') AS open_tasks
       FROM users u LEFT JOIN departments d ON d.id = u.department_id
      WHERE $w ORDER BY u.status ASC, u.full_name ASC LIMIT {$pg['per']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$users = $stmt->fetchAll();
$departments = departments_list();
$returnQuery = http_build_query(array_filter(['q' => $q, 'department' => $dept, 'status' => $status, 'role' => $role, 'page' => get('page')], fn($v) => $v !== ''));

render_header('Employees', 'employees.php');
?>
<div class="page-actions">
  <a class="btn" href="<?= e(url('employee_form.php')) ?>"><?= icon('plus') ?> Add Employee</a>
  <a class="btn btn-light" href="<?= e(url('departments.php')) ?>">Manage Departments</a>
</div>

<form class="filters" method="get" action="<?= e(url('employees.php')) ?>">
  <div class="field grow"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or email"></div>
  <div class="field"><label for="department">Department</label>
    <select id="department" name="department"><?= select_options(['none' => '(No department)'] + $departments, $dept, 'All departments') ?></select></div>
  <div class="field"><label for="role">Role</label>
    <select id="role" name="role"><?= select_options(ROLES, $role, 'All roles') ?></select></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status"><?= select_options(['active' => 'Active', 'disabled' => 'Disabled'], $status, 'All') ?></select></div>
  <div class="actions"><button class="btn" type="submit">Filter</button><a class="btn btn-light" href="<?= e(url('employees.php')) ?>">Reset</a></div>
</form>

<?php if (!$users): ?>
  <div class="empty"><strong><?= ($q !== '' || $dept !== '' || $status !== '' || $role !== '') ? 'No employees match your search' : 'No employees yet' ?></strong>
    <?= ($q !== '' || $dept !== '' || $status !== '' || $role !== '') ? 'Try different filters.' : 'Click "Add Employee" to create the first account.' ?></div>
<?php else: ?>
  <p class="result-count"><?= $pg['total'] ?> account<?= $pg['total'] === 1 ? '' : 's' ?> found</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Email</th><th>Department</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($users as $r): $isMe = (int)$r['id'] === (int)$me['id']; ?>
      <tr>
        <td><strong><?= e($r['full_name']) ?></strong><?= $isMe ? ' <span class="muted small">(you)</span>' : '' ?></td>
        <td><?= e($r['email']) ?></td>
        <td><?= e($r['department_name'] ?? '-') ?></td>
        <td><?= e(ROLES[$r['role']]) ?></td>
        <td><span class="badge <?= $r['status'] === 'active' ? 'green' : 'gray' ?>"><?= $r['status'] === 'active' ? 'Active' : 'Disabled' ?></span></td>
        <td class="nowrap"><?= e(fmt_datetime($r['last_login_at'])) ?></td>
        <td class="actions">
          <a class="btn btn-light btn-sm" href="<?= e(url('employee_form.php?id=' . (int)$r['id'])) ?>">Edit</a>
          <?php if (!$isMe): ?>
            <?php if ($r['status'] === 'active'): ?>
              <form method="post" action="<?= e(url('employee_status.php')) ?>"
                    data-confirm="Disable <?= e($r['full_name']) ?>? They will no longer be able to log in. Their tasks and history are kept<?= (int)$r['open_tasks'] > 0 ? ' (they still have ' . (int)$r['open_tasks'] . ' unfinished task(s) - reassign them)' : '' ?>.">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="to" value="disabled">
                <input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                <button class="btn btn-danger btn-sm" type="submit">Disable</button>
              </form>
            <?php else: ?>
              <form method="post" action="<?= e(url('employee_status.php')) ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="to" value="active">
                <input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                <button class="btn btn-success btn-sm" type="submit">Reactivate</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= render_pagination($pg) ?>
<?php endif; ?>
<?php render_footer();
