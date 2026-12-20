<?php
/**
 * TEMPORARY connection test page. Only works from the same computer.
 * Delete this file before putting the application on a real server.
 */
declare(strict_types=1);
require __DIR__ . '/config/database.php';

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('This page only works on localhost.');
}

$required = ['users','departments','projects','project_members','tasks',
             'task_comments','notifications','task_activity_logs','login_attempts'];
$ok = false; $message = ''; $found = [];
try {
    $pdo = db();
    $ver = $pdo->query('SELECT VERSION()')->fetchColumn();
    $found = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $ok = true;
} catch (PDOException $e) {
    error_log('db_test: ' . $e->getMessage());
    $message = match ((int)($e->errorInfo[1] ?? 0)) {
        1045 => 'Access denied: wrong MySQL username or password (edit config/database.php).',
        1049 => 'Database "' . DB_NAME . '" does not exist. Import sql/efficiency_edge.sql first.',
        2002 => 'Cannot reach MySQL. Is MySQL started in XAMPP, and is the port correct?',
        default => 'Could not connect. See the PHP error log for details.',
    };
}
$missing = array_diff($required, $found);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Database test - Efficiency Edge</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>body{font-family:Arial,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;color:#1f2937}
.ok{color:#15803d}.bad{color:#b91c1c}code{background:#f3f4f6;padding:2px 6px;border-radius:4px}</style></head><body>
<h1>Database connection test</h1>
<?php if ($ok): ?>
  <p class="ok"><strong>&#10003; Connected</strong> to <code><?= htmlspecialchars(DB_NAME) ?></code>
     on <?= htmlspecialchars(DB_HOST . ':' . DB_PORT) ?> (server <?= htmlspecialchars((string)$ver) ?>).</p>
  <?php if ($missing): ?>
    <p class="bad"><strong>Missing tables:</strong> <?= htmlspecialchars(implode(', ', $missing)) ?>.
       Import <code>sql/efficiency_edge.sql</code>.</p>
  <?php else: ?>
    <p class="ok"><strong>&#10003; All <?= count($required) ?> required tables exist.</strong></p>
  <?php endif; ?>
<?php else: ?>
  <p class="bad"><strong>&#10007; Connection failed.</strong> <?= htmlspecialchars($message) ?></p>
<?php endif; ?>
<p><a href="index.php">&larr; Back to home</a></p>
<p><small>Delete <code>db_test.php</code> before deploying.</small></p>
</body></html>
