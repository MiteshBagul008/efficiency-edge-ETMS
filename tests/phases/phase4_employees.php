<?php
section('PHASE 4 - employee + department management, role-based access');
$h = password_hash('Pass1234x', PASSWORD_DEFAULT);
$pdo->exec("INSERT INTO users (full_name,email,password_hash,role) VALUES ('Mona Manager','mona@example.com','$h','manager'),('Eric Employee','eric@example.com','$h','employee')");

$adm = new Client($base); $adm->login('admin@example.com', 'Secret123');
$mgr = new Client($base); $mgr->login('mona@example.com', 'Pass1234x');
$emp = new Client($base); $emp->login('eric@example.com', 'Pass1234x');
$anon = new Client($base);

// ---- authorization ----
foreach (['employees.php', 'employee_form.php', 'departments.php'] as $page) {
    $emp->get($page); $r1 = $emp->status;
    $mgr->get($page); $r2 = $mgr->status;
    $anon->get($page);
    check("$page: employee gets 403, manager gets 403, anonymous goes to login", $r1 === 403 && $r2 === 403 && str_contains($anon->path(), 'login.php'), "$r1/$r2/" . $anon->path());
}
$emp->postForm('dashboard.php', ['id' => 1, 'to' => 'disabled'], 'employee_status.php');
check('employee cannot POST to employee_status.php (403)', $emp->status === 403);
check('employee menu does not show admin links', !str_contains($emp->get('dashboard.php'), 'employees.php'));
check('admin menu shows Employees link', str_contains($adm->get('dashboard.php'), 'employees.php'));

// ---- add employee ----
$adm->get('employee_form.php');
check('add-employee form opens', $adm->status === 200 && $adm->has('Add Employee'));
$sales = (int)$pdo->query("SELECT id FROM departments WHERE name='Design'")->fetchColumn();
$adm->postForm('employee_form.php', ['full_name' => '', 'email' => 'bad', 'password' => '123', 'department_id' => '9999', 'role' => 'employee', 'status' => 'active']);
check('validation: empty name, bad email, weak password, bad department', $adm->has('Enter the full name') && $adm->has('valid email') && $adm->has('at least 8 characters') && $adm->has('Choose a department'));
check('nothing saved on validation failure', (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() === 3);
$adm->postForm('employee_form.php', ['full_name' => 'Ana <script>alert(1)</script>', 'email' => 'Ana@Example.com', 'password' => 'Welcome123', 'department_id' => $sales, 'role' => 'employee', 'status' => 'active']);
check('valid employee is added and success message shown', str_contains($adm->path(), 'employees.php') && $adm->has('was added'));
$ana = $pdo->query("SELECT * FROM users WHERE email='ana@example.com'")->fetch();
check('email stored in lower case, role/department saved', $ana && (int)$ana['department_id'] === $sales && $ana['role'] === 'employee');
check('password is hashed with bcrypt', $ana && password_verify('Welcome123', $ana['password_hash']) && $ana['password_hash'] !== 'Welcome123');
check('XSS: employee name is escaped in the list', !$adm->has('<script>alert(1)</script>') && $adm->has('&lt;script&gt;alert(1)&lt;/script&gt;'));
$adm->postForm('employee_form.php', ['full_name' => 'Ana Two', 'email' => 'ANA@example.com', 'password' => 'Welcome123', 'role' => 'employee', 'status' => 'active']);
check('duplicate email (any capitalisation) is rejected', $adm->has('already uses this email') && (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email LIKE 'ana@%'")->fetchColumn() === 1);
$newEmp = new Client($base); $newEmp->login('ana@example.com', 'Welcome123');
check('new employee can log in with the password the admin set', str_contains($newEmp->path(), 'dashboard.php'));

// ---- list, search, filters ----
$adm->get('employees.php');
check('list shows all four accounts + admin', $adm->has('Mona Manager') && $adm->has('Eric Employee') && $adm->has('Test Admin'));
$adm->get('employees.php?q=mona');
check('search by name', $adm->has('Mona Manager') && !$adm->has('Eric Employee'));
$adm->get('employees.php?q=eric@exam');
check('search by email', $adm->has('Eric Employee') && !$adm->has('Mona Manager'));
$adm->get('employees.php?q=%25');
check('search wildcard % is treated literally (no matches)', $adm->has('No employees match'));
$adm->get("employees.php?department=$sales");
check('filter by department', $adm->has('Ana') && !$adm->has('Eric Employee'));
$adm->get('employees.php?role=manager');
check('filter by role', $adm->has('Mona Manager') && !$adm->has('Eric Employee'));
$adm->get("employees.php?q=%27%20OR%201%3D1%20--%20");
check('SQL-injection string in search returns no rows and no error', $adm->status === 200 && $adm->has('No employees match'));

// ---- edit ----
$ericId = (int)$pdo->query("SELECT id FROM users WHERE email='eric@example.com'")->fetchColumn();
$adm->get("employee_form.php?id=$ericId");
check('edit form is pre-filled', $adm->has('value="Eric Employee"') && $adm->has('Edit Employee'));
$adm->postForm("employee_form.php?id=$ericId", ['id' => $ericId, 'full_name' => 'Eric Edited', 'email' => 'eric@example.com', 'password' => '', 'department_id' => $sales, 'role' => 'employee', 'status' => 'active']);
check('edit saves new name and department', $adm->has('Employee details updated') && (string)$pdo->query("SELECT full_name FROM users WHERE id=$ericId")->fetchColumn() === 'Eric Edited');
check('edit without password keeps the old password', password_verify('Pass1234x', $pdo->query("SELECT password_hash FROM users WHERE id=$ericId")->fetchColumn()));
$adm->postForm("employee_form.php?id=$ericId", ['id' => $ericId, 'full_name' => 'Eric Edited', 'email' => 'mona@example.com', 'role' => 'employee', 'status' => 'active']);
check('edit cannot take another account\'s email', $adm->has('already uses this email'));
$adm->postForm("employee_form.php?id=$ericId", ['id' => $ericId, 'full_name' => 'Eric Edited', 'email' => 'eric@example.com', 'password' => 'NewPass456', 'role' => 'employee', 'status' => 'active']);
$t = new Client($base); $t->login('eric@example.com', 'Pass1234x'); $oldOk = str_contains($t->path(), 'dashboard.php');
$t2 = new Client($base); $t2->login('eric@example.com', 'NewPass456'); $newOk = str_contains($t2->path(), 'dashboard.php');
check('admin password reset: old password stops working, new one works', !$oldOk && $newOk);
$pdo->exec('DELETE FROM login_attempts');

// ---- disable / reactivate ----
$adm->get('employees.php');
check('disable button asks for confirmation (data-confirm)', $adm->has('data-confirm="Disable Eric Edited?'));
$pdo->exec("INSERT INTO projects (name,start_date,end_date,manager_id,status,created_by) VALUES ('P',CURDATE(),CURDATE()+INTERVAL 5 DAY,(SELECT id FROM users WHERE email='mona@example.com'),'active',(SELECT id FROM users WHERE email='admin@example.com'))");
$pid = (int)$pdo->query('SELECT id FROM projects LIMIT 1')->fetchColumn();
$mid = (int)$pdo->query("SELECT id FROM users WHERE email='mona@example.com'")->fetchColumn();
$pdo->exec("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES ($pid,'History task',$ericId,$mid,CURDATE(),CURDATE()+INTERVAL 3 DAY,'in_progress')");
$tid = (int)$pdo->query('SELECT id FROM tasks LIMIT 1')->fetchColumn();
$pdo->exec("INSERT INTO task_activity_logs (task_id,user_id,action,details) VALUES ($tid,$ericId,'created','history log')");
$pdo->exec("INSERT INTO task_comments (task_id,user_id,comment) VALUES ($tid,$ericId,'history comment')");
$emp2 = new Client($base); $emp2->login('eric@example.com', 'NewPass456'); $emp2->get('dashboard.php');
check('(setup) Eric has an active session', str_contains($emp2->path(), 'dashboard.php'));

$adm->postForm('employees.php', ['id' => $ericId, 'to' => 'disabled', 'return' => ''], 'employee_status.php');
check('disable succeeds with a message', $adm->has('has been disabled') && $pdo->query("SELECT status FROM users WHERE id=$ericId")->fetchColumn() === 'disabled');
check('historical task, log and comment are untouched', (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE assigned_to=$ericId")->fetchColumn() === 1
      && (int)$pdo->query("SELECT COUNT(*) FROM task_activity_logs WHERE user_id=$ericId")->fetchColumn() === 1
      && (int)$pdo->query("SELECT COUNT(*) FROM task_comments WHERE user_id=$ericId")->fetchColumn() === 1);
$emp2->get('dashboard.php');
check('already-logged-in disabled user is kicked out on next request', str_contains($emp2->path(), 'login.php'));
$d = new Client($base); $d->login('eric@example.com', 'NewPass456');
check('disabled user cannot log in (clear message)', $d->has('account has been disabled') && str_contains($d->path(), 'login.php'));
$adm->postForm('employees.php', ['id' => $ericId, 'to' => 'active', 'return' => ''], 'employee_status.php');
$d2 = new Client($base); $d2->login('eric@example.com', 'NewPass456');
check('reactivated user can log in again', $adm->has('reactivated') && str_contains($d2->path(), 'dashboard.php'));
$adminId = (int)$pdo->query("SELECT id FROM users WHERE email='admin@example.com'")->fetchColumn();
$adm->postForm('employees.php', ['id' => $adminId, 'to' => 'disabled', 'return' => ''], 'employee_status.php');
check('admin cannot disable their own account', $adm->has('cannot disable your own') && $pdo->query("SELECT status FROM users WHERE id=$adminId")->fetchColumn() === 'active');
$adm->postForm("employee_form.php?id=$adminId", ['id' => $adminId, 'full_name' => 'Test Admin', 'email' => 'admin@example.com', 'role' => 'employee', 'status' => 'disabled']);
check('admin cannot demote/disable self via the edit form', $pdo->query("SELECT role FROM users WHERE id=$adminId")->fetchColumn() === 'admin');
$adm->request('POST', 'employee_status.php', ['id' => $ericId, 'to' => 'disabled']);
check('status change without CSRF token is refused (419)', $adm->status === 419 && $pdo->query("SELECT status FROM users WHERE id=$ericId")->fetchColumn() === 'active');
$adm->postForm("employee_form.php?id=$mid", ['id' => $mid, 'full_name' => 'Mona Manager', 'email' => 'mona@example.com', 'role' => 'employee', 'status' => 'active']);
check('manager who manages a project cannot be changed to employee', $adm->has('manages projects') && $pdo->query("SELECT role FROM users WHERE id=$mid")->fetchColumn() === 'manager');

// ---- pagination ----
$ins = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role) VALUES (?,?,?, 'employee')");
for ($i = 1; $i <= 20; $i++) $ins->execute([sprintf('Bulk User %02d', $i), "bulk$i@example.com", $h]);
$adm->get('employees.php?q=Bulk');
check('pagination: 20 matches show 15 on page 1 with a Next link', $adm->has('Bulk User 01') && !$adm->has('Bulk User 20') && $adm->has('Next'));
$adm->get('employees.php?q=Bulk&page=2');
check('pagination: page 2 shows the rest', $adm->has('Bulk User 20') && !$adm->has('Bulk User 01'));
$adm->get('employees.php?page=9999');
check('out-of-range page number is handled', $adm->status === 200);
$pdo->exec("DELETE FROM users WHERE email LIKE 'bulk%@example.com'");

// ---- departments ----
$adm->get('departments.php');
check('departments page lists the defaults', $adm->has('Development') && $adm->has('Management'));
$adm->postForm('departments.php', ['action' => 'add', 'name' => 'Operations']);
check('add department', $adm->has('Operations') && $adm->has('added'));
$adm->postForm('departments.php', ['action' => 'add', 'name' => 'operations']);
check('duplicate department name rejected', $adm->has('already exists'));
$adm->postForm('departments.php', ['action' => 'add', 'name' => '']);
check('empty department name rejected', $adm->has('Enter a department name'));
$opsId = (int)$pdo->query("SELECT id FROM departments WHERE name='Operations'")->fetchColumn();
$adm->postForm('departments.php', ['action' => 'rename', 'id' => $opsId, 'name' => 'Operations Team']);
check('rename department', $adm->has('Operations Team'));
$adm->postForm('departments.php', ['action' => 'delete', 'id' => $sales]);
check('department with employees cannot be deleted', $adm->has('still has employees') && (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE id=$sales")->fetchColumn() === 1);
$adm->postForm('departments.php', ['action' => 'delete', 'id' => $opsId]);
check('empty department can be deleted', (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE id=$opsId")->fetchColumn() === 0);
check('responsive: table is wrapped for horizontal scroll on phones', str_contains($adm->get('employees.php'), 'table-wrap'));

// leave Mona/Eric/Ana in place for later phases; remove history rows created above
$pdo->exec('DELETE FROM tasks'); $pdo->exec('DELETE FROM projects'); $pdo->exec('DELETE FROM login_attempts');
