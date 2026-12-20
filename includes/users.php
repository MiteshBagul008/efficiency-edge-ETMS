<?php
/** Helpers for employee/user management. */
declare(strict_types=1);

function departments_list(): array
{
    return db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function active_admin_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
}

function find_user(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM users WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
