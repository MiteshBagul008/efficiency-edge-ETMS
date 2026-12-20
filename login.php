<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = null; $email = '';
if (is_post()) {
    require_post();
    $email = strtolower(post('email'));
    $password = (string)($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $error = 'Invalid email or password.';
    } else {
        $error = attempt_login($email, $password);
        if ($error === null) {
            redirect('dashboard.php');
        }
    }
}
$noAdmin = !admin_exists();

render_public_header('Login', 'center-page');
?>
<div class="auth-card">
  <a class="brand" href="<?= e(url('')) ?>"><?= logo_svg() ?><span>Efficiency Edge</span></a>
  <h1>Sign in to your account</h1>
  <?php foreach (take_flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($noAdmin): ?>
    <div class="alert alert-info">No administrator exists yet. <a href="<?= e(url('setup.php')) ?>">Create the first administrator</a>.</div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Email address</label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" autocomplete="current-password" required>
    </div>
    <button class="btn" type="submit">Login</button>
  </form>
  <p class="small muted" style="text-align:center;margin-top:16px"><a href="<?= e(url('')) ?>">&larr; Back to home</a></p>
</div>
</body>
</html>
