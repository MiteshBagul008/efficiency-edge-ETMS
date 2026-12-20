<?php
section('PHASE 5 - project management');
$h = password_hash('Pass1234x', PASSWORD_DEFAULT);
$pdo->exec("INSERT INTO users (full_name,email,password_hash,role) VALUES ('Mark Manager','mark@example.com','$h','manager')");
$pdo->exec("INSERT INTO users (full_name,email,password_hash,role,status) VALUES ('Dan Disabled','dan@example.com','$h','employee','disabled')");
$id = fn($e) => (int)$pdo->query("SELECT id FROM users WHERE email='$e'")->fetchColumn();
$A = $id('admin@example.com'); $mona = $id('mona@example.com'); $mark = $id('mark@example.com'); $eric = $id('eric@example.com'); $ana = $id('ana@example.com'); $dan = $id('dan@example.com');
$pdo->exec("UPDATE users SET password_hash='$h' WHERE email='eric@example.com'");
$adm = new Client($base); $adm->login('admin@example.com', 'Secret123');
$mgr = new Client($base); $mgr->login('mona@example.com', 'Pass1234x');
$mgr2 = new Client($base); $mgr2->login('mark@example.com', 'Pass1234x');
$emp = new Client($base); $emp->login('eric@example.com', 'Pass1234x');
$anon = new Client($base);

// ---- permissions ----
$emp->get('project_form.php'); $a = $emp->status;
$mgr->get('project_form.php'); $b = $mgr->status;
$adm->get('project_form.php'); $c = $adm->status;
check('create-project page: employee 403, manager 403, admin 200', $a === 403 && $b === 403 && $c === 200, "$a/$b/$c");
$anon->get('projects.php');
check('projects list requires login', str_contains($anon->path(), 'login.php'));

// ---- validation ----
$base_post = ['name' => 'Website Redesign', 'description' => 'New site', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+30 day')), 'manager_id' => $mona, 'status' => 'active'];
$adm->postForm('project_form.php', array_merge($base_post, ['name' => '', 'start_date' => 'garbage', 'end_date' => '']));
check('validation: missing name and invalid dates', $adm->has('Enter a project name') && $adm->has('valid start date') && $adm->has('valid end date'));
$adm->postForm('project_form.php', array_merge($base_post, ['start_date' => '2026-05-10', 'end_date' => '2026-05-01']));
check('validation: end date before start date', $adm->has('end date cannot be before'));
$adm->postForm('project_form.php', array_merge($base_post, ['manager_id' => $eric]));
check('invalid assignment: an employee cannot be project manager', $adm->has('Manager role'));
$adm->postForm('project_form.php', array_merge($base_post, ['manager_id' => $A]));
check('invalid assignment: an administrator cannot be project manager', $adm->has('Manager role'));
$adm->postForm('project_form.php', array_merge($base_post, ['members' => [$dan]]));
check('invalid assignment: a disabled user cannot join a team', $adm->has('active managers and employees'));
$adm->postForm('project_form.php', array_merge($base_post, ['members' => [$A]]));
check('invalid assignment: an administrator cannot join a team', $adm->has('active managers and employees'));
$adm->postForm('project_form.php', array_merge($base_post, ['members' => ['abc']]));
check('invalid member value rejected', $adm->has('Invalid team member'));
$adm->postForm('project_form.php', array_merge($base_post, ['status' => 'bogus']));
check('invalid status rejected', $adm->has('Choose a status'));
check('nothing saved by failed validation', (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn() === 0);
$adm->request('POST', 'project_form.php', $base_post);
check('create without CSRF token refused (419)', $adm->status === 419);

// ---- create ----
$adm->postForm('project_form.php', array_merge($base_post, ['name' => 'Website <b>Redesign</b>', 'members' => [$eric, $ana]]));
check('valid project is created and opens its detail page', str_contains($adm->path(), 'project_view.php') && $adm->has('created'));
$pid = (int)$pdo->query('SELECT id FROM projects LIMIT 1')->fetchColumn();
$mem = $pdo->query("SELECT user_id FROM project_members WHERE project_id=$pid ORDER BY user_id")->fetchAll(PDO::FETCH_COLUMN);
sort($mem);
$exp = [$mona, $eric, $ana]; sort($exp);
check('team saved and manager automatically added', array_map('intval', $mem) === $exp, json_encode($mem));
check('XSS: project name is escaped', !$adm->has('<b>Redesign</b>') && $adm->has('&lt;b&gt;Redesign&lt;/b&gt;'));
check('detail page shows manager, dates and team', $adm->has('Mona Manager') && $adm->has('Team (3)'));
check('empty progress state when project has no tasks', $adm->has('No tasks yet') && $adm->has('Progress'));

// second project owned by Mark
$adm->postForm('project_form.php', array_merge($base_post, ['name' => 'Mobile App', 'manager_id' => $mark, 'status' => 'planning', 'description' => 'Android']));
$pid2 = (int)$pdo->query("SELECT id FROM projects WHERE name='Mobile App'")->fetchColumn();

// ---- visibility ----
$mgr->get('projects.php');
check('manager sees only the project they manage', $mgr->has('Website') && !$mgr->has('Mobile App'));
$emp->get('projects.php');
check('employee sees only projects where they are a member', $emp->has('Website') && !$emp->has('Mobile App'));
$emp->get("project_view.php?id=$pid2");
check('employee cannot open a project they are not in (404)', $emp->status === 404);
$mgr->get("project_view.php?id=$pid2");
check('manager cannot open another manager\'s project (404)', $mgr->status === 404);
$emp->get("project_view.php?id=$pid");
check('member can open the project', $emp->status === 200 && !$emp->has('Edit Project') && !$emp->has('Add Task'));
$emp->get("project_form.php?id=$pid"); $a = $emp->status;
$mgr2->get("project_form.php?id=$pid"); $b = $mgr2->status;
check('edit: employee 403, unrelated manager 404', $a === 403 && $b === 404, "$a/$b");
$eve = new Client($base); $pdo->exec("INSERT INTO users (full_name,email,password_hash,role) VALUES ('Eve NoProject','eve@example.com','$h','employee')");
$eve->login('eve@example.com', 'Pass1234x'); $eve->get('projects.php');
check('employee without projects sees an empty state', $eve->has('No projects yet'));

// ---- search & filters ----
$adm->get('projects.php?q=mobile');
check('search by name', $adm->has('Mobile App') && !$adm->has('Website'));
$adm->get('projects.php?status=planning');
check('filter by status', $adm->has('Mobile App') && !$adm->has('Website'));
$adm->get("projects.php?manager=$mona");
check('filter by manager', $adm->has('Website') && !$adm->has('Mobile App'));
$adm->get('projects.php?q=zzzz');
check('no-result search shows a helpful empty state', $adm->has('No projects match'));

// ---- edit ----
$mgr->get("project_form.php?id=$pid");
check('manager can open the edit page of their own project', $mgr->status === 200 && $mgr->has('Only an administrator can change the project manager'));
$mgr->postForm("project_form.php?id=$pid", array_merge($base_post, ['id' => $pid, 'name' => 'Website Redesign v2', 'manager_id' => $mark, 'members' => [$eric, $ana, $mona]]));
$row = $pdo->query("SELECT name, manager_id FROM projects WHERE id=$pid")->fetch();
check('manager edits details but a forged manager_id is ignored', $row['name'] === 'Website Redesign v2' && (int)$row['manager_id'] === $mona);

// progress with real task rows: 4 tasks, 1 completed => 25 %
$ins = $pdo->prepare("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES (?,?,?,?,CURDATE(),CURDATE()+INTERVAL 5 DAY,?)");
foreach ([['T1',$eric,'completed'],['T2',$eric,'pending'],['T3',$ana,'in_progress'],['T4',$ana,'on_hold']] as $t) $ins->execute([$pid, $t[0], $t[1], $mona, $t[2]]);
$adm->get("project_view.php?id=$pid");
check('progress 1 of 4 tasks = 25 %', $adm->has('25% complete') && $adm->has('1 of 4 tasks completed'));
$adm->get('projects.php?q=Redesign');
check('list shows 25 % and 1/4', $adm->has('25%') && $adm->has('(1/4)'));
$pdo->exec("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES ($pid,'T5',$eric,$mona,CURDATE(),CURDATE()+INTERVAL 5 DAY,'completed'),($pid,'T6',$eric,$mona,CURDATE(),CURDATE()+INTERVAL 5 DAY,'completed')");
$adm->get("project_view.php?id=$pid");
check('progress 3 of 6 tasks = 50 %', $adm->has('50% complete'));
$pdo->exec("DELETE FROM tasks WHERE title IN ('T5','T6','T4')");
$adm->get("project_view.php?id=$pid");
check('progress 1 of 3 tasks rounds to 33 %', $adm->has('33% complete'));
$emp->get("project_view.php?id=$pid");
check('employee sees only their own tasks in the project list', $emp->has('>T1<') && $emp->has('>T2<') && !$emp->has('>T3<'));

// ---- member removal and completion rules ----
$adm->postForm("project_form.php?id=$pid", array_merge($base_post, ['id' => $pid, 'name' => 'Website Redesign v2', 'members' => [$eric]]));
check('cannot remove a member who has unfinished tasks', $adm->has('Cannot remove: still has unfinished tasks'));
check('member list unchanged after the blocked removal', (int)$pdo->query("SELECT COUNT(*) FROM project_members WHERE project_id=$pid AND user_id=$ana")->fetchColumn() === 1);
$adm->postForm("project_form.php?id=$pid", array_merge($base_post, ['id' => $pid, 'status' => 'completed', 'members' => [$eric, $ana]]));
check('cannot mark a project Completed while tasks are unfinished', $adm->has('unfinished task'));
$pdo->exec("UPDATE tasks SET status='completed' WHERE project_id=$pid");
$adm->postForm("project_form.php?id=$pid", array_merge($base_post, ['id' => $pid, 'name' => 'Website Redesign v2', 'status' => 'completed', 'members' => [$eric]]));
check('with all tasks completed the project can be completed and a member removed',
      $pdo->query("SELECT status FROM projects WHERE id=$pid")->fetchColumn() === 'completed' && (int)$pdo->query("SELECT COUNT(*) FROM project_members WHERE project_id=$pid AND user_id=$ana")->fetchColumn() === 0);

// ---- change manager (admin) ----
$adm->postForm("project_form.php?id=$pid2", array_merge($base_post, ['id' => $pid2, 'name' => 'Mobile App', 'manager_id' => $mona, 'status' => 'planning']));
check('admin can reassign the manager; new manager becomes a member',
      (int)$pdo->query("SELECT manager_id FROM projects WHERE id=$pid2")->fetchColumn() === $mona && (int)$pdo->query("SELECT COUNT(*) FROM project_members WHERE project_id=$pid2 AND user_id=$mona")->fetchColumn() === 1);
$mgr2->get("project_view.php?id=$pid2");
check('previous manager (removed from team) loses access to the project (404)', $mgr2->status === 404);

// ---- dashboards untouched ----
$adm->get('dashboard.php');
check('dashboard still works after project changes', $adm->status === 200 && $adm->has('Total Projects'));
$adm->get('employees.php');
check('employee management still works', $adm->status === 200 && $adm->has('Eric'));

$pdo->exec('DELETE FROM tasks'); $pdo->exec('DELETE FROM projects');
