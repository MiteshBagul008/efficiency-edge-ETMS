<?php
/**
 * Automated end-to-end test for Efficiency Edge.
 *
 * Usage (from the project folder):
 *   EE_DB_USER=root EE_DB_PASS= php tests/e2e.php
 *
 * What it does: creates a throw-away database "efficiency_edge_test", imports
 * sql/efficiency_edge.sql into it, starts PHP's built-in web server against the
 * project, then drives the application over real HTTP (cURL) with separate
 * administrator / manager / employee sessions. Your real database is NOT touched.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');   // same zone as the application, so "today" agrees

$root = dirname(__DIR__);
$testDb = 'efficiency_edge_test';
$host = getenv('EE_DB_HOST') ?: '127.0.0.1';
$port = getenv('EE_DB_PORT') ?: '3306';
$user = getenv('EE_DB_USER') ?: 'root';
$pass = getenv('EE_DB_PASS') ?: '';
$httpPort = (int)(getenv('EE_TEST_PORT') ?: 8099);
$base = "http://127.0.0.1:$httpPort";

// ---------------- mini test framework ----------------
$GLOBALS['n_ok'] = 0; $GLOBALS['n_bad'] = 0; $GLOBALS['failures'] = [];
function check(string $name, bool $cond, string $info = ''): void {
    if ($cond) { $GLOBALS['n_ok']++; echo "  [PASS] $name\n"; }
    else { $GLOBALS['n_bad']++; $GLOBALS['failures'][] = $name; echo "  [FAIL] $name" . ($info !== '' ? "  -> $info" : '') . "\n"; }
}
function section(string $t): void { echo "\n== $t ==\n"; }

class Client {
    public string $jar; public string $base; public ?string $lastUrl = null; public int $status = 0; public string $body = ''; public array $headers = [];
    public function __construct(string $base) { $this->base = $base; $this->jar = tempnam(sys_get_temp_dir(), 'eejar'); }
    public function request(string $method, string $path, array $data = [], bool $follow = true): string {
        $ch = curl_init(str_starts_with($path, 'http') ? $path : $this->base . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_MAXREDIRS => 8, CURLOPT_TIMEOUT => 30]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); }
        $raw = (string)curl_exec($ch);
        $this->status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $this->lastUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $hdr = substr($raw, 0, $hs); $this->body = substr($raw, $hs);
        $this->headers = [];
        foreach (explode("\r\n", $hdr) as $l) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $this->headers[strtolower(trim($k))] = trim($v); } }
        curl_close($ch);
        return $this->body;
    }
    public function get(string $p, bool $follow = true): string { return $this->request('GET', $p, [], $follow); }
    public function csrf(string $page): string {
        $html = $this->get($page);
        if (preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $html, $m)) return $m[1];
        return '';
    }
    /** Fetches $formPage to get a token, then posts $data to $action (default: same page). */
    public function postForm(string $formPage, array $data, ?string $action = null, bool $follow = true): string {
        $data['csrf_token'] = $this->csrf($formPage);
        return $this->request('POST', $action ?? $formPage, $data, $follow);
    }
    public function login(string $email, string $pw): string { return $this->postForm('login.php', ['email' => $email, 'password' => $pw]); }
    public function path(): string { return parse_url((string)$this->lastUrl, PHP_URL_PATH) . (parse_url((string)$this->lastUrl, PHP_URL_QUERY) ? '?' . parse_url((string)$this->lastUrl, PHP_URL_QUERY) : ''); }
    public function has(string $needle): bool { return str_contains($this->body, $needle); }
}

// ---------------- environment ----------------
echo "Efficiency Edge - automated tests\n";
try {
    $admin = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { fwrite(STDERR, "Cannot connect to MySQL: " . $e->getMessage() . "\nSet EE_DB_USER / EE_DB_PASS.\n"); exit(2); }
$admin->exec("DROP DATABASE IF EXISTS `$testDb`");
$sql = file_get_contents($root . '/sql/efficiency_edge.sql');
$sql = str_replace('efficiency_edge_db', $testDb, $sql);
$admin->exec($sql);
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$testDb;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$env = array_merge(getenv(), ['EE_DB_NAME' => $testDb, 'EE_DB_HOST' => $host, 'EE_DB_PORT' => $port, 'EE_DB_USER' => $user, 'EE_DB_PASS' => $pass]);
$logFile = sys_get_temp_dir() . '/ee_server.log';
$proc = proc_open(['php', '-S', "127.0.0.1:$httpPort", '-t', $root], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $logFile, 'w'], 2 => ['file', $logFile, 'a']], $pipes, $root, $env);
register_shutdown_function(function () use ($proc, $admin, $testDb) { proc_terminate($proc); if (!getenv('EE_KEEP_DB')) $admin->exec("DROP DATABASE IF EXISTS `$testDb`"); });
for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $httpPort); if ($s) { fclose($s); break; } usleep(100000); }

$phases = glob(__DIR__ . '/phases/phase*.php'); sort($phases);
$only = $argv[1] ?? null;
foreach ($phases as $f) {
    if ($only !== null && !str_contains(basename($f), $only)) continue;
    require $f;
}

echo "\n==============================\n";
echo "Passed: {$GLOBALS['n_ok']}   Failed: {$GLOBALS['n_bad']}\n";
if ($GLOBALS['n_bad']) { echo "Failures:\n - " . implode("\n - ", $GLOBALS['failures']) . "\n"; }
$log = @file_get_contents($logFile);
if ($log && preg_match('/(Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Efficiency Edge error)/', $log)) { echo "\nPHP errors found in server log:\n"; echo implode("\n", array_slice(preg_grep('/(Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Efficiency Edge error)/', explode("\n", $log)), 0, 15)) . "\n"; }
exit($GLOBALS['n_bad'] ? 1 : 0);
