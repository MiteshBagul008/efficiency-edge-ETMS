<?php
/** Page layout: sidebar + top bar for logged-in pages, simple header for public pages. */
declare(strict_types=1);
require_once __DIR__ . '/notifications.php';

function icon(string $name): string
{
    $paths = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.2.6 3.5 2.6 3.5 6"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2"/>',
        'folder'   => '<path d="M3 6a2 2 0 012-2h4l2 2h8a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>',
        'tasks'    => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 9l2 2 3.5-4M8 16h8"/>',
        'chart'    => '<path d="M4 20V4M4 20h16"/><rect x="8" y="12" width="3" height="5"/><rect x="13" y="8" width="3" height="9"/>',
        'bell'     => '<path d="M6 17V11a6 6 0 1112 0v6l2 2H4z"/><path d="M10 21a2 2 0 004 0"/>',
        'logout'   => '<path d="M9 4H5a1 1 0 00-1 1v14a1 1 0 001 1h4M16 8l4 4-4 4M20 12H9"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . ($paths[$name] ?? '') . '</svg>';
}

function logo_svg(): string
{
    return '<svg class="logo-mark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3l11 8-11 18L5 11z" fill="#2563eb"/><path d="M5 11h22L16 29z" fill="#1d4ed8"/><path d="M11 11l5-8 5 8z" fill="#60a5fa"/></svg>';
}

function unread_count(int $userId): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $s->execute([$userId]);
    return (int)$s->fetchColumn();
}

function nav_items(array $u): array
{
    $items = [['dashboard.php', 'Dashboard', 'home']];
    if (is_admin($u)) {
        $items[] = ['employees.php', 'Employees', 'users'];
        $items[] = ['departments.php', 'Departments', 'building'];
    }
    $items[] = ['projects.php', 'Projects', 'folder'];
    $items[] = ['tasks.php', $u['role'] === 'employee' ? 'My Tasks' : 'Tasks', 'tasks'];
    if ($u['role'] !== 'employee') {
        $items[] = ['reports.php', 'Reports', 'chart'];
    }
    $items[] = ['notifications.php', 'Notifications', 'bell'];
    return $items;
}

/** Header for pages that need a logged-in user. $active = file name of current nav item. */
function render_header(string $title, string $active = ''): void
{
    $u = current_user();
    if (!$u) { redirect('login.php'); }
    maybe_generate_reminders();
    $unread = unread_count((int)$u['id']);
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= APP_NAME ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</head>
<body class="app">
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= e(url('dashboard.php')) ?>"><?= logo_svg() ?><span>Efficiency Edge</span></a>
  <nav>
    <?php foreach (nav_items($u) as [$file, $label, $ic]): ?>
      <a class="<?= $active === $file ? 'active' : '' ?>" href="<?= e(url($file)) ?>">
        <?= icon($ic) ?><span><?= e($label) ?></span>
        <?php if ($file === 'notifications.php' && $unread > 0): ?><em class="count"><?= $unread ?></em><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
</aside>
<div class="main">
  <header class="topbar">
    <button class="menu-btn" id="menuBtn" type="button" aria-label="Open menu"><?= icon('menu') ?></button>
    <h1 class="page-title"><?= e($title) ?></h1>
    <div class="topbar-right">
      <a class="bell" href="<?= e(url('notifications.php')) ?>" title="Notifications" aria-label="Notifications, <?= $unread ?> unread">
        <?= icon('bell') ?><?php if ($unread > 0): ?><em class="count"><?= $unread ?></em><?php endif; ?>
      </a>
      <div class="user-chip"><strong><?= e($u['full_name']) ?></strong><small><?= e(ROLES[$u['role']]) ?></small></div>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
        <?= csrf_field() ?>
        <button class="btn btn-light" type="submit"><?= icon('logout') ?> <span class="hide-sm">Logout</span></button>
      </form>
    </div>
  </header>
  <main class="content">
    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
<?php
}

function render_footer(): void
{
    ?>
  </main>
  <footer class="footer">&copy; <?= date('Y') ?> Efficiency Edge &middot; For better future</footer>
</div>
</body>
</html>
<?php
}

/** Simple header for public pages (home, login, setup). */
function render_public_header(string $title, string $bodyClass = ''): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= APP_NAME ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

/** Shows a field's validation error (used inside forms). */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="error">' . e($errors[$key]) . '</div>' : '';
}

function field_class(array $errors, string $key): string
{
    return isset($errors[$key]) ? 'field has-error' : 'field';
}

/** Escapes % and _ so user search text is matched literally. Use with: LIKE ? ESCAPE '|' */
function like_param(string $s): string
{
    return '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $s) . '%';
}

function select_options(array $options, string $selected, string $blank = ''): string
{
    $html = $blank !== '' ? '<option value="">' . e($blank) . '</option>' : '';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . e($value) . '"' . ((string)$value === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}
