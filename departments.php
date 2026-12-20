<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/users.php';

$me = require_role('admin');
$pdo = db();

if (is_post()) {
    require_post();
    $action = post('action'); $name = post('name'); $id = (int)post('id');
    $nameOk = $name !== '' && str_len($name) <= 100;
    try {
        if ($action === 'add') {
            if (!$nameOk) { flash('error', 'Enter a department name (up to 100 characters).'); }
            else { $pdo->prepare('INSERT INTO departments (name) VALUES (?)')->execute([$name]); flash('success', 'Department "' . $name . '" added.'); }
        } elseif ($action === 'rename') {
            if (!$nameOk) { flash('error', 'Enter a department name (up to 100 characters).'); }
            else {
                $st = $pdo->prepare('UPDATE departments SET name = ? WHERE id = ?'); $st->execute([$name, $id]);
                flash('success', 'Department renamed.');
            }
        } elseif ($action === 'delete') {
            $n = $pdo->prepare('SELECT COUNT(*) FROM users WHERE department_id = ?'); $n->execute([$id]);
            if ((int)$n->fetchColumn() > 0) { flash('error', 'This department still has employees. Move them to another department first.'); }
            else { $pdo->prepare('DELETE FROM departments WHERE id = ?')->execute([$id]); flash('success', 'Department deleted.'); }
        } else {
            flash('error', 'Unknown action.');
        }
    } catch (PDOException $ex) {
        if ((int)($ex->errorInfo[1] ?? 0) === 1062) flash('error', 'A department with that name already exists.');
        else throw $ex;
    }
    redirect('departments.php');
}

$rows = $pdo->query('SELECT d.id, d.name, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS people FROM departments d ORDER BY d.name')->fetchAll();
render_header('Departments', 'employees.php');
?>
<div class="two-col">
  <div>
    <?php if (!$rows): ?>
      <div class="empty"><strong>No departments yet</strong>Add your first department using the form.</div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Department</th><th>Employees</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td>
              <form method="post" action="<?= e(url('departments.php')) ?>" style="display:flex;gap:8px">
                <?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="text" name="name" value="<?= e($r['name']) ?>" maxlength="100" required aria-label="Department name">
                <button class="btn btn-light btn-sm" type="submit">Rename</button>
              </form>
            </td>
            <td><a href="<?= e(url('employees.php?department=' . (int)$r['id'])) ?>"><?= (int)$r['people'] ?></a></td>
            <td class="actions">
              <form method="post" action="<?= e(url('departments.php')) ?>" data-confirm="Delete the department &quot;<?= e($r['name']) ?>&quot;?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Add department</h2>
    <form method="post" action="<?= e(url('departments.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <div class="field"><label for="name">Name <span class="req">*</span></label><input type="text" id="name" name="name" maxlength="100" required></div>
      <button class="btn" type="submit">Add department</button>
    </form>
    <p class="small muted" style="margin-top:12px"><a href="<?= e(url('employees.php')) ?>">&larr; Back to employees</a></p>
  </div>
</div>
<?php render_footer();
