<?php
/**
 * Task workflow rules. ALL permission and status-transition checks happen here, on the server.
 *
 * Status flow
 *   Employee (assignee):  Pending -> In Progress | On Hold
 *                         In Progress -> Submitted for Review | On Hold
 *                         On Hold -> In Progress
 *   Manager / Admin:      Submitted -> Completed (approve)  |  In Progress (request corrections, feedback required)
 *                         Completed -> In Progress (reopen, reason required)
 *                         Pending | In Progress -> On Hold,   On Hold -> Pending | In Progress
 *   Nobody may review their own submitted work (an administrator must do it).
 */
declare(strict_types=1);
require_once __DIR__ . '/notifications.php';

const ASSIGNEE_TRANSITIONS = [
    'pending'     => ['in_progress', 'on_hold'],
    'in_progress' => ['submitted', 'on_hold'],
    'on_hold'     => ['in_progress'],
];
const MANAGER_TRANSITIONS = [
    'submitted'   => ['completed', 'in_progress'],
    'completed'   => ['in_progress'],
    'pending'     => ['on_hold'],
    'in_progress' => ['on_hold'],
    'on_hold'     => ['pending', 'in_progress'],
];

function log_activity(PDO $pdo, int $taskId, int $userId, string $action, ?string $old, ?string $new, ?string $details = null): int
{
    $pdo->prepare('INSERT INTO task_activity_logs (task_id, user_id, action, old_value, new_value, details) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$taskId, $userId, $action, $old, $new, $details !== null ? mb_substr($details, 0, 500) : null]);
    return (int)$pdo->lastInsertId();
}

/** Statuses the given user could move this task to right now (used to build the buttons). */
function allowed_next_statuses(array $u, array $task): array
{
    $from = $task['status'];
    $out = [];
    if ((int)$task['assigned_to'] === (int)$u['id']) {
        foreach (ASSIGNEE_TRANSITIONS[$from] ?? [] as $to) $out[$to] = true;
    }
    if (can_manage_task($u, $task)) {
        foreach (MANAGER_TRANSITIONS[$from] ?? [] as $to) {
            // reviewing (leaving "submitted") is blocked for the person who did the work
            if ($from === 'submitted' && (int)$task['assigned_to'] === (int)$u['id']) continue;
            $out[$to] = true;
        }
    }
    return array_keys($out);
}

/**
 * Changes a task's status inside a transaction with a row lock.
 * @return array{ok:bool,message:string}
 */
function task_change_status(int $taskId, array $actor, string $to, string $note = ''): array
{
    $pdo = db();
    if (!isset(TASK_STATUSES[$to])) return ['ok' => false, 'message' => 'Unknown status.'];
    if (str_len($note) > 2000) return ['ok' => false, 'message' => 'The note is too long (maximum 2000 characters).'];

    $pdo->beginTransaction();
    try {
        // Lock the row so two people cannot change the same task at the same moment.
        $stmt = $pdo->prepare('SELECT t.*, p.manager_id AS project_manager_id FROM tasks t JOIN projects p ON p.id = t.project_id WHERE t.id = ? FOR UPDATE');
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        if (!$task) { $pdo->rollBack(); return ['ok' => false, 'message' => 'Task not found.']; }

        // The actor must be allowed to see this task at all (same rules as task_view.php)
        $isAssignee = (int)$task['assigned_to'] === (int)$actor['id'];
        if (!$isAssignee && !can_manage_task($actor, $task)) { $pdo->rollBack(); return ['ok' => false, 'message' => 'You do not have permission to change this task.']; }

        $from = $task['status'];
        if ($from === $to) { $pdo->rollBack(); return ['ok' => false, 'message' => 'The task already has that status.']; }
        if (!in_array($to, allowed_next_statuses($actor, $task), true)) {
            $pdo->rollBack();
            if ($from === 'submitted' && $isAssignee && !in_array($actor['role'], ['admin'], true)) {
                return ['ok' => false, 'message' => 'Submitted work can only be reviewed by your manager, not by you.'];
            }
            return ['ok' => false, 'message' => 'That status change is not allowed from "' . TASK_STATUSES[$from] . '" to "' . TASK_STATUSES[$to] . '".'];
        }

        $isReview = $from === 'submitted';                       // approve or request corrections
        $isReopen = $from === 'completed';
        if (($isReview && $to === 'in_progress') && $note === '') { $pdo->rollBack(); return ['ok' => false, 'message' => 'Please explain what needs to be corrected.']; }
        if ($isReopen && $note === '') { $pdo->rollBack(); return ['ok' => false, 'message' => 'Please give a reason for reopening the task.']; }

        $set = ['status = ?']; $args = [$to];
        if ($to === 'submitted') { $set[] = 'submitted_at = NOW()'; }
        if ($to === 'completed') { $set[] = 'completed_at = NOW()'; }
        if ($from === 'completed') { $set[] = 'completed_at = NULL'; }
        if ($isReview || $isReopen) { $set[] = 'review_feedback = ?'; $args[] = $note !== '' ? $note : null; }
        $args[] = $taskId;
        $pdo->prepare('UPDATE tasks SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);

        $details = $note !== '' ? $note : null;
        $action = match (true) {
            $from === 'submitted' && $to === 'completed'   => 'approved',
            $from === 'submitted' && $to === 'in_progress' => 'corrections_requested',
            $to === 'submitted'                            => 'submitted',
            $from === 'completed'                          => 'reopened',
            default                                        => 'status_changed',
        };
        $logId = log_activity($pdo, $taskId, (int)$actor['id'], $action, TASK_STATUSES[$from], TASK_STATUSES[$to], $details);

        if ($note !== '') {
            $kind = ($to === 'submitted') ? 'submission' : (($isReview || $isReopen) ? 'feedback' : 'comment');
            $pdo->prepare('INSERT INTO task_comments (task_id, user_id, kind, comment) VALUES (?, ?, ?, ?)')->execute([$taskId, $actor['id'], $kind, $note]);
        }

        // Notifications (one per event: dedupe key contains the activity-log id)
        $title = $task['title'];
        if ($to === 'submitted') {
            $recipients = array_unique([(int)$task['project_manager_id'], (int)$task['created_by']]);
            foreach ($recipients as $rid) {
                if ($rid !== (int)$actor['id']) notify($pdo, $rid, $taskId, 'task_submitted', $actor['full_name'] . ' submitted "' . $title . '" for review.', "task_submitted:$taskId:$logId");
            }
        } elseif ($action === 'approved') {
            if ((int)$task['assigned_to'] !== (int)$actor['id']) notify($pdo, (int)$task['assigned_to'], $taskId, 'task_approved', 'Your work on "' . $title . '" was approved.', "task_approved:$taskId:$logId");
        } elseif ($action === 'corrections_requested') {
            notify($pdo, (int)$task['assigned_to'], $taskId, 'task_corrections', 'Corrections requested on "' . $title . '". Please check the feedback.', "task_corrections:$taskId:$logId");
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    $msg = match ($action) {
        'approved' => 'Work approved. The task is now Completed.',
        'corrections_requested' => 'Corrections requested. The task went back to In Progress.',
        'submitted' => 'Work submitted for review.',
        'reopened' => 'Task reopened.',
        default => 'Status changed to ' . TASK_STATUSES[$to] . '.',
    };
    return ['ok' => true, 'message' => $msg];
}

/** Adds a normal comment. The user must be able to see the task. */
function task_add_comment(int $taskId, array $actor, string $text): array
{
    if ($text === '') return ['ok' => false, 'message' => 'Please type a comment first.'];
    if (str_len($text) > 2000) return ['ok' => false, 'message' => 'The comment is too long (maximum 2000 characters).'];
    if (!find_task_for_user($taskId, $actor)) return ['ok' => false, 'message' => 'Task not found.'];
    db()->prepare("INSERT INTO task_comments (task_id, user_id, kind, comment) VALUES (?, ?, 'comment', ?)")->execute([$taskId, $actor['id'], $text]);
    return ['ok' => true, 'message' => 'Comment added.'];
}

/** Projects in which the user may create tasks (not completed). id => name */
function creatable_projects(array $u): array
{
    if (is_admin($u)) {
        return db()->query("SELECT id, name FROM projects WHERE status <> 'completed' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $s = db()->prepare("SELECT id, name FROM projects WHERE manager_id = ? AND status <> 'completed' ORDER BY name");
    $s->execute([$u['id']]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Active members (managers/employees) of a project who can receive tasks. id => [id, name, role] */
function assignable_members(int $projectId): array
{
    $s = db()->prepare("SELECT u.id, u.full_name AS name, u.role FROM project_members pm JOIN users u ON u.id = pm.user_id
                         WHERE pm.project_id = ? AND u.status = 'active' AND u.role IN ('manager','employee') ORDER BY u.full_name");
    $s->execute([$projectId]);
    return $s->fetchAll(PDO::FETCH_UNIQUE);
}
