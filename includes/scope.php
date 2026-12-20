<?php
/**
 * Permission scopes: SQL fragments that limit which tasks / projects a user may see.
 * Every list, count, report and detail page uses these so rules live in ONE place.
 *
 *  Admin    : everything
 *  Manager  : tasks in projects they manage, tasks they created, tasks assigned to them
 *  Employee : only tasks assigned to them
 */
declare(strict_types=1);

/** @return array{0:string,1:array} [sql condition for the tasks table alias $a (default t), positional params] */
function task_scope(array $u, string $a = 't'): array
{
    $id = (int)$u['id'];
    return match ($u['role']) {
        'admin'   => ['1=1', []],
        'manager' => ["($a.project_id IN (SELECT mp.id FROM projects mp WHERE mp.manager_id = ?) OR $a.created_by = ? OR $a.assigned_to = ?)", [$id, $id, $id]],
        default   => ["$a.assigned_to = ?", [$id]],
    };
}

/** @return array{0:string,1:array} [sql condition for alias p (projects), params] */
function project_scope(array $u): array
{
    $id = (int)$u['id'];
    if ($u['role'] === 'admin') {
        return ['1=1', []];
    }
    return ['(p.manager_id = ? OR EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id = p.id AND pm.user_id = ?))', [$id, $id]];
}

/** Can this user manage (create/edit/review tasks in) the given project? */
function can_manage_project(array $u, array $project): bool
{
    return $u['role'] === 'admin' || ($u['role'] === 'manager' && (int)$project['manager_id'] === (int)$u['id']);
}

/** Loads a task the user is allowed to see (with project + people names), or null. */
function find_task_for_user(int $taskId, array $u): ?array
{
    [$cond, $params] = task_scope($u);
    $sql = "SELECT t.*, p.name AS project_name, p.manager_id AS project_manager_id, p.status AS project_status,
                   a.full_name AS assignee_name, a.status AS assignee_status,
                   c.full_name AS creator_name, m.full_name AS manager_name
              FROM tasks t
              JOIN projects p ON p.id = t.project_id
              JOIN users a ON a.id = t.assigned_to
              JOIN users c ON c.id = t.created_by
              JOIN users m ON m.id = p.manager_id
             WHERE t.id = ? AND $cond";
    $stmt = db()->prepare($sql);
    $stmt->execute(array_merge([$taskId], $params));
    return $stmt->fetch() ?: null;
}

/** Can the user act as reviewer/manager of this task row (needs project_manager_id)? */
function can_manage_task(array $u, array $task): bool
{
    return $u['role'] === 'admin' || ($u['role'] === 'manager' && (int)$task['project_manager_id'] === (int)$u['id']);
}

/** Percentage of a project's tasks that are Completed (0 when the project has no tasks). */
function progress_percent(int $total, int $completed): int
{
    return $total > 0 ? (int)round($completed * 100 / $total) : 0;
}
