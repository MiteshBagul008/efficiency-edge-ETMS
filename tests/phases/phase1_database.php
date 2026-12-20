<?php
section('PHASE 1 - project, database, home page');
$c = new Client($base);

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach (['users','departments','projects','project_members','tasks','task_comments','notifications','task_activity_logs'] as $t) {
    check("table exists: $t", in_array($t, $tables, true));
}
$fk = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '$testDb'")->fetchColumn();
check('all 14 foreign keys are defined', $fk === 14, "found $fk");
check('default departments inserted', (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn() === 5);

// SQL file can be imported twice without error (re-run safe)
try { $admin->exec(str_replace('efficiency_edge_db', $testDb, file_get_contents($root . '/sql/efficiency_edge.sql'))); check('SQL file re-import is safe', true); }
catch (Throwable $e) { check('SQL file re-import is safe', false, $e->getMessage()); }

$html = $c->get('index.php');
check('home page loads (HTTP 200)', $c->status === 200);
check('home page shows the Efficiency Edge name', $c->has('Efficiency Edge'));
check('home page offers first-admin setup when none exists', $c->has('setup.php'));
$html = $c->get('db_test.php');
check('db_test.php reports a working connection', $c->has('Connected') && $c->has('All 9 required tables exist'));

// Referential integrity actually enforced
try { $pdo->exec("INSERT INTO tasks (project_id,title,assigned_to,created_by,start_date,deadline) VALUES (999,'x',999,999,CURDATE(),CURDATE())"); check('FK blocks orphan task rows', false); }
catch (PDOException $e) { check('FK blocks orphan task rows', true); }
try { $pdo->exec("INSERT INTO users (full_name,email,password_hash) VALUES ('A','dup@x.com','h'),('B','dup@x.com','h')"); check('unique email enforced', false); }
catch (PDOException $e) { check('unique email enforced', true); }
$pdo->exec("DELETE FROM users WHERE email='dup@x.com'");
