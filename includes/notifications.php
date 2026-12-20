<?php
/** Notification helpers. Notifications live in MySQL; the unique (user_id, dedupe_key) index prevents duplicates. */
declare(strict_types=1);

const NOTIFICATION_TYPES = [
    'task_assigned'    => 'New task',
    'task_reassigned'  => 'Reassigned',
    'task_submitted'   => 'Work submitted',
    'task_approved'    => 'Approved',
    'task_corrections' => 'Corrections requested',
    'due_soon'         => 'Deadline approaching',
    'overdue'          => 'Overdue',
];

/**
 * Creates a notification unless the same event was already recorded for that user.
 * Returns true when a new row was created.
 */
function notify(PDO $pdo, int $userId, ?int $taskId, string $type, string $message, string $dedupeKey): bool
{
    $stmt = $pdo->prepare('INSERT IGNORE INTO notifications (user_id, task_id, type, message, dedupe_key) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $taskId, $type, mb_substr($message, 0, 255), substr($dedupeKey, 0, 100)]);
    return $stmt->rowCount() === 1;
}

/** A task counts as "due soon" from today until this many days ahead. */
const DUE_SOON_DAYS = 2;
/** At most one reminder sweep per logged-in session every N seconds (the sweep itself is idempotent). */
const REMINDER_SWEEP_SECONDS = 600;

/**
 * Creates deadline reminders for tasks that need them. Safe to run as often as you like:
 * the unique (user_id, dedupe_key) index means a task+deadline notifies each person once.
 *
 *  due_soon : assignee, deadline is today .. DUE_SOON_DAYS ahead, task not submitted/completed
 *  overdue  : assignee, and the project's manager (when a different person)
 *
 * "Overdue" uses the same rule as the dashboard (SQL_OVERDUE): deadline passed and the task is
 * neither Completed nor Submitted for Review. If a deadline is changed, the new date notifies again.
 *
 * @return int number of notifications created
 */
function generate_deadline_notifications(PDO $pdo): int
{
    $created = 0;
    $soon = DUE_SOON_DAYS;

    $created += $pdo->exec(
        "INSERT IGNORE INTO notifications (user_id, task_id, type, message, dedupe_key)
         SELECT t.assigned_to, t.id, 'due_soon',
                CONCAT('Deadline approaching: \"', LEFT(t.title, 150), '\" is due ', DATE_FORMAT(t.deadline, '%d %b %Y'), '.'),
                CONCAT('due_soon:', t.id, ':', t.deadline)
           FROM tasks t JOIN users a ON a.id = t.assigned_to AND a.status = 'active'
          WHERE t.status IN ('pending','in_progress','on_hold')
            AND t.deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $soon DAY)"
    );

    $created += $pdo->exec(
        "INSERT IGNORE INTO notifications (user_id, task_id, type, message, dedupe_key)
         SELECT t.assigned_to, t.id, 'overdue',
                CONCAT('Overdue: \"', LEFT(t.title, 150), '\" was due on ', DATE_FORMAT(t.deadline, '%d %b %Y'), '.'),
                CONCAT('overdue:', t.id, ':', t.deadline)
           FROM tasks t JOIN users a ON a.id = t.assigned_to AND a.status = 'active'
          WHERE " . SQL_OVERDUE
    );

    $created += $pdo->exec(
        "INSERT IGNORE INTO notifications (user_id, task_id, type, message, dedupe_key)
         SELECT p.manager_id, t.id, 'overdue',
                CONCAT('Overdue: \"', LEFT(t.title, 120), '\" assigned to ', a.full_name, ' was due on ', DATE_FORMAT(t.deadline, '%d %b %Y'), '.'),
                CONCAT('overdue_mgr:', t.id, ':', t.deadline)
           FROM tasks t
           JOIN projects p ON p.id = t.project_id
           JOIN users m ON m.id = p.manager_id AND m.status = 'active'
           JOIN users a ON a.id = t.assigned_to
          WHERE " . SQL_OVERDUE . " AND p.manager_id <> t.assigned_to"
    );
    return $created;
}

/** Runs the reminder sweep at most once per REMINDER_SWEEP_SECONDS for this session. */
function maybe_generate_reminders(): void
{
    if (PHP_SAPI === 'cli') return;
    $last = (int)($_SESSION['reminders_at'] ?? 0);
    if (time() - $last < REMINDER_SWEEP_SECONDS) return;
    $_SESSION['reminders_at'] = time();
    try {
        generate_deadline_notifications(db());
    } catch (Throwable $e) {
        error_log('Efficiency Edge reminder sweep failed: ' . $e->getMessage());   // never block the page
    }
}

/** Badge colour per notification type. */
function notification_badge(string $type): string
{
    $cls = match ($type) {
        'overdue', 'task_corrections' => 'red',
        'due_soon'                    => 'orange',
        'task_approved'               => 'green',
        'task_submitted'              => 'purple',
        default                       => 'blue',
    };
    return '<span class="badge ' . $cls . '">' . e(NOTIFICATION_TYPES[$type] ?? $type) . '</span>';
}
