<?php
section('PHASE 8 - reports and CSV export');
$id = fn($e) => (int)$pdo->query("SELECT id FROM users WHERE email='$e'")->fetchColumn();
$A = $id('admin@example.com'); $mona = $id('mona@example.com'); $mark = $id('mark@example.com'); $eric = $id('eric@example.com'); $ana = $id('ana@example.com'); $eve = $id('eve@example.com');
$P1 = (int)$pdo->query("SELECT id FROM projects WHERE name='Website'")->fetchColumn();
$P2 = (int)$pdo->query("SELECT id FROM projects WHERE name='Mobile'")->fetchColumn();
$d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . "$n day")); $today = date('Y-m-d');
$admC = new Client($base); $admC->login('admin@example.com', 'Secret123');
$monaC = new Client($base); $monaC->login('mona@example.com', 'Pass1234x');
$markC = new Client($base); $markC->login('mark@example.com', 'Pass1234x');
$ericC = new Client($base); $ericC->login('eric@example.com', 'Pass1234x');
$anon = new Client($base);

// ---- fixtures: known tasks (one project has no tasks, one name contains HTML) ----
$pdo->exec('DELETE FROM notifications'); $pdo->exec('DELETE FROM tasks');
$pdo->prepare("INSERT INTO projects (name,description,start_date,end_date,manager_id,status,created_by) VALUES (?,?,?,?,?,?,?)")
    ->execute(['Empty <i>project</i>', 'x', $d(-5), $d(50), $mona, 'planning', $A]);
$P3 = (int)$pdo->lastInsertId();
$fx = [ // title, project, assignee, creator, status, deadline offset
    ['R1 done', $P1, $eric, $mona, 'completed', -10], ['R2 pending', $P1, $eric, $mona, 'pending', -3],
    ['R3 prog', $P1, $ana, $mona, 'in_progress', 5], ['=HYPERLINK("http://evil.example","x")', $P1, $eric, $mona, 'submitted', -1],
    ['R5 hold', $P1, $ana, $mona, 'on_hold', -20],
    ['+1+1', $P2, $eve, $mark, 'completed', 2], ['-2+3', $P2, $ana, $mark, 'pending', 30],
    ['@SUM(A1)', $P2, $eve, $mark, 'in_progress', -5], ["Quote, \"x\"\nsecond line", $P2, $eve, $mark, 'pending', 1],
];
$ins = $pdo->prepare('INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline,status) VALUES (?,?,?,?,?,?,?)');
foreach ($fx as [$title, $pj, $as, $cr, $st, $off]) $ins->execute([$pj, $title, $as, $cr, $d(-40), $d($off), $st]);

// Expected numbers computed independently, in PHP, from the fixture list
$expect = function (callable $keep) use ($fx, $d): array {
    $r = ['total' => 0, 'completed' => 0, 'pending' => 0, 'in_progress' => 0, 'submitted' => 0, 'on_hold' => 0, 'overdue' => 0];
    foreach ($fx as [$title, $pj, $as, $cr, $st, $off]) {
        if (!$keep($pj, $as, $off, $cr)) continue;
        $r['total']++; $r[$st]++;
        if ($off < 0 && !in_array($st, ['completed', 'submitted'], true)) $r['overdue']++;
    }
    return $r;
};
$labels = ['Total Tasks' => 'total', 'Completed' => 'completed', 'Pending' => 'pending', 'In Progress' => 'in_progress', 'Submitted for Review' => 'submitted', 'On Hold' => 'on_hold', 'Overdue' => 'overdue'];
$cards = function (Client $c) use ($labels): array {
    preg_match_all('#<div class="num">(\d+)</div><div class="lbl">([^<]+)</div>#', $c->body, $m, PREG_SET_ORDER);
    $out = []; foreach ($m as $x) if (isset($labels[$x[2]])) $out[$labels[$x[2]]] = (int)$x[1];
    return $out;
};
$csv = function (Client $c): array {   // parse the downloaded body as real CSV
    $b = preg_replace('/^\xEF\xBB\xBF/', '', $c->body);
    $fh = fopen('php://memory', 'w+'); fwrite($fh, $b); rewind($fh);
    $rows = []; while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) $rows[] = $r; fclose($fh);
    return $rows;
};
$q = fn(array $p) => 'reports.php?' . http_build_query($p);

// ---- access ----
$anon->get('reports.php'); check('anonymous visitor is sent to login', str_contains($anon->path(), 'login.php'));
$ericC->get('reports.php'); check('employee cannot open reports (403)', $ericC->status === 403);
$ericC->get('reports.php?export=tasks'); check('employee cannot download a report either (403)', $ericC->status === 403 && !$ericC->has('Task ID'));
$anon->get('reports.php?export=tasks'); check('anonymous cannot download a report', str_contains($anon->path(), 'login.php') && !$anon->has('Task ID'));
$monaC->get('reports.php'); check('manager can open reports', $monaC->status === 200);
$ericC->get('dashboard.php'); check('employee menu has no Reports link', !$ericC->has('reports.php'));

// ---- numbers vs the database (independent calculation) ----
$admC->get('reports.php');
check('admin totals match the database', $cards($admC) === $expect(fn() => true), json_encode($cards($admC)) . ' vs ' . json_encode($expect(fn() => true)));
$monaC->get('reports.php');
check("manager totals include only own project's tasks", $cards($monaC) === $expect(fn($pj) => $pj === $P1), json_encode($cards($monaC)));
check('manager does not see the other manager\'s project', !$monaC->has('>Mobile<') && $monaC->has('>Website<'));
$markC->get('reports.php');
check('second manager sees only theirs', $cards($markC) === $expect(fn($pj) => $pj === $P2));

// ---- filters ----
$admC->get($q(['from' => $d(-5), 'to' => $d(2)]));
check('date range filter (by deadline)', $cards($admC) === $expect(fn($pj, $as, $off) => $off >= -5 && $off <= 2), json_encode($cards($admC)));
$admC->get($q(['project' => $P2]));
check('project filter', $cards($admC) === $expect(fn($pj) => $pj === $P2));
$admC->get($q(['employee' => $ana]));
check('employee filter', $cards($admC) === $expect(fn($pj, $as) => $as === $ana));
$admC->get($q(['project' => $P1, 'employee' => $eric, 'from' => $d(-4), 'to' => $d(0)]));
check('project + employee + date range combined', $cards($admC) === $expect(fn($pj, $as, $off) => $pj === $P1 && $as === $eric && $off >= -4 && $off <= 0), json_encode($cards($admC)));
$admC->get($q(['from' => $d(100)]));
check('filters with no matching tasks show an empty state', $admC->has('No tasks match these filters'));
$admC->get($q(['from' => $today, 'to' => $today]));
check('single-day range works (from = to)', $admC->status === 200 && !$admC->has('Please fix the filters'));
$monaC->get($q(['employee' => $ana]));
check('manager can filter by an employee in their projects', $cards($monaC) === $expect(fn($pj, $as) => $pj === $P1 && $as === $ana));

// ---- filter validation and authorization ----
foreach ([
    'invalid from date' => ['from' => '2026-13-45'], 'invalid to date' => ['to' => 'yesterday'],
    'from after to' => ['from' => $d(5), 'to' => $d(-5)], 'non-numeric project' => ['project' => 'abc'],
    'unknown project id' => ['project' => '99999'], 'unknown employee id' => ['employee' => '99999'],
    'SQL injection in project' => ['project' => "1 OR 1=1"], 'SQL injection in employee' => ['employee' => "1; DROP TABLE tasks"],
] as $label => $p) {
    $admC->get($q($p));
    check("validation: $label is rejected and no data is shown", $admC->has('Please fix the filters') && empty($cards($admC)), $label);
}
$monaC->get($q(['project' => $P2]));
check("manager cannot report on another manager's project", $monaC->has('Choose a project from the list') && empty($cards($monaC)));
$monaC->get($q(['employee' => $eve]));
check('manager cannot filter by an employee outside their scope', $monaC->has('Choose an employee from the list') && empty($cards($monaC)));
$monaC->get($q(['project' => [1, 2], 'from' => ['x']]));
check('array-valued parameters do not crash the page', $monaC->status === 200);
check('tasks table still intact after injection attempts', (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === 9);

// ---- employee and project tables ----
$admC->get('reports.php');
$nm = fn(int $uid) => (string)$pdo->query("SELECT full_name FROM users WHERE id=$uid")->fetchColumn();
$H = fn(string $s) => htmlspecialchars($s, ENT_QUOTES);
$row = function (string $html, string $needle): string { foreach (array_slice(explode('<tr>', $html), 1) as $r) if (str_contains($r, $needle)) return explode('</tr>', $r)[0]; return ''; };
$section = fn(string $html, string $from, string $to) => (string)substr($html, (int)strpos($html, $from), (int)strpos($html, $to) - (int)strpos($html, $from));
$eRow = $row($admC->body, $H($nm($eric))); $pRow = $row($admC->body, '>Website<');
check('employee table: Eric has 3 tasks, 1 completed, 33% completion', preg_match('#<td>3</td><td class="text-green">1</td>#', $eRow) && str_contains($eRow, 'aria-valuenow="33"'), $eRow);
check('employee table: overdue count shown in red for Ana (R5)', str_contains($row($admC->body, $H($nm($ana))), 'class="text-red">1<'));
check('project table: Website has 5 tasks, 1 completed, 20% progress', preg_match('#<td>5</td><td class="text-green">1</td>#', $pRow) && str_contains($pRow, 'aria-valuenow="20"'), $pRow);
$eRow = $row($admC->body, 'Empty &lt;i&gt;project&lt;/i&gt;');
check('project with no tasks is listed with 0% (and its name is HTML-escaped)', str_contains($eRow, 'aria-valuenow="0"') && !$admC->has('<i>project</i>'));
$admC->get("project_view.php?id=$P1");
check('project progress equals the project page (20%)', $admC->has('width:20%'));
$monaC->get('reports.php');
check("manager's project table lists Empty project but not Mobile", $monaC->has('Empty &lt;i&gt;project') && !$monaC->has('>Mobile<'));
$admC->get($q(['employee' => $eric]));
$tbl = $section($admC->body, 'Employee task progress', 'Project progress');
check('employee filter narrows the employee table', str_contains($tbl, $H($nm($eric))) && !str_contains($tbl, $H($nm($ana))) && !str_contains($tbl, $H($nm($eve))));

// ---- CSV: tasks ----
$admC->get($q(['export' => 'tasks']));
$rows = $csv($admC);
check('CSV: correct headers (text/csv, attachment, dated filename)', str_contains($admC->headers['content-type'] ?? '', 'text/csv') && preg_match('/attachment; filename="efficiency-edge-tasks-\d{8}\.csv"/', $admC->headers['content-disposition'] ?? ''), json_encode($admC->headers));
check('CSV: starts with a UTF-8 BOM for Excel', str_starts_with($admC->body, "\xEF\xBB\xBF"));
check('CSV: header row and one row per task (9)', $rows[0][0] === 'Task ID' && count($rows) === 10 && count($rows[0]) === 12, 'rows=' . count($rows));
$byTitle = []; foreach (array_slice($rows, 1) as $r) $byTitle[$r[1]] = $r;
check("CSV: '=' formula title is neutralised with a leading quote", isset($byTitle['\'=HYPERLINK("http://evil.example","x")']));
check("CSV: '+', '-' and '@' titles are neutralised too", isset($byTitle["'+1+1"], $byTitle["'-2+3"], $byTitle["'@SUM(A1)"]));
$bad = array_filter(array_column(array_slice($rows, 1), 1), fn($c) => preg_match('/^[=+\-@]/', (string)$c));
check('CSV: no cell in the title column starts with = + - @', count($bad) === 0, json_encode(array_values($bad)));
check('CSV: commas, quotes and line breaks survive a round trip', isset($byTitle["Quote, \"x\"\nsecond line"]));
check('CSV: status, priority and overdue columns are readable', $byTitle['R2 pending'][6] === 'Pending' && $byTitle['R2 pending'][7] === 'Yes' && $byTitle['R1 done'][7] === 'No' && $byTitle['R1 done'][5] === 'Medium');
check('CSV: row count equals the on-screen total', (count($rows) - 1) === $expect(fn() => true)['total']);
$admC->get($q(['export' => 'tasks', 'employee' => $eric, 'project' => $P1, 'from' => $d(-4), 'to' => $d(0)])); $rows = $csv($admC);
check('CSV respects filters (employee + project + dates)', count($rows) - 1 === $expect(fn($pj, $as, $off) => $pj === $P1 && $as === $eric && $off >= -4 && $off <= 0)['total'] && ($rows[1][3] ?? '') === $nm($eric), json_encode($rows));
$monaC->get($q(['export' => 'tasks'])); $rows = $csv($monaC);
check("manager's CSV contains only their project's tasks", count($rows) - 1 === 5 && !str_contains($monaC->body, 'Quote,') && !str_contains($monaC->body, 'Mobile'));
$monaC->get($q(['export' => 'tasks', 'project' => $P2]));
check("manager cannot export another manager's project (400, no data)", $monaC->status === 400 && !$monaC->has('Task ID'));
$admC->get($q(['export' => 'tasks', 'from' => 'nonsense']));
check('export with invalid filters is refused (400)', $admC->status === 400 && !$admC->has('Task ID'));
$admC->get($q(['export' => 'bogus']));
check('unknown export type is refused (400)', $admC->status === 400);

// ---- CSV: employees and projects ----
$admC->get($q(['export' => 'employees'])); $rows = $csv($admC);
$er = []; foreach (array_slice($rows, 1) as $r) $er[$r[0]] = $r;
check('employee CSV: columns and numbers match the screen (Eric 3/1/33)', $rows[0][0] === 'Employee' && count($er) === 3 && (int)$er[$nm($eric)][1] === 3 && (int)$er[$nm($eric)][2] === 1 && (int)$er[$nm($eric)][8] === 33, json_encode($rows));
$admC->get($q(['export' => 'projects'])); $rows = $csv($admC);
$pr = []; foreach (array_slice($rows, 1) as $r) $pr[$r[0]] = $r;
check('project CSV: Website 5 tasks, 1 completed, 20%; empty project 0%', (int)$pr['Website'][3] === 5 && (int)$pr['Website'][4] === 1 && (int)$pr['Website'][10] === 20 && (int)$pr['Empty <i>project</i>'][10] === 0 && count($pr) === 3, json_encode($rows));
$admC->get($q(['project' => $P1, 'employee' => $eric]));
check('export links keep the chosen filters', $admC->has('export=tasks') && preg_match('#reports\.php\?[^"]*project=' . $P1 . '[^"]*employee=' . $eric . '[^"]*export=tasks#', html_entity_decode($admC->body)) === 1);

$pdo->exec('DELETE FROM tasks'); $pdo->exec('DELETE FROM projects WHERE id=' . $P3);
