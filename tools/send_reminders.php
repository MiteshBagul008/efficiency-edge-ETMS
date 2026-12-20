<?php
/**
 * Optional: creates deadline / overdue notifications from the command line, so reminders
 * are produced even when nobody is logged in. Safe to run repeatedly (no duplicates).
 *
 *   C:\xampp\php\php.exe C:\xampp\htdocs\efficiency-edge\tools\send_reminders.php
 *
 * Schedule it daily with Windows Task Scheduler. Not required: reminders are also
 * generated automatically whenever someone opens a page.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command line only.'); }

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/notifications.php';

$n = generate_deadline_notifications(db());
echo "Created $n new notification(s).\n";
