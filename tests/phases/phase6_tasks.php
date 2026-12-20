<?php
section('PHASE 6 - task management workflow');
$id = fn($e) => (int)$pdo->query("SELECT id FROM users WHERE email='$e'")->fetchColumn();
$A = $id('admin@example.com'); $mona = $id('mona@example.com'); $mark = $id('mark@example.com'); $eric = $id('eric@example.com'); $ana = $id('ana@example.com'); $eve = $id('eve@example.com');
$adm = new Client($base); $adm->login('admin@example.com', 'Secret123');
$mgr = new Client($base); $mgr->login('mona@example.com', 'Pass1234x');
$mgr2 = new Client($base); $mgr2->login('mark@example.com', 'Pass1234x');
$emp = new Client($base); $emp->login('eric@example.com', 'Pass1234x');
$emp2 = new Client($base); $emp2->login('ana@example.com', 'Welcome123');
$eveC = new Client($base); $eveC->login('eve@example.com', 'Pass1234x');
$today = date('Y-m-d'); $d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . "$n day"));

// workflow step 2: admin creates projects
$pp = ['description' => 'x', 'start_date' => $d(-5), 'end_date' => $d(60), 'status' => 'active'];
$adm->postForm('project_form.php', $pp + ['name' => 'Website', 'manager_id' => $mona, 'members' => [$eric, $ana]]);
$adm->postForm('project_form.php', $pp + ['name' => 'Mobile', 'manager_id' => $mark, 'members' => [$ana, $eve]]);
$P1 = (int)$pdo->query("SELECT id FROM projects WHERE name='Website'")->fetchColumn();
$P2 = (int)$pdo->query("SELECT id FROM projects WHERE name='Mobile'")->fetchColumn();
check('(setup) admin created two projects with teams', $P1 > 0 && $P2 > 0);

// ---- access to the task form ----
$emp->get('task_form.php'); $a = $emp->status;
$anon = new Client($base); $anon->get('task_form.php');
check('employee cannot open the new-task form (403); anonymous goes to login', $a === 403 && str_contains($anon->path(), 'login.php'));
$mgr->get('task_form.php');
check('manager sees only own projects in the task form', $mgr->has('Website') && !$mgr->has('>Mobile<'));
$adm->get('task_form.php');
check('admin sees all projects in the task form', $adm->has('>Website<') && $adm->has('>Mobile<'));

// ---- validation ----
$tp = ['project_id' => $P1, 'title' => 'Design homepage', 'description' => 'Create <i>mockups</i>', 'assigned_to' => $eric, 'start_date' => $today, 'deadline' => $d(7), 'priority' => 'high'];
$mgr->postForm('task_form.php', array_merge($tp, ['title' => '']));
check('validation: title required', $mgr->has('Enter a task title'));
$mgr->postForm('task_form.php', array_merge($tp, ['start_date' => $d(-10), 'deadline' => $d(-3)]));
check('validation: deadline in the past rejected', $mgr->has('cannot be in the past'));
$mgr->postForm('task_form.php', array_merge($tp, ['start_date' => $d(5), 'deadline' => $d(2)]));
check('validation: deadline before start date rejected', $mgr->has('cannot be before the start date'));
$mgr->postForm('task_form.php', array_merge($tp, ['deadline' => 'soon']));
check('validation: invalid date rejected', $mgr->has('valid deadline'));
$mgr->postForm('task_form.php', array_merge($tp, ['assigned_to' => $eve]));
check('invalid assignment: employee who is not on the project', $mgr->has('active member of this project'));
$mgr->postForm('task_form.php', array_merge($tp, ['assigned_to' => $A]));
check('invalid assignment: administrator', $mgr->has('active member of this project'));
$mgr->postForm('task_form.php', array_merge($tp, ['assigned_to' => '']));
check('invalid assignment: nobody selected', $mgr->has('active member of this project'));
$mgr->postForm('task_form.php', array_merge($tp, ['project_id' => $P2, 'assigned_to' => $ana]));
check('manager cannot create a task in someone else\'s project', $mgr->has('Choose one of your projects'));
$mgr->postForm('task_form.php', array_merge($tp, ['priority' => 'urgent']));
check('validation: unknown priority rejected', $mgr->has('Choose a priority'));
check('nothing saved by the failed attempts', (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === 0);
$mgr->request('POST', 'task_form.php', $tp);
check('create task without CSRF token refused (419)', $mgr->status === 419);
$emp->postForm('dashboard.php', $tp, 'task_form.php');
check('employee cannot POST a new task (403)', $emp->status === 403 && (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === 0);

// ---- WORKFLOW 3-4: manager creates and assigns ----
$mgr->postForm('task_form.php', $tp);
check('manager creates a task and lands on its page', str_contains($mgr->path(), 'task_view.php') && $mgr->has('Design homepage') && $mgr->has('created and assigned to Eric'));
$T = (int)$pdo->query('SELECT id FROM tasks LIMIT 1')->fetchColumn();
$row = $pdo->query("SELECT * FROM tasks WHERE id=$T")->fetch();
check('task stored: pending, assigned to Eric, created by Mona', $row['status'] === 'pending' && (int)$row['assigned_to'] === $eric && (int)$row['created_by'] === $mona && $row['priority'] === 'high');
check('XSS: description is escaped on the task page', !$mgr->has('<i>mockups</i>') && $mgr->has('&lt;i&gt;mockups&lt;/i&gt;'));
check('creation recorded in the activity log', (int)$pdo->query("SELECT COUNT(*) FROM task_activity_logs WHERE task_id=$T AND action='created'")->fetchColumn() === 1);
check('assignee received a "new task" notification', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$eric AND task_id=$T AND type='task_assigned'")->fetchColumn() === 1);

// ---- visibility ----
$emp->get('tasks.php');
check('WORKFLOW 5: employee sees the assigned task in My Tasks', $emp->has('Design homepage'));
$emp2->get('tasks.php');
check('another employee does not see it', !$emp2->has('Design homepage'));
$emp2->get("task_view.php?id=$T"); $a = $emp2->status;
$mgr2->get("task_view.php?id=$T"); $b = $mgr2->status;
$eveC->get("task_view.php?id=$T"); $c = $eveC->status;
check('other employees and unrelated managers get 404 on the task page', $a === 404 && $b === 404 && $c === 404, "$a/$b/$c");
$emp2->postForm('tasks.php', ['task_id' => $T, 'action' => 'status', 'to' => 'in_progress'], 'task_action.php');
check('another employee cannot change the task by forging a POST', $emp2->status === 404 && $pdo->query("SELECT status FROM tasks WHERE id=$T")->fetchColumn() === 'pending');
$mgr2->postForm('tasks.php', ['task_id' => $T, 'action' => 'comment', 'comment' => 'hi'], 'task_action.php');
check('unrelated manager cannot comment on the task', $mgr2->status === 404);
$mgr2->get("task_form.php?id=$T"); $a = $mgr2->status;
$emp->get("task_form.php?id=$T"); $b = $emp->status;
check('unrelated manager (404) and assignee (403) cannot open the edit form', $a === 404 && $b === 403, "$a/$b");
$adm->get("task_view.php?id=$T");
check('admin can view every task', $adm->status === 200 && $adm->has('Design homepage'));

// ---- WORKFLOW 6-7: employee works ----
$emp->get("task_view.php?id=$T");
check('WORKFLOW 6: employee sees Start work and Put on hold, but no approve/edit controls', $emp->has('Start work') && $emp->has('Put on hold') && !$emp->has('Approve work') && !$emp->has('Edit Task'));
$status = fn() => $pdo->query("SELECT status FROM tasks WHERE id=$T")->fetchColumn();
$do = function (Client $c, string $to, string $note = '') use ($T) { $c->postForm("task_view.php?id=$T", ['task_id' => $T, 'action' => 'status', 'to' => $to, 'note' => $note], 'task_action.php'); return $c->body; };
$do($emp, 'completed');
check('employee cannot jump Pending -> Completed', $status() === 'pending' && $emp->has('not allowed'));
$do($emp, 'submitted');
check('employee cannot jump Pending -> Submitted', $status() === 'pending');
$do($emp, 'banana');
check('unknown status value rejected', $status() === 'pending' && $emp->has('Unknown status'));
$do($emp, 'in_progress');
check('WORKFLOW 6: employee sets In Progress', $status() === 'in_progress' && $emp->has('Status changed to In Progress'));
$do($emp, 'in_progress');
check('repeating the same change is rejected', $emp->has('already has that status'));
$do($emp, 'submitted', 'Homepage mockups finished.');
check('WORKFLOW 7: employee submits work for review', $status() === 'submitted' && $emp->has('Work submitted for review'));
$r = $pdo->query("SELECT submitted_at FROM tasks WHERE id=$T")->fetchColumn();
check('submission time and note recorded', $r !== null && (int)$pdo->query("SELECT COUNT(*) FROM task_comments WHERE task_id=$T AND kind='submission'")->fetchColumn() === 1);
$do($emp, 'submitted');
check('double submit is rejected (no duplicate)', (int)$pdo->query("SELECT COUNT(*) FROM task_activity_logs WHERE task_id=$T AND action='submitted'")->fetchColumn() === 1);
check('manager received a "work submitted" notification', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$mona AND task_id=$T AND type='task_submitted'")->fetchColumn() === 1);
$do($emp, 'completed', 'I approve myself');
check('employee cannot approve own work', $status() === 'submitted');
$do($emp, 'in_progress');
check('employee cannot pull a submitted task back to In Progress', $status() === 'submitted');
$emp->get("task_view.php?id=$T");
check('employee sees "waiting for review" and no action buttons', $emp->has('waiting for review') && !$emp->has('Start work'));

// ---- WORKFLOW 8-9: review ----
$mgr->get("task_view.php?id=$T");
check('WORKFLOW 8: manager sees Approve and Request corrections', $mgr->has('Approve work') && $mgr->has('Request corrections'));
$do($mgr, 'in_progress', '');
check('request corrections without feedback is refused', $status() === 'submitted' && $mgr->has('explain what needs to be corrected'));
$do($mgr, 'in_progress', 'Please make the logo bigger.');
check('WORKFLOW 9: manager requests corrections with feedback', $status() === 'in_progress' && $mgr->has('Corrections requested'));
check('employee is notified of corrections', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$eric AND task_id=$T AND type='task_corrections'")->fetchColumn() === 1);
$emp->get("task_view.php?id=$T");
check('employee can read the feedback', $emp->has('Please make the logo bigger.') && $emp->has('Manager feedback'));
$do($emp, 'submitted', 'Logo enlarged.');
check('employee resubmits after corrections', $status() === 'submitted');
$do($mgr, 'completed', 'Looks great.');
check('WORKFLOW 9: manager approves', $status() === 'completed' && $mgr->has('Work approved'));
$row = $pdo->query("SELECT completed_at, review_feedback FROM tasks WHERE id=$T")->fetch();
check('completion time and approval note stored', $row['completed_at'] !== null && $row['review_feedback'] === 'Looks great.');
check('employee is notified of approval', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id=$eric AND task_id=$T AND type='task_approved'")->fetchColumn() === 1);
$logActions = $pdo->query("SELECT action FROM task_activity_logs WHERE task_id=$T ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
check('activity log recorded the whole story in order', $logActions === ['created','status_changed','submitted','corrections_requested','submitted','approved'], implode(',', $logActions));

// ---- WORKFLOW 10: dashboards ----
function cardsOf(string $html): array { preg_match_all('/<div class="num">(\d+)<\/div>\s*<div class="lbl">([^<]+)<\/div>/', $html, $m, PREG_SET_ORDER); $o = []; foreach ($m as $x) $o[html_entity_decode($x[2])] = (int)$x[1]; return $o; }
$k = cardsOf($adm->get('dashboard.php'));
check('WORKFLOW 10: admin dashboard shows 1 task, 1 completed', $k['Total Tasks'] === 1 && $k['Completed Tasks'] === 1 && $k['Pending Tasks'] === 0);
$k = cardsOf($emp->get('dashboard.php'));
check('WORKFLOW 10: employee dashboard shows 1 completed', $k['My Tasks'] === 1 && $k['Completed'] === 1);
$k = cardsOf($mgr->get('dashboard.php'));
check('WORKFLOW 10: manager dashboard shows nothing awaiting review', $k['Awaiting My Review'] === 0 && $k['Completed Tasks'] === 1);
$mgr->get("project_view.php?id=$P1");
check('project progress is now 100 %', $mgr->has('100% complete'));

// ---- after completion ----
$do($emp, 'on_hold');
check('employee cannot change a completed task', $status() === 'completed');
$mgr->postForm("task_form.php?id=$T", array_merge($tp, ['id' => $T, 'title' => 'Renamed']));
check('completed task cannot be edited', $mgr->has('cannot be edited') && (string)$pdo->query("SELECT title FROM tasks WHERE id=$T")->fetchColumn() === 'Design homepage');
$do($mgr, 'in_progress', '');
check('reopen requires a reason', $status() === 'completed' && $mgr->has('reason for reopening'));
$do($mgr, 'in_progress', 'Client asked for another revision.');
check('manager can reopen with a reason; completed_at cleared', $status() === 'in_progress' && $pdo->query("SELECT completed_at FROM tasks WHERE id=$T")->fetchColumn() === null);

// ---- editing and reassignment ----
$mgr->get("task_form.php?id=$T");
check('edit form pre-filled; project is locked', $mgr->has('value="Design homepage"') && $mgr->has('The project cannot be changed'));
$mgr->postForm("task_form.php?id=$T", array_merge($tp, ['id' => $T, 'title' => 'Design homepage v2', 'priority' => 'low', 'deadline' => $d(14), 'assigned_to' => $eric]));
check('manager edits title, priority and deadline', (string)$pdo->query("SELECT CONCAT(title,'|',priority,'|',deadline) FROM tasks WHERE id=$T")->fetchColumn() === "Design homepage v2|low|" . $d(14));
check('each change is in the activity log', (int)$pdo->query("SELECT COUNT(*) FROM task_activity_logs WHERE task_id=$T AND action='updated'")->fetchColumn() === 3);
$mgr->postForm("task_form.php?id=$T", array_merge($tp, ['id' => $T, 'title' => 'Design homepage v2', 'priority' => 'low', 'deadline' => $d(14), 'assigned_to' => $ana]));
$row = $pdo->query("SELECT assigned_to,status FROM tasks WHERE id=$T")->fetch();
check('reassigned to Ana; In Progress task resets to Pending', (int)$row['assigned_to'] === $ana && $row['status'] === 'pending');
check('reassignment notifies both people and is logged', (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE task_id=$T AND type='task_reassigned'")->fetchColumn() === 2 && (int)$pdo->query("SELECT COUNT(*) FROM task_activity_logs WHERE task_id=$T AND action='reassigned'")->fetchColumn() === 1);
$emp->get("task_view.php?id=$T"); $a = $emp->status;
$emp2->get("task_view.php?id=$T"); $b = $emp2->status;
check('previous assignee loses access; new assignee gains it', $a === 404 && $b === 200, "$a/$b");
$mgr->postForm("task_form.php?id=$T", array_merge($tp, ['id' => $T, 'assigned_to' => $eve]));
check('cannot reassign to someone outside the project', $mgr->has('active member of this project') && (int)$pdo->query("SELECT assigned_to FROM tasks WHERE id=$T")->fetchColumn() === $ana);

// ---- comments ----
$emp2->postForm("task_view.php?id=$T", ['task_id' => $T, 'action' => 'comment', 'comment' => 'On it <script>alert(1)</script>'], 'task_action.php');
check('assignee can comment; XSS is escaped', $emp2->has('Comment added') && !$emp2->has('<script>alert(1)</script>') && $emp2->has('&lt;script&gt;'));
$emp2->postForm("task_view.php?id=$T", ['task_id' => $T, 'action' => 'comment', 'comment' => '   '], 'task_action.php');
check('empty comment rejected', $emp2->has('type a comment first'));
$emp2->request('POST', 'task_action.php', ['task_id' => $T, 'action' => 'comment', 'comment' => 'x']);
check('comment without CSRF token refused (419)', $emp2->status === 419);

// ---- a manager cannot review their own work ----
$pdo->exec("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES ($P1,'Mona own task',$mona,$mona,CURDATE(),CURDATE()+INTERVAL 3 DAY,'in_progress')");
$T2 = (int)$pdo->query("SELECT id FROM tasks WHERE title='Mona own task'")->fetchColumn();
$mgr->postForm("task_view.php?id=$T2", ['task_id' => $T2, 'action' => 'status', 'to' => 'submitted', 'note' => ''], 'task_action.php');
$mgr->postForm("task_view.php?id=$T2", ['task_id' => $T2, 'action' => 'status', 'to' => 'completed', 'note' => 'self'], 'task_action.php');
check('a manager cannot approve their own submitted work', $pdo->query("SELECT status FROM tasks WHERE id=$T2")->fetchColumn() === 'submitted' && $mgr->has('only be reviewed by your manager'));
$adm->postForm("task_view.php?id=$T2", ['task_id' => $T2, 'action' => 'status', 'to' => 'completed', 'note' => 'ok'], 'task_action.php');
check('the administrator can approve it', $pdo->query("SELECT status FROM tasks WHERE id=$T2")->fetchColumn() === 'completed');

// ---- exhaustive transition matrix (forged POSTs) ----
$allowedAssignee = ['pending' => ['in_progress','on_hold'], 'in_progress' => ['submitted','on_hold'], 'on_hold' => ['in_progress'], 'submitted' => [], 'completed' => []];
$allowedManager  = ['pending' => ['on_hold'], 'in_progress' => ['on_hold'], 'on_hold' => ['pending','in_progress'], 'submitted' => ['completed','in_progress'], 'completed' => ['in_progress']];
$bad = [];
$M = $T; // assigned to Ana; manager Mona
foreach (['pending','in_progress','submitted','completed','on_hold'] as $from) {
    foreach (['pending','in_progress','submitted','completed','on_hold'] as $to) {
        foreach (['assignee' => [$emp2, $allowedAssignee], 'manager' => [$mgr, $allowedManager], 'outsider' => [$emp, null], 'othermgr' => [$mgr2, null]] as $who => [$client, $table]) {
            $pdo->exec("UPDATE tasks SET status='$from' WHERE id=$M");
            $client->postForm('dashboard.php', ['task_id' => $M, 'action' => 'status', 'to' => $to, 'note' => 'matrix test'], 'task_action.php');
            $after = $pdo->query("SELECT status FROM tasks WHERE id=$M")->fetchColumn();
            $expectChange = $table !== null && in_array($to, $table[$from] ?? [], true);
            $expected = $expectChange ? $to : $from;
            if ($after !== $expected) $bad[] = "$who $from->$to got $after expected $expected";
        }
    }
}
check('transition matrix: 100 forged status changes behave exactly as the rules say', !$bad, implode('; ', array_slice($bad, 0, 5)));

// ---- overdue identification ----
$pdo->exec("DELETE FROM tasks WHERE id <> $T"); $pdo->exec("UPDATE tasks SET status='pending', deadline=CURDATE()+INTERVAL 20 DAY WHERE id=$T");
$ins = $pdo->prepare("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status,priority) VALUES (?,?,?,?,?,?,?,?)");
$ins->execute([$P1, 'Late pending', $eric, $mona, $d(-20), $d(-2), 'pending', 'high']);
$ins->execute([$P1, 'Late in progress', $eric, $mona, $d(-20), $d(-1), 'in_progress', 'medium']);
$ins->execute([$P1, 'Late but submitted', $eric, $mona, $d(-20), $d(-1), 'submitted', 'low']);
$ins->execute([$P1, 'Late but completed', $eric, $mona, $d(-20), $d(-1), 'completed', 'low']);
$ins->execute([$P1, 'Due today', $eric, $mona, $d(-20), $d(0), 'pending', 'low']);
$mgr->get('tasks.php?overdue=1');
check('overdue filter lists only truly overdue tasks', $mgr->has('Late pending') && $mgr->has('Late in progress') && !$mgr->has('Late but submitted') && !$mgr->has('Late but completed') && !$mgr->has('Due today'));
$mgr->get('tasks.php?q=Late+pending');
check('overdue tasks are highlighted in the list', $mgr->has('row-overdue') && $mgr->has('>Overdue<'));
$tid = (int)$pdo->query("SELECT id FROM tasks WHERE title='Late pending'")->fetchColumn();
$mgr->get("task_view.php?id=$tid");
check('overdue shown on the task page', $mgr->has('(overdue)'));
$mgr->get('tasks.php?q=Due+today');
check('a task due today is not overdue', !$mgr->has('row-overdue'));

// ---- search / filter / sort ----
$mgr->get('tasks.php?status=submitted'); $a = $mgr->has('Late but submitted') && !$mgr->has('Late pending');
$mgr->get('tasks.php?priority=high'); $b = $mgr->has('Late pending') && !$mgr->has('Late in progress');
$mgr->get("tasks.php?project=$P1&q=progress"); $c = $mgr->has('Late in progress') && !$mgr->has('Late pending');
$mgr->get("tasks.php?assignee=$eric"); $e1 = $mgr->has('Late pending');
$mgr->get("tasks.php?assignee=$ana"); $e2 = !$mgr->has('Late pending');
$mgr->get('tasks.php?from=' . $d(-1) . '&to=' . $d(0)); $f = $mgr->has('Due today') && $mgr->has('Late in progress') && !$mgr->has('Late pending');
check('filters: status, priority, project+search, assignee, date range all work', $a && $b && $c && $e1 && $e2 && $f, json_encode([$a,$b,$c,$e1,$e2,$f]));
$mgr->get('tasks.php?sort=priority');
check('sort by priority puts High first', strpos($mgr->body, 'Late pending') < strpos($mgr->body, 'Late in progress'));
$mgr->get("tasks.php?q=" . urlencode("' OR 1=1 -- ") . "&status=" . urlencode("x' OR '1'='1") . "&sort=" . urlencode("title; DROP TABLE tasks"));
check('SQL-injection strings in filters are harmless', $mgr->status === 200 && (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === 6);
$emp->get("tasks.php?assignee=$ana");
check('employee cannot widen their view with the assignee filter', !$emp->has('Late pending') === false && !$emp->has('Design homepage v2'));
$emp->get('tasks.php');
check('employee list is limited to own tasks and has no assignee column', $emp->has('Late pending') && !$emp->has('Design homepage v2') && !$emp->has('Assigned to'));
$adm->get('tasks.php');
check('admin list shows tasks of everybody', $adm->has('Late pending') && $adm->has('Design homepage v2'));
$adm->get('tasks.php?q=zzzzzz');
check('no-result search has a friendly empty state', $adm->has('No tasks match'));

// ---- admin creates a task anywhere ----
$adm->postForm('task_form.php', ['project_id' => $P2, 'title' => 'Admin task', 'description' => '', 'assigned_to' => $eve, 'start_date' => $today, 'deadline' => $d(3), 'priority' => 'medium']);
check('admin can create a task in any project', $adm->has('created and assigned to Eve') && (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE title='Admin task'")->fetchColumn() === 1);
$ids = $pdo->query('SELECT id FROM tasks')->fetchAll(PDO::FETCH_COLUMN);
$mgr2->get('tasks.php');
check('manager of project 2 sees the admin-created task but not project 1 tasks', $mgr2->has('Admin task') && !$mgr2->has('Late pending'));
$pdo->exec('DELETE FROM notifications');
