<?php
/**
 * Loaded by every page. Sets up errors, sessions, security headers,
 * the database connection and shared helper functions.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'Efficiency Edge');
define('SESSION_IDLE_SECONDS', 30 * 60);     // log out after 30 minutes of inactivity
define('SETUP_LOCAL_ONLY', true);            // first-admin setup page only works from localhost
define('PER_PAGE', 15);
date_default_timezone_set('Asia/Kolkata');   // change if you are in another time zone

// ---- Errors: log them, never show them to visitors ----
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once APP_ROOT . '/config/database.php';

set_exception_handler(function (Throwable $e): void {
    error_log('Efficiency Edge error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Error</title>'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<link rel="stylesheet" href="' . htmlspecialchars(base_url() . '/assets/css/style.css') . '"></head>'
       . '<body class="center-page"><div class="card narrow"><h1>Something went wrong</h1>'
       . '<p>The page could not be completed. Please go back and try again. '
       . 'If the problem continues, contact the administrator.</p>'
       . '<p><a class="btn" href="' . htmlspecialchars(base_url() . '/') . '">Go to home</a></p></div></body></html>';
    exit;
});

// ---- Security headers ----
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

// ---- Sessions ----
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('EESESSID');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

// ============================ helpers ============================

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL path of the application folder, e.g. "/efficiency-edge" (or "" at the web root). */
function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        $app = realpath(APP_ROOT) ?: APP_ROOT;
        $docRoot = str_replace('\\', '/', $docRoot);
        $app = str_replace('\\', '/', $app);
        $base = ($docRoot !== '' && str_starts_with($app, $docRoot)) ? substr($app, strlen($docRoot)) : '';
        $base = rtrim($base, '/');
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

// ---- flash messages ----
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---- CSRF ----
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Call at the top of every page that handles a POST. */
function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        render_error_page(419, 'Page expired', 'Your form session expired or the request was not valid. Please go back, reload the page and try again.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

// ---- input helpers ----
function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function valid_date(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function fmt_date(?string $d): string
{
    if (!$d) return '-';
    $t = strtotime($d);
    return $t ? date('d M Y', $t) : '-';
}

function fmt_datetime(?string $d): string
{
    if (!$d) return '-';
    $t = strtotime($d);
    return $t ? date('d M Y, h:i A', $t) : '-';
}

// ---- labels ----
const TASK_STATUSES = [
    'pending' => 'Pending', 'in_progress' => 'In Progress',
    'submitted' => 'Submitted for Review', 'completed' => 'Completed', 'on_hold' => 'On Hold',
];
const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
const PROJECT_STATUSES = ['planning' => 'Planning', 'active' => 'Active', 'on_hold' => 'On Hold', 'completed' => 'Completed'];
const ROLES = ['admin' => 'Administrator', 'manager' => 'Manager', 'employee' => 'Employee'];

/** SQL condition for "overdue": past deadline and not finished / waiting for review. Alias t = tasks. */
const SQL_OVERDUE = "(t.deadline < CURDATE() AND t.status NOT IN ('completed','submitted'))";

function task_is_overdue(array $t): bool
{
    return $t['deadline'] < date('Y-m-d') && !in_array($t['status'], ['completed', 'submitted'], true);
}

function status_badge(string $status, bool $overdue = false): string
{
    $label = TASK_STATUSES[$status] ?? $status;
    $cls = match ($status) {
        'completed' => 'green', 'pending' => 'orange', 'in_progress' => 'blue',
        'submitted' => 'purple', default => 'gray',
    };
    $html = '<span class="badge ' . $cls . '">' . e($label) . '</span>';
    if ($overdue) {
        $html .= ' <span class="badge red">Overdue</span>';
    }
    return $html;
}

function priority_badge(string $p): string
{
    $cls = ['low' => 'gray', 'medium' => 'blue', 'high' => 'red'][$p] ?? 'gray';
    return '<span class="badge ' . $cls . '">' . e(PRIORITIES[$p] ?? $p) . '</span>';
}

function project_badge(string $s): string
{
    $cls = ['planning' => 'gray', 'active' => 'blue', 'on_hold' => 'orange', 'completed' => 'green'][$s] ?? 'gray';
    return '<span class="badge ' . $cls . '">' . e(PROJECT_STATUSES[$s] ?? $s) . '</span>';
}

function progress_bar(int $percent): string
{
    $percent = max(0, min(100, $percent));
    return '<div class="progress" role="progressbar" aria-valuenow="' . $percent . '" aria-valuemin="0" aria-valuemax="100">'
         . '<div class="progress-fill" style="width:' . $percent . '%"></div></div>'
         . '<span class="progress-text">' . $percent . '%</span>';
}

// ---- pagination ----
function paginate(int $total, int $perPage = PER_PAGE): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($pages, (int)get('page', '1')));
    return ['page' => $page, 'pages' => $pages, 'per' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
}

function render_pagination(array $p): string
{
    if ($p['pages'] <= 1) return '';
    $q = $_GET; $html = '<nav class="pagination" aria-label="Pages">';
    $link = function (int $n, string $label, bool $active = false) use ($q): string {
        $q['page'] = $n;
        return '<a class="' . ($active ? 'active' : '') . '" href="?' . e(http_build_query($q)) . '">' . e($label) . '</a>';
    };
    if ($p['page'] > 1) $html .= $link($p['page'] - 1, '‹ Prev');
    $start = max(1, $p['page'] - 2); $end = min($p['pages'], $p['page'] + 2);
    for ($i = $start; $i <= $end; $i++) $html .= $link($i, (string)$i, $i === $p['page']);
    if ($p['page'] < $p['pages']) $html .= $link($p['page'] + 1, 'Next ›');
    return $html . '</nav>';
}

// ============================ authentication ============================

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (empty($_SESSION['user_id'])) return null;

    // Idle timeout
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > SESSION_IDLE_SECONDS) {
        destroy_session();
        session_start();
        flash('warning', 'Your session expired because of inactivity. Please log in again.');
        return null;
    }
    $_SESSION['last_activity'] = $now;

    $stmt = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.status, u.department_id, d.name AS department_name
           FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?'
    );
    $stmt->execute([(int)$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== 'active') {   // deleted or disabled while logged in
        destroy_session();
        session_start();
        flash('warning', 'Your account is no longer active.');
        return null;
    }
    return $user = $row;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

/** Allow only the listed roles; everyone else sees a 403 page. */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        render_error_page(403, 'Access denied', 'You do not have permission to open this page.');
    }
    return $u;
}

function is_admin(array $u): bool   { return $u['role'] === 'admin'; }
function is_manager(array $u): bool { return $u['role'] === 'manager'; }

function render_error_page(int $code, string $title, string $message): never
{
    http_response_code($code);
    $u = current_user();
    $home = $u ? 'dashboard.php' : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . e($title) . ' - ' . APP_NAME . '</title>'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<link rel="stylesheet" href="' . e(url('assets/css/style.css')) . '"></head>'
       . '<body class="center-page"><div class="card narrow"><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
       . '<p><a class="btn" href="' . e(url($home)) . '">' . ($u ? 'Back to dashboard' : 'Go to home') . '</a></p></div></body></html>';
    exit;
}

const LOGIN_MAX_FAILURES_PER_EMAIL = 5;
const LOGIN_MAX_FAILURES_PER_IP = 30;
const LOGIN_LOCK_MINUTES = 15;

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * Tries to log in. Returns null on success or an error message string.
 */
function attempt_login(string $email, string $password): ?string
{
    $pdo = db();
    $ip = client_ip();
    $email = strtolower($email);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE)');
    $stmt->execute([$email]);
    $byEmail = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE)');
    $stmt->execute([$ip]);
    $byIp = (int)$stmt->fetchColumn();
    if ($byEmail >= LOGIN_MAX_FAILURES_PER_EMAIL || $byIp >= LOGIN_MAX_FAILURES_PER_IP) {
        return 'Too many failed login attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.';
    }

    $stmt = $pdo->prepare('SELECT id, password_hash, status FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Always run password_verify so response time does not reveal whether the email exists.
    $dummy = '$2y$10$SOjRkjpwpnMIEmgmCWHHS.TJ/B7DL91a0Jx4Dx325lbfGeOv1seFS';
    $valid = password_verify($password, $user['password_hash'] ?? $dummy) && $user;

    if (!$valid) {
        $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)')->execute([$email, $ip]);
        return 'Invalid email or password.';
    }
    if ($user['status'] !== 'active') {
        return 'This account has been disabled. Please contact your administrator.';
    }

    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

    session_regenerate_id(true);               // prevents session fixation
    $_SESSION = ['user_id' => (int)$user['id'], 'last_activity' => time()];
    csrf_token();
    return null;
}

/** Password rules used by setup, employee creation and password reset. Returns error or null. */
function password_error(string $pw): ?string
{
    if (strlen($pw) < 8) return 'Password must be at least 8 characters long.';
    if (strlen($pw) > 72) return 'Password must be 72 characters or fewer.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password must contain at least one letter and one number.';
    return null;
}

function admin_exists(): bool
{
    return (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
}
