<?php
section('PHASE 2 - authentication, sessions, CSRF');

function sessionFileFor(Client $c): ?string {
    $jar = file_get_contents($c->jar);
    if (!preg_match('/EESESSID\s+([A-Za-z0-9,-]+)/', $jar, $m)) return null;
    foreach ([session_save_path() ?: sys_get_temp_dir(), '/var/lib/php/sessions', '/tmp'] as $dir) {
        $f = rtrim($dir, '/') . '/sess_' . $m[1];
        if (is_file($f)) return $f;
    }
    return null;
}
function cookieValue(Client $c): string { return preg_match('/EESESSID\s+([A-Za-z0-9,-]+)/', file_get_contents($c->jar), $m) ? $m[1] : ''; }

$anon = new Client($base);
$anon->get('dashboard.php');
check('protected page redirects anonymous user to login', str_contains($anon->path(), 'login.php'), $anon->path());

$anon->get('setup.php');
check('setup page opens while no admin exists', $anon->status === 200 && $anon->has('Create the administrator'));
$anon->postForm('setup.php', ['full_name' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'short1', 'password2' => 'short1']);
check('setup rejects a weak password', $anon->has('at least 8 characters'));
$anon->postForm('setup.php', ['full_name' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'Secret123', 'password2' => 'Different123']);
check('setup rejects mismatched passwords', $anon->has('do not match'));
$anon->postForm('setup.php', ['full_name' => 'Test Admin', 'email' => 'not-an-email', 'password' => 'Secret123', 'password2' => 'Secret123']);
check('setup rejects an invalid email', $anon->has('valid email'));
$anon->request('POST', 'setup.php', ['full_name' => 'Evil', 'email' => 'evil@example.com', 'password' => 'Secret123', 'password2' => 'Secret123']);
check('setup POST without CSRF token is refused (419)', $anon->status === 419);
check('no admin created by the refused requests', (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0);

$anon->postForm('setup.php', ['full_name' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'Secret123', 'password2' => 'Secret123']);
check('setup creates the administrator and goes to login', str_contains($anon->path(), 'login.php') && $anon->has('Administrator account created'));
$row = $pdo->query("SELECT * FROM users WHERE email='admin@example.com'")->fetch();
check('admin stored with role admin', $row && $row['role'] === 'admin');
check('password stored hashed (not plain text)', $row && $row['password_hash'] !== 'Secret123' && password_verify('Secret123', $row['password_hash']) && str_starts_with($row['password_hash'], '$2y$'));

$anon->get('setup.php');
check('setup cannot be reused once an admin exists', str_contains($anon->path(), 'login.php'));
$anon->postForm('login.php', []); // token fetch only
$anon->request('POST', 'setup.php', ['csrf_token' => $anon->csrf('login.php'), 'full_name' => 'Second', 'email' => 'second@example.com', 'password' => 'Secret123', 'password2' => 'Secret123']);
check('second setup POST creates nothing', (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() === 1);

// ---- login ----
$a = new Client($base);
$a->login('admin@example.com', 'WrongPass1');
check('wrong password is rejected with a clear message', $a->has('Invalid email or password.') && str_contains($a->path(), 'login.php'));
$a->login('nobody@example.com', 'Secret123');
check('unknown email gets the same message (no user enumeration)', $a->has('Invalid email or password.'));
$a->postForm('login.php', ['email' => 'admin@example.com' . "' OR '1'='1", 'password' => "' OR '1'='1"]);
check('SQL-injection style login input does not log in', str_contains($a->path(), 'login.php'));
$a->request('POST', 'login.php', ['email' => 'admin@example.com', 'password' => 'Secret123']);
check('login POST without CSRF token is refused (419)', $a->status === 419);

$before = cookieValue($a);
$a->login('admin@example.com', 'Secret123');
$after = cookieValue($a);
check('correct login reaches the dashboard', str_contains($a->path(), 'dashboard.php') && $a->status === 200);
check('session id is regenerated at login', $before !== '' && $after !== '' && $before !== $after);
check('dashboard greets the admin by name', $a->has('Test Admin'));
$a->get('login.php');
check('login page redirects an already-logged-in user', str_contains($a->path(), 'dashboard.php'));
$cookie = file_get_contents($a->jar);
check('session cookie is HttpOnly', str_contains($cookie, '#HttpOnly_'));

// ---- logout ----
$a->request('POST', 'logout.php', []);
$a->get('dashboard.php');
check('logout without CSRF token does NOT log the user out', str_contains($a->path(), 'dashboard.php'));
$a->postForm('dashboard.php', [], 'logout.php');
check('logout shows a confirmation on the login page', str_contains($a->path(), 'login.php') && $a->has('logged out'));
$a->get('dashboard.php');
check('dashboard is protected after logout', str_contains($a->path(), 'login.php'));
$old = new Client($base); $old->jar = $a->jar;

// ---- session expiry ----
$s = new Client($base);
$s->login('admin@example.com', 'Secret123');
$f = sessionFileFor($s);
if ($f) {
    $data = file_get_contents($f);
    $data = preg_replace('/last_activity\|i:\d+;/', 'last_activity|i:' . (time() - 3600) . ';', $data, 1);
    file_put_contents($f, $data);
    $s->get('dashboard.php');
    check('idle session (1 hour) expires and asks to log in again', str_contains($s->path(), 'login.php') && $s->has('session expired'));
} else {
    check('idle session expires (session file not found - run manually)', false, 'session file not found');
}

// ---- brute force lockout ----
$b = new Client($base);
for ($i = 0; $i < 5; $i++) $b->login('admin@example.com', 'Bad' . $i . 'pass');
$b->login('admin@example.com', 'Secret123');
check('after 5 failures even the right password is temporarily blocked', $b->has('Too many failed login attempts') && str_contains($b->path(), 'login.php'));
$pdo->exec('DELETE FROM login_attempts');

// ---- no sensitive error disclosure ----
$e = new Client($base);
$e->get('definitely-missing-page.php');
check('missing page returns 404 without server paths', $e->status === 404 && !$e->has('/home/'));
$e->get('index.php');
check('X-Frame-Options and CSP headers are sent', ($e->headers['x-frame-options'] ?? '') === 'DENY' && str_contains($e->headers['content-security-policy'] ?? '', "default-src 'self'"));
