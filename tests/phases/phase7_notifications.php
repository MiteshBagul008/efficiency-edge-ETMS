<?php
section('PHASE 7 - notifications and reviews');
$id = fn($e) => (int)$pdo->query("SELECT id FROM users WHERE email='$e'")->fetchColumn();
$A = $id('admin@example.com'); $mona = $id('mona@example.com'); $mark = $id('mark@example.com'); $eric = $id('eric@example.com'); $ana = $id('ana@example.com'); $eve = $id('eve@example.com');
$P1 = (int)$pdo->query("SELECT id FROM projects WHERE name='Website'")->fetchColumn();
$today = date('Y-m-d'); $d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . "$n day"));
$ericC = new Client($base); $ericC->login('eric@example.com', 'Pass1234x');
$anaC = new Client($base); $anaC->login('ana@example.com', 'Welcome123');
$monaC = new Client($base); $monaC->login('mona@example.com', 'Pass1234x');
$anon = new Client($base);

// Fresh, known data: remove earlier tasks so only our fixtures create reminders
$pdo->exec('DELETE FROM notifications'); $pdo->exec('DELETE FROM tasks');
$mk = function (string $title, string $deadline, string $status, int $who = 0) use ($pdo, $P1, $eric, $mona): int {
    $who = $who ?: $eric;
    $pdo->prepare('INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES (?,?,?,?,?,?,?)')
        ->execute([$P1, $title, $who, $mona, date('Y-m-d', strtotime('-30 day')), $deadline, $status]);
    return (int)$pdo->lastInsertId();
};
$tSoon = $mk('Soon task', $d(1), 'pending'); $tToday = $mk('Today task', $today, 'in_progress'); $tFar = $mk('Far task', $d(10), 'pending');
$tOver = $mk('Over task <b>x</b>', $d(-2), 'in_progress'); $tOverSub = $mk('Over submitted', $d(-2), 'submitted'); $tDone = $mk('Over done', $d(-2), 'completed');
$tBorder = $mk('Border task', $d(3), 'pending');   // 3 days ahead: outside the 2-day window

$cli = function () use ($root, $host, $port, $user, $pass, $testDb): string {
    $cmd = 'EE_DB_HOST=' . escapeshellarg($host) . ' EE_DB_PORT=' . escapeshellarg($port) . ' EE_DB_USER=' . escapeshellarg($user)
         . ' EE_DB_PASS=' . escapeshellarg($pass) . ' EE_DB_NAME=' . escapeshellarg($testDb) . ' php ' . escapeshellarg($root . '/tools/send_reminders.php') . ' 2>&1';
    return (string)shell_exec($cmd);
};
$cnt = fn(string $w) => (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE $w")->fetchColumn();

// ---- generation ----
$out = $cli();
check('reminder script runs and reports what it created', (bool)preg_match('/Created (\d+) new notification/', $out), $out);
check('due-soon reminder for a task due tomorrow', $cnt("user_id=$eric AND task_id=$tSoon AND type='due_soon'") === 1);
check('due-soon reminder for a task due today', $cnt("user_id=$eric AND task_id=$tToday AND type='due_soon'") === 1);
check('no reminder for a task due in 10 days', $cnt("task_id=$tFar") === 0);
check('no due-soon reminder 3 days ahead (window is 2 days)', $cnt("task_id=$tBorder") === 0);
check('overdue notification for the assignee', $cnt("user_id=$eric AND task_id=$tOver AND type='overdue'") === 1);
check('overdue notification for the project manager', $cnt("user_id=$mona AND task_id=$tOver AND type='overdue'") === 1);
check('no overdue notice for submitted or completed tasks', $cnt("task_id IN ($tOverSub,$tDone)") === 0);
$msg = (string)$pdo->query("SELECT message FROM notifications WHERE user_id=$mona AND task_id=$tOver")->fetchColumn();
check('manager message names the task, the employee and the date', str_contains($msg, 'Over task') && str_contains($msg, 'Eric') && str_contains($msg, date('d M Y', strtotime($d(-2)))), $msg);

// ---- duplicates ----
$before = $cnt('1=1'); $out2 = $cli(); $out3 = $cli();
check('running the sweep again creates no duplicates', $cnt('1=1') === $before && str_contains($out2, 'Created 0'), $out2);
$pdo->exec("UPDATE tasks SET deadline='" . $d(-1) . "' WHERE id=$tOver"); $cli();
check('changing a deadline produces a fresh notification (once)', $cnt("user_id=$eric AND task_id=$tOver AND type='overdue'") === 2);
$cli();
check('...and still only once after another sweep', $cnt("user_id=$eric AND task_id=$tOver AND type='overdue'") === 2);
try { $pdo->exec("INSERT INTO notifications (user_id,task_id,type,message,dedupe_key) SELECT user_id,task_id,type,message,dedupe_key FROM notifications LIMIT 1"); check('database itself rejects duplicate notifications', false); }
catch (PDOException $e) { check('database itself rejects duplicate notifications', true); }

// disabled users get nothing
$tDis = $mk('Disabled owner task', $d(1), 'pending', $eve);
$pdo->exec("UPDATE users SET status='disabled' WHERE id=$eve"); $cli();
check('disabled employees are not sent reminders', $cnt("user_id=$eve") === 0);
$pdo->exec("UPDATE users SET status='active' WHERE id=$eve");

// ---- display and unread count ----
$ericC->get('dashboard.php');
$unreadDb = $cnt("user_id=$eric AND is_read=0");
check('unread count in the menu matches the database', $ericC->has('aria-label="Notifications, ' . $unreadDb . ' unread"'), "db=$unreadDb");
$ericC->get('notifications.php');
check('notifications page lists the messages', $ericC->status === 200 && $ericC->has('Deadline approaching') && $ericC->has('Overdue'));
check('task titles in notifications are HTML-escaped', !$ericC->has('<b>x</b>') && $ericC->has('&lt;b&gt;x&lt;/b&gt;'));
$anaC->get('notifications.php');
check('a user with no notifications sees a friendly empty state', $anaC->has('No notifications yet') && !$anaC->has('Over task'));
check('users only see their own notifications', !$anaC->has('Soon task'));

// ---- mark as read ----
$nid = (int)$pdo->query("SELECT id FROM notifications WHERE user_id=$eric AND task_id=$tSoon")->fetchColumn();
$ericC->postForm('notifications.php', ['action' => 'read', 'id' => $nid], 'notification_action.php');
check('"Mark as read" sets the notification to read', $cnt("id=$nid AND is_read=1") === 1 && $cnt("user_id=$eric AND is_read=0") === $unreadDb - 1);
$ericC->get('notifications.php?show=unread');
check('unread filter hides read notifications', !$ericC->has('Soon task') && $ericC->has('Today task'));

// ---- open -> goes to the task ----
$nid2 = (int)$pdo->query("SELECT id FROM notifications WHERE user_id=$eric AND task_id=$tToday")->fetchColumn();
$ericC->postForm('notifications.php', ['action' => 'open', 'id' => $nid2], 'notification_action.php');
check('opening a notification shows the related task and marks it read', str_contains($ericC->path(), "task_view.php?id=$tToday") && $ericC->has('Today task') && $cnt("id=$nid2 AND is_read=1") === 1, $ericC->path());

// ---- permissions ----
$other = (int)$pdo->query("SELECT id FROM notifications WHERE user_id=$mona LIMIT 1")->fetchColumn();
$anaC->postForm('notifications.php', ['action' => 'read', 'id' => $other], 'notification_action.php');
check("cannot mark someone else's notification as read (404, unchanged)", $anaC->status === 404 && $cnt("id=$other AND is_read=0") === 1);
$anaC->postForm('notifications.php', ['action' => 'open', 'id' => $other], 'notification_action.php');
check("cannot open someone else's notification", $anaC->status === 404 && !str_contains($anaC->path(), 'task_view'));
$anaC->postForm('notifications.php', ['action' => 'read_all'], 'notification_action.php');
check('"mark all" affects only the caller', $cnt("user_id=$mona AND is_read=0") >= 1);
$anon->request('POST', 'notification_action.php', ['action' => 'read_all']);
check('anonymous visitors are sent to login', str_contains($anon->path(), 'login.php'));
$anon->get('notifications.php');
check('notifications page needs login', str_contains($anon->path(), 'login.php'));
$ericC->request('POST', 'notification_action.php', ['action' => 'read_all']);
check('POST without CSRF token is rejected (419)', $ericC->status === 419);
$ericC->get('notification_action.php');
check('GET on the action endpoint is refused (405)', $ericC->status === 405);
$ericC->postForm('notifications.php', ['action' => 'drop tables', 'id' => 'abc'], 'notification_action.php');
check('unknown action / non-numeric id are handled safely', in_array($ericC->status, [200, 404], true));

// ---- access lost after reassignment ----
$tMove = $mk('Move me', $d(20), 'pending', $ana);
$pdo->prepare("INSERT INTO notifications (user_id,task_id,type,message,dedupe_key) VALUES (?,?,?,?,?)")->execute([$ana, $tMove, 'task_assigned', 'New task assigned to you: "Move me".', "test_move:$tMove"]);
$pdo->exec("UPDATE tasks SET assigned_to=$eric WHERE id=$tMove");
$nid3 = (int)$pdo->query("SELECT id FROM notifications WHERE user_id=$ana AND task_id=$tMove")->fetchColumn();
$anaC->postForm('notifications.php', ['action' => 'open', 'id' => $nid3], 'notification_action.php');
check('opening a notification for a task you can no longer see is handled', $anaC->has('no longer have access') && $cnt("id=$nid3 AND is_read=1") === 1 && $anaC->status === 200, $anaC->path());

// ---- mark all ----
$ericC->postForm('notifications.php', ['action' => 'read_all'], 'notification_action.php');
check('"Mark all as read" clears the unread count', $cnt("user_id=$eric AND is_read=0") === 0 && $ericC->has('All notifications marked as read'));
$ericC->get('dashboard.php');
check('menu badge disappears when everything is read', $ericC->has('aria-label="Notifications, 0 unread"'));

// ---- reviews: manager sees submitted-work notice, employee sees feedback ----
$pdo->exec('DELETE FROM notifications');
$tRev = $mk('Review flow', $d(30), 'in_progress');
$ericC->postForm("task_view.php?id=$tRev", ['task_id' => $tRev, 'action' => 'status', 'to' => 'submitted', 'note' => 'done'], 'task_action.php');
$monaC->get('notifications.php');
check('manager is told about submitted work and can open it', $monaC->has('Work submitted') && $monaC->has('submitted &quot;Review flow&quot; for review'));
$monaC->postForm("task_view.php?id=$tRev", ['task_id' => $tRev, 'action' => 'status', 'to' => 'in_progress', 'note' => 'Please fix the footer'], 'task_action.php');
$ericC->get('notifications.php');
check('employee is told corrections were requested', $ericC->has('Corrections requested'));
$nid4 = (int)$pdo->query("SELECT id FROM notifications WHERE user_id=$eric AND type='task_corrections'")->fetchColumn();
$ericC->postForm('notifications.php', ['action' => 'open', 'id' => $nid4], 'notification_action.php');
check('opening the notification shows the manager feedback', $ericC->has('Please fix the footer') && $ericC->has('Manager feedback'));
$pdo->exec('DELETE FROM notifications'); $pdo->exec('DELETE FROM tasks');
