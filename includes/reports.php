<?php
/**
 * Reporting helpers: filter validation, summary queries and safe CSV output.
 *
 * Definitions (same as the dashboard):
 *   Pending   = tasks with status Pending
 *   Completed = status Completed
 *   Overdue   = deadline passed and status is neither Completed nor Submitted (SQL_OVERDUE)
 *   Completion % = completed tasks / all tasks x 100 (0 when there are no tasks)
 * The date range filters by TASK DEADLINE.
 * Visibility follows task_scope(): admins see everything, managers see tasks in their projects
 * (plus tasks they created or hold), so a manager can never report on other people's data.
 */
declare(strict_types=1);

/** Projects and employees a user may pick in the filters. */
function report_options(array $u): array
{
    $pdo = db();
    [$tc, $tp] = task_scope($u);
    [$pc, $pp] = project_scope($u);

    $s = $pdo->prepare("SELECT p.id, p.name FROM projects p
                         WHERE $pc OR p.id IN (SELECT t.project_id FROM tasks t WHERE $tc) ORDER BY p.name");
    $s->execute(array_merge($pp, $tp));
    $projects = $s->fetchAll(PDO::FETCH_KEY_PAIR);

    $s = $pdo->prepare("SELECT DISTINCT a.id, CONCAT(a.full_name, IF(a.status = 'disabled', ' (disabled)', '')) AS label
                          FROM tasks t JOIN users a ON a.id = t.assigned_to WHERE $tc ORDER BY a.full_name");
    $s->execute($tp);
    $employees = $s->fetchAll(PDO::FETCH_KEY_PAIR);
    return ['projects' => $projects, 'employees' => $employees];
}

/**
 * Validates the filters from $input (normally $_GET).
 * @return array{values:array,errors:array,taskCond:string,taskParams:array,projectId:int}
 *   taskCond / taskParams: scope + date + employee conditions on alias t (WITHOUT the project filter)
 */
function report_filters(array $u, array $input, array $options): array
{
    $v = ['from' => '', 'to' => '', 'project' => '', 'employee' => ''];
    foreach ($v as $k => $_) {
        $raw = $input[$k] ?? '';
        $v[$k] = is_string($raw) ? trim($raw) : '';
    }
    $errors = [];

    if ($v['from'] !== '' && !valid_date($v['from'])) $errors['from'] = 'Enter a valid "from" date.';
    if ($v['to'] !== '' && !valid_date($v['to'])) $errors['to'] = 'Enter a valid "to" date.';
    if (!$errors && $v['from'] !== '' && $v['to'] !== '' && $v['from'] > $v['to']) {
        $errors['to'] = 'The "to" date cannot be before the "from" date.';
    }
    if ($v['project'] !== '' && (!ctype_digit($v['project']) || !isset($options['projects'][(int)$v['project']]))) {
        $errors['project'] = 'Choose a project from the list.';
    }
    if ($v['employee'] !== '' && (!ctype_digit($v['employee']) || !isset($options['employees'][(int)$v['employee']]))) {
        $errors['employee'] = 'Choose an employee from the list.';
    }

    [$cond, $params] = task_scope($u);
    $where = [$cond];
    if (!isset($errors['from']) && $v['from'] !== '') { $where[] = 't.deadline >= ?'; $params[] = $v['from']; }
    if (!isset($errors['to']) && $v['to'] !== '')     { $where[] = 't.deadline <= ?'; $params[] = $v['to']; }
    if (!isset($errors['employee']) && $v['employee'] !== '') { $where[] = 't.assigned_to = ?'; $params[] = (int)$v['employee']; }

    return [
        'values' => $v, 'errors' => $errors,
        'taskCond' => implode(' AND ', $where), 'taskParams' => $params,
        'projectId' => (!isset($errors['project']) && $v['project'] !== '') ? (int)$v['project'] : 0,
    ];
}

const REPORT_COUNTS_SQL = "COUNT(t.id) AS total,
    COALESCE(SUM(t.status = 'completed'), 0)   AS completed,
    COALESCE(SUM(t.status = 'pending'), 0)     AS pending,
    COALESCE(SUM(t.status = 'in_progress'), 0) AS in_progress,
    COALESCE(SUM(t.status = 'submitted'), 0)   AS submitted,
    COALESCE(SUM(t.status = 'on_hold'), 0)     AS on_hold,
    COALESCE(SUM(" . SQL_OVERDUE . "), 0)      AS overdue";

/** Overall numbers for the filtered tasks. */
function report_summary(array $f): array
{
    $cond = $f['taskCond']; $params = $f['taskParams'];
    if ($f['projectId']) { $cond .= ' AND t.project_id = ?'; $params[] = $f['projectId']; }
    $s = db()->prepare('SELECT ' . REPORT_COUNTS_SQL . " FROM tasks t WHERE $cond");
    $s->execute($params);
    return array_map('intval', $s->fetch());
}

/** One row per assigned employee (only people who have matching tasks). */
function report_by_employee(array $f): array
{
    $cond = $f['taskCond']; $params = $f['taskParams'];
    if ($f['projectId']) { $cond .= ' AND t.project_id = ?'; $params[] = $f['projectId']; }
    $s = db()->prepare(
        'SELECT a.id, a.full_name, a.status AS user_status, ' . REPORT_COUNTS_SQL . "
           FROM tasks t JOIN users a ON a.id = t.assigned_to
          WHERE $cond GROUP BY a.id, a.full_name, a.status ORDER BY a.full_name"
    );
    $s->execute($params);
    return $s->fetchAll();
}

/** One row per visible project; counts only tasks that match the filters (0 tasks => 0%). */
function report_by_project(array $u, array $f): array
{
    [$pc, $pp] = project_scope($u);
    [$tc, $tp] = task_scope($u, 't2');
    $where = "($pc OR p.id IN (SELECT t2.project_id FROM tasks t2 WHERE $tc))";
    $args = array_merge($f['taskParams'], $pp, $tp);
    if ($f['projectId']) { $where .= ' AND p.id = ?'; $args[] = $f['projectId']; }
    $s = db()->prepare(
        'SELECT p.id, p.name, p.status, m.full_name AS manager_name, ' . REPORT_COUNTS_SQL . "
           FROM projects p
           JOIN users m ON m.id = p.manager_id
           LEFT JOIN tasks t ON t.project_id = p.id AND ({$f['taskCond']})
          WHERE $where GROUP BY p.id, p.name, p.status, m.full_name ORDER BY p.name"
    );
    $s->execute($args);
    return $s->fetchAll();
}

/** Individual tasks for the detailed CSV. */
function report_task_rows(array $f): array
{
    $cond = $f['taskCond']; $params = $f['taskParams'];
    if ($f['projectId']) { $cond .= ' AND t.project_id = ?'; $params[] = $f['projectId']; }
    $s = db()->prepare(
        "SELECT t.id, t.title, p.name AS project_name, a.full_name AS assignee, c.full_name AS creator,
                t.priority, t.status, t.start_date, t.deadline, t.created_at, t.completed_at
           FROM tasks t JOIN projects p ON p.id = t.project_id
           JOIN users a ON a.id = t.assigned_to JOIN users c ON c.id = t.created_by
          WHERE $cond ORDER BY t.deadline ASC, t.id ASC"
    );
    $s->execute($params);
    return $s->fetchAll();
}

// ============================ CSV ============================

/**
 * Makes a value safe for spreadsheets. Text starting with = + - @ (or a tab / carriage return /
 * newline) would be run as a formula by Excel, so a single quote is put in front of it.
 * Integers are written as numbers and are left alone.
 */
function csv_cell(mixed $v): string|int
{
    if (is_int($v)) return $v;
    if ($v === null) return '';
    $s = (string)$v;
    if ($s !== '' && (preg_match('/^[\x00-\x20]*[=+\-@]/', $s) || in_array($s[0], ["\t", "\r", "\n"], true))) {
        return "'" . $s;
    }
    return $s;
}

/** Streams a CSV download (UTF-8 with BOM so Excel shows accented characters correctly) and stops. */
function send_csv(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_cell', $header), ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_cell', $row), ',', '"', '');
    }
    fclose($out);
    exit;
}
