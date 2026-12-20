<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Logout must be a POST with a valid CSRF token so other sites cannot log users out.
if (!is_post()) {
    redirect(current_user() ? 'dashboard.php' : 'login.php');
}
$sent = (string)($_POST['csrf_token'] ?? '');
if (!empty($_SESSION['user_id']) && ($sent === '' || !hash_equals(csrf_token(), $sent))) {
    redirect('dashboard.php');
}
destroy_session();
session_start();
flash('success', 'You have been logged out.');
redirect('login.php');
