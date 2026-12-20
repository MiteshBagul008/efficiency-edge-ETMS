<?php
/** Helpers for project management. */
declare(strict_types=1);

/** Active users who may manage projects. */
function manager_candidates(): array
{
    return db()->query("SELECT id, full_name FROM users WHERE role = 'manager' AND status = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Active managers and employees who may join a project team. */
function member_candidates(): array
{
    return db()->query("SELECT id, full_name, role FROM users WHERE role IN ('manager','employee') AND status = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_UNIQUE);
}

function find_project(int $id, array $u): ?array
{
    [$cond, $params] = project_scope($u);
    $stmt = db()->prepare(
        "SELECT p.*, m.full_name AS manager_name, c.full_name AS creator_name
           FROM projects p JOIN users m ON m.id = p.manager_id JOIN users c ON c.id = p.created_by
          WHERE p.id = ? AND $cond"
    );
    $stmt->execute(array_merge([$id], $params));
    return $stmt->fetch() ?: null;
}

function project_members(int $projectId): array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.status, d.name AS department_name
           FROM project_members pm JOIN users u ON u.id = pm.user_id LEFT JOIN departments d ON d.id = u.department_id
          WHERE pm.project_id = ? ORDER BY u.full_name'
    );
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

/** @return array{total:int,completed:int,pending:int,in_progress:int,submitted:int,on_hold:int,overdue:int,percent:int} */
function project_stats(int $projectId): array
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(t.status = 'completed'), 0) AS completed,
                COALESCE(SUM(t.status = 'pending'), 0) AS pending,
                COALESCE(SUM(t.status = 'in_progress'), 0) AS in_progress,
                COALESCE(SUM(t.status = 'submitted'), 0) AS submitted,
                COALESCE(SUM(t.status = 'on_hold'), 0) AS on_hold,
                COALESCE(SUM(" . SQL_OVERDUE . "), 0) AS overdue
           FROM tasks t WHERE t.project_id = ?"
    );
    $stmt->execute([$projectId]);
    $r = array_map('intval', $stmt->fetch());
    $r['percent'] = progress_percent($r['total'], $r['completed']);
    return $r;
}
