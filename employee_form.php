<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/users.php';

$me = require_role('admin');
$pdo = db();
$id = (int)get('id', (string)post('id', '0'));
$editing = $id > 0;
$existing = $editing ? find_user($id) : null;
if ($editing && !$existing) {
    flash('error', 'That employee could not be found.');
    redirect('employees.php');
}
$departments = departments_list();
$isSelf = $editing && (int)$existing['id'] === (int)$me['id'];

$v = [
    'full_name' => $existing['full_name'] ?? '', 'email' => $existing['email'] ?? '',
    'department_id' => (string)($existing['department_id'] ?? ''), 'role' => $existing['role'] ?? 'employee',
    'status' => $existing['status'] ?? 'active',
];
$errors = [];

if (is_post()) {
    require_post();
    $v = [
        'full_name' => post('full_name'), 'email' => strtolower(post('email')),
        'department_id' => post('department_id'), 'role' => post('role'), 'status' => post('status', 'active'),
    ];
    $password = (string)($_POST['password'] ?? '');

    if ($v['full_name'] === '' || str_len($v['full_name']) < 2 || str_len($v['full_name']) > 100) $errors['full_name'] = 'Enter the full name (2 to 100 characters).';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 150) $errors['email'] = 'Enter a valid email address.';
    if (!isset(ROLES[$v['role']])) $errors['role'] = 'Choose a role.';
    if (!in_array($v['status'], ['active', 'disabled'], true)) $errors['status'] = 'Choose a status.';
    if ($v['department_id'] !== '' && !isset($departments[(int)$v['department_id']])) $errors['department_id'] = 'Choose a department from the list.';
    if (!$editing || $password !== '') {
        if ($editing === false && $password === '') $errors['password'] = 'Enter a password for the new account.';
        elseif ($err = password_error($password)) $errors['password'] = $err;
    }

    // Duplicate email (case-insensitive collation also catches different capitalisation)
    if (!isset($errors['email'])) {
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
        $dup->execute([$v['email'], $editing ? $id : 0]);
        if ($dup->fetchColumn()) $errors['email'] = 'Another account already uses this email address.';
    }

    // Safety rules for editing
    if ($editing && !$errors) {
        if ($isSelf && ($v['role'] !== $existing['role'] || $v['status'] !== 'active')) {
            $errors['role'] = 'You cannot change your own role or disable your own account.';
        }
        $removingAdmin = $existing['role'] === 'admin' && $existing['status'] === 'active' && ($v['role'] !== 'admin' || $v['status'] !== 'active');
        if (!$errors && $removingAdmin && active_admin_count() <= 1) {
            $errors['role'] = 'There must always be at least one active administrator.';
        }
        if (!$errors && $existing['role'] === 'manager' && $v['role'] !== 'manager') {
            $n = $pdo->prepare('SELECT COUNT(*) FROM projects WHERE manager_id = ?'); $n->execute([$id]);
            if ((int)$n->fetchColumn() > 0) $errors['role'] = 'This person manages projects. Assign another manager to those projects before changing their role.';
        }
    }

    if (!$errors) {
        $deptId = $v['department_id'] === '' ? null : (int)$v['department_id'];
        try {
            if ($editing) {
                $sql = 'UPDATE users SET full_name = ?, email = ?, department_id = ?, role = ?, status = ?' . ($password !== '' ? ', password_hash = ?' : '') . ' WHERE id = ?';
                $args = [$v['full_name'], $v['email'], $deptId, $v['role'], $v['status']];
                if ($password !== '') $args[] = password_hash($password, PASSWORD_DEFAULT);
                $args[] = $id;
                $pdo->prepare($sql)->execute($args);
                flash('success', 'Employee details updated.' . ($password !== '' ? ' The password was changed.' : ''));
            } else {
                $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, department_id, status) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$v['full_name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['role'], $deptId, $v['status']]);
                flash('success', 'Employee "' . $v['full_name'] . '" was added.');
            }
            redirect('employees.php');
        } catch (PDOException $ex) {
            if ((int)($ex->errorInfo[1] ?? 0) === 1062) $errors['email'] = 'Another account already uses this email address.';
            else throw $ex;
        }
    }
}

render_header($editing ? 'Edit Employee' : 'Add Employee', 'employees.php');
?>
<div class="card">
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div><?php endif; ?>
  <form method="post" action="<?= e(url('employee_form.php' . ($editing ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="<?= field_class($errors, 'full_name') ?>">
        <label for="full_name">Full name <span class="req">*</span></label>
        <input type="text" id="full_name" name="full_name" value="<?= e($v['full_name']) ?>" maxlength="100" required>
        <?= field_error($errors, 'full_name') ?>
      </div>
      <div class="<?= field_class($errors, 'email') ?>">
        <label for="email">Email <span class="req">*</span></label>
        <input type="email" id="email" name="email" value="<?= e($v['email']) ?>" maxlength="150" required>
        <?= field_error($errors, 'email') ?>
      </div>
      <div class="<?= field_class($errors, 'password') ?>">
        <label for="password"><?= $editing ? 'New password' : 'Password' ?> <?= $editing ? '' : '<span class="req">*</span>' ?></label>
        <input type="password" id="password" name="password" autocomplete="new-password">
        <div class="hint"><?= $editing ? 'Leave empty to keep the current password. ' : '' ?>At least 8 characters, with letters and numbers.</div>
        <?= field_error($errors, 'password') ?>
      </div>
      <div class="<?= field_class($errors, 'department_id') ?>">
        <label for="department_id">Department</label>
        <select id="department_id" name="department_id"><?= select_options($departments, $v['department_id'], '(No department)') ?></select>
        <?= field_error($errors, 'department_id') ?>
      </div>
      <div class="<?= field_class($errors, 'role') ?>">
        <label for="role">Role <span class="req">*</span></label>
        <select id="role" name="role" <?= $isSelf ? 'disabled' : '' ?>><?= select_options(ROLES, $v['role']) ?></select>
        <?php if ($isSelf): ?><input type="hidden" name="role" value="<?= e($v['role']) ?>"><?php endif; ?>
        <?= field_error($errors, 'role') ?>
      </div>
      <div class="<?= field_class($errors, 'status') ?>">
        <label for="status">Account status</label>
        <select id="status" name="status" <?= $isSelf ? 'disabled' : '' ?>><?= select_options(['active' => 'Active', 'disabled' => 'Disabled'], $v['status']) ?></select>
        <?php if ($isSelf): ?><input type="hidden" name="status" value="active"><?php endif; ?>
        <?= field_error($errors, 'status') ?>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn" type="submit"><?= $editing ? 'Save changes' : 'Add employee' ?></button>
      <a class="btn btn-light" href="<?= e(url('employees.php')) ?>">Cancel</a>
    </div>
  </form>
</div>
<?php render_footer();
