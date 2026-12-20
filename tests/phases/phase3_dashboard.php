<?php
section('PHASE 3 - dashboard');
function cards(string $html): array {
    preg_match_all('/<div class="num">(\d+)<\/div>\s*<div class="lbl">([^<]+)<\/div>/', $html, $m, PREG_SET_ORDER);
    $out = []; foreach ($m as $x) $out[html_entity_decode($x[2])] = (int)$x[1]; return $out;
}
$a = new Client($base);
$a->login('admin@example.com', 'Secret123');
$a->get('dashboard.php');
$k = cards($a->body);
check('admin sees the six required cards', array_keys($k) === ['Total Employees','Total Projects','Total Tasks','Pending Tasks','Completed Tasks','Overdue Tasks'], implode(',', array_keys($k)));
check('empty database shows zeros', array_sum($k) === 0);
check('empty states are shown', $a->has('No overdue tasks') && $a->has('No tasks yet'));
check('sidebar + top bar present', $a->has('class="sidebar"') && $a->has('class="topbar"'));

// Insert known data directly in the DB, then verify the dashboard numbers against it
$h = password_hash('Pass1234x', PASSWORD_DEFAULT);
$pdo->exec("INSERT INTO users (full_name,email,password_hash,role,status) VALUES
  ('Mona Manager','mona@example.com','$h','manager','active'),
  ('Eric Employee','eric@example.com','$h','employee','active'),
  ('Ella Employee','ella@example.com','$h','employee','active'),
  ('Dan Disabled','dan@example.com','$h','employee','disabled')");
$uid = fn($e) => (int)$pdo->query("SELECT id FROM users WHERE email='$e'")->fetchColumn();
$adminId = $uid('admin@example.com'); $mona = $uid('mona@example.com'); $eric = $uid('eric@example.com'); $ella = $uid('ella@example.com');
$pdo->exec("INSERT INTO projects (name,start_date,end_date,manager_id,status,created_by) VALUES
  ('Alpha', CURDATE() - INTERVAL 30 DAY, CURDATE() + INTERVAL 30 DAY, $mona, 'active', $adminId),
  ('Beta',  CURDATE(), CURDATE() + INTERVAL 60 DAY, $mona, 'planning', $adminId)");
$alpha = (int)$pdo->query("SELECT id FROM projects WHERE name='Alpha'")->fetchColumn();
$ins = $pdo->prepare("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status,priority) VALUES (?,?,?,?,?,?,?,?)");
$d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . "$n day"));
$rows = [
  ['T1 pending future',  $eric, $d(-2), $d(5),  'pending'],
  ['T2 pending overdue', $eric, $d(-10), $d(-3), 'pending'],
  ['T3 in progress overdue', $ella, $d(-10), $d(-1), 'in_progress'],
  ['T4 completed old',   $eric, $d(-20), $d(-5), 'completed'],
  ['T5 completed',       $ella, $d(-5), $d(3),  'completed'],
  ['T6 submitted late',  $ella, $d(-9), $d(-2), 'submitted'],
  ['T7 on hold',         $eric, $d(-1), $d(10), 'on_hold'],
  ['T8 due today',       $eric, $d(-1), $d(0),  'pending'],
];
foreach ($rows as $r) $ins->execute([$alpha, $r[0], $r[1], $mona, $r[2], $r[3], $r[4], 'medium']);
// Expected, computed independently in PHP:
//  total 8; pending 3 (T1,T2,T8); completed 2; overdue = past deadline & not completed/submitted -> T2,T3 = 2
$a->get('dashboard.php'); $k = cards($a->body);
check('Total Employees = 3 active managers/employees (disabled excluded)', $k['Total Employees'] === 3, json_encode($k));
check('Total Projects = 2', $k['Total Projects'] === 2);
check('Total Tasks = 8', $k['Total Tasks'] === 8);
check('Pending Tasks = 3', $k['Pending Tasks'] === 3);
check('Completed Tasks = 2', $k['Completed Tasks'] === 2);
check('Overdue Tasks = 2 (submitted/completed excluded)', $k['Overdue Tasks'] === 2, (string)$k['Overdue Tasks']);
check('overdue list shows an overdue task', $a->has('T2 pending overdue') && $a->has('T3 in progress overdue'));

$m = new Client($base); $m->login('mona@example.com', 'Pass1234x'); $m->get('dashboard.php'); $k = cards($m->body);
check('manager dashboard counts only own scope (8 tasks, 1 awaiting review)', $k['Total Tasks'] === 8 && $k['Awaiting My Review'] === 1 && $k['My Projects'] === 2, json_encode($k));
$e = new Client($base); $e->login('eric@example.com', 'Pass1234x'); $e->get('dashboard.php'); $k = cards($e->body);
check('employee dashboard counts only own tasks (Eric: 5 total, 3 pending, 0 in progress, 1 completed, 1 overdue)',
      $k['My Tasks'] === 5 && $k['Pending'] === 3 && $k['In Progress'] === 0 && $k['Completed'] === 1 && $k['Overdue'] === 1, json_encode($k));
check('employee does not see other employees\' tasks', !$e->has('T3 in progress overdue'));
check('viewport meta present for mobile', $a->has('name="viewport"'));
// cleanup so later phases start empty
$pdo->exec('DELETE FROM tasks'); $pdo->exec('DELETE FROM projects'); $pdo->exec("DELETE FROM users WHERE email IN ('mona@example.com','eric@example.com','ella@example.com','dan@example.com')");
