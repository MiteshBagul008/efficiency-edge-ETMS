<?php
/**
 * One-time creation of the FIRST administrator.
 * - Works only while no administrator exists.
 * - By default works only from the same computer (SETUP_LOCAL_ONLY).
 * - The check and insert are one atomic SQL statement, so it cannot be used twice.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

if (SETUP_LOCAL_ONLY && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    render_error_page(403, 'Setup not available', 'The first administrator can only be created from the computer that runs the server.');
}
if (admin_exists()) {
    flash('info', 'Setup is already complete. Please log in.');
    redirect('login.php');
}

$errors = []; $name = ''; $email = '';
if (is_post()) {
    require_post();
    $name = post('full_name'); $email = strtolower(post('email'));
    $pw = (string)($_POST['password'] ?? ''); $pw2 = (string)($_POST['password2'] ?? '');

    if ($name === '' || str_len($name) > 100) $errors['full_name'] = 'Enter the full name (up to 100 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $errors['email'] = 'Enter a valid email address.';
    if ($err = password_error($pw)) $errors['password'] = $err;
    elseif ($pw !== $pw2) $errors['password2'] = 'The two passwords do not match.';

    if (!$errors) {
        try {
            // One atomic statement: inserts only if no administrator exists, so setup cannot be reused or raced.
            $stmt = db()->prepare(
                "INSERT INTO users (full_name, email, password_hash, role, status)
                 SELECT ?, ?, ?, 'admin', 'active' FROM DUAL
                  WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE role = 'admin') a)"
            );
            $stmt->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            if ($stmt->rowCount() === 0) {
                redirect('login.php');   // an administrator was created in the meantime
            }
        } catch (PDOException $ex) {
            if ((int)($ex->errorInfo[1] ?? 0) === 1062) {
                $errors['email'] = 'That email address is already in use.';
            } else {
                throw $ex;
            }
        }
        if (!$errors) {
            flash('success', 'Administrator account created. You can now log in.');
            redirect('login.php');
        }
    }
}

render_public_header('First-time setup', 'center-page');
?>
<div class="auth-card">
  <a class="brand" href="<?= e(url('')) ?>"><?= logo_svg() ?><span>Efficiency Edge</span></a>
  <h1>Create the administrator</h1>
  <p class="muted small" style="text-align:center">This page works only once. After the administrator exists it is disabled.</p>
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields.</div><?php endif; ?>
  <form method="post" action="<?= e(url('setup.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field <?= isset($errors['full_name']) ? 'has-error' : '' ?>">
      <label for="full_name">Full name <span class="req">*</span></label>
      <input type="text" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="100" required>
      <?php if (isset($errors['full_name'])): ?><div class="error"><?= e($errors['full_name']) ?></div><?php endif; ?>
    </div>
    <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
      <label for="email">Email address <span class="req">*</span></label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="150" required>
      <?php if (isset($errors['email'])): ?><div class="error"><?= e($errors['email']) ?></div><?php endif; ?>
    </div>
    <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
      <label for="password">Password <span class="req">*</span></label>
      <input type="password" id="password" name="password" autocomplete="new-password" required>
      <div class="hint">At least 8 characters, with letters and numbers.</div>
      <?php if (isset($errors['password'])): ?><div class="error"><?= e($errors['password']) ?></div><?php endif; ?>
    </div>
    <div class="field <?= isset($errors['password2']) ? 'has-error' : '' ?>">
      <label for="password2">Confirm password <span class="req">*</span></label>
      <input type="password" id="password2" name="password2" autocomplete="new-password" required>
      <?php if (isset($errors['password2'])): ?><div class="error"><?= e($errors['password2']) ?></div><?php endif; ?>
    </div>
    <button class="btn" type="submit">Create administrator</button>
  </form>
</div>
</body>
</html>
