<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/tasks.php';

$u = require_role('admin', 'manager');
$pdo = db();
$id = (int)get('id', post('id', '0'));
$editing = $id > 0;
$task = null;
if ($editing) {
    $task = find_task_for_user($id, $u);
    if (!$task) { render_error_page(404, 'Task not found', 'This task does not exist or you do not have access to it.'); }
    if (!can_manage_task($u, $task)) { render_error_page(403, 'Access denied', 'Only the project manager or an administrator can edit this task.'); }
}

$projects = $editing ? [(int)$task['project_id'] => $task['project_name']] : creatable_projects($u);
$v = [
    'project_id' => (string)($task['project_id'] ?? get('project_id')),
    'title' => $task['title'] ?? '', 'description' => $task['description'] ?? '',
    'assigned_to' => (string)($task['assigned_to'] ?? ''), 'start_date' => $task['start_date'] ?? date('Y-m-d'),
    'deadline' => $task['deadline'] ?? '', 'priority' => $task['priority'] ?? 'medium',
];
$errors = [];

if (is_post()) {
    require_post();
    $v = [
        'project_id' => $editing ? (string)$task['project_id'] : post('project_id'),
        'title' => post('title'), 'description' => post('description'), 'assigned_to' => post('assigned_to'),
        'start_date' => post('start_date'), 'deadline' => post('deadline'), 'priority' => post('priority'),
    ];
    $projectId = (int)$v['project_id'];
    $members = [];
    if ($editing && $task['status'] === 'completed') {
        $errors['general'] = 'A completed task cannot be edited. Reopen it first (from the task page).';
    }
    if (!isset($projects[$projectId])) {
        $errors['project_id'] = 'Choose one of your projects.';
    } else {
        $members = assignable_members($projectId);
    }
    if ($v['title'] === '' || str_len($v['title']) < 2 || str_len($v['title']) > 200) $errors['title'] = 'Enter a task title (2 to 200 characters).';
    if (str_len($v['description']) > 5000) $errors['description'] = 'The description is too long (maximum 5000 characters).';
    $assignee = (int)$v['assigned_to'];
    if (!isset($errors['project_id']) && (!ctype_digit($v['assigned_to']) || !isset($members[$assignee]))) {
        $errors['assigned_to'] = 'Choose an active member of this project.';
    }
    if (!valid_date($v['start_date'])) $errors['start_date'] = 'Enter a valid start date.';
    if (!valid_date($v['deadline'])) $errors['deadline'] = 'Enter a valid deadline.';
    if (!isset($errors['start_date']) && !isset($errors['deadline'])) {
        if ($v['deadline'] < $v['start_date']) $errors['deadline'] = 'The deadline cannot be before the start date.';
        elseif ((!$editing || $v['deadline'] !== $task['deadline']) && $v['deadline'] < date('Y-m-d')) $errors['deadline'] = 'The deadline cannot be in the past.';
    }
    if (!isset(PRIORITIES[$v['priority']])) $errors['priority'] = 'Choose a priority.';

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            if ($editing) {
                // Re-read with a lock so concurrent edits/status changes cannot be lost
                $lock = $pdo->prepare('SELECT * FROM tasks WHERE id = ? FOR UPDATE'); $lock->execute([$id]);
                $cur = $lock->fetch();
                if (!$cur || $cur['status'] === 'completed') { throw new RuntimeException('locked-completed'); }
                $changes = [];
                foreach (['title' => 'title', 'description' => 'description', 'start_date' => 'start date', 'deadline' => 'deadline', 'priority' => 'priority'] as $col => $label) {
                    $new = $v[$col];
                    if ((string)$cur[$col] !== $new) $changes[$col] = [$label, (string)$cur[$col], $new];
                }
                $reassigned = (int)$cur['assigned_to'] !== $assignee;
                $newStatus = $cur['status'];
                if ($reassigned && in_array($cur['status'], ['in_progress', 'submitted', 'on_hold'], true)) $newStatus = 'pending';
                $pdo->prepare('UPDATE tasks SET title=?, description=?, assigned_to=?, start_date=?, deadline=?, priority=?, status=? WHERE id=?')
                    ->execute([$v['title'], $v['description'] ?: null, $assignee, $v['start_date'], $v['deadline'], $v['priority'], $newStatus, $id]);
                foreach ($changes as $col => [$label, $old, $new]) {
                    $show = fn($x) => $col === 'description' ? mb_substr($x, 0, 80) : $x;
                    log_activity($pdo, $id, (int)$u['id'], 'updated', $show($old), $show($new), "Changed $label");
                }
                if ($reassigned) {
                    $names = $pdo->prepare('SELECT id, full_name FROM users WHERE id IN (?, ?)'); $names->execute([$cur['assigned_to'], $assignee]);
                    $nm = $names->fetchAll(PDO::FETCH_KEY_PAIR);
                    $logId = log_activity($pdo, $id, (int)$u['id'], 'reassigned', $nm[$cur['assigned_to']] ?? '', $nm[$assignee] ?? '', 'Task reassigned');
                    if ($newStatus !== $cur['status']) log_activity($pdo, $id, (int)$u['id'], 'status_changed', TASK_STATUSES[$cur['status']], TASK_STATUSES[$newStatus], 'Reset because the task was reassigned');
                    if ($assignee !== (int)$u['id']) notify($pdo, $assignee, $id, 'task_reassigned', 'Task "' . $v['title'] . '" was assigned to you.', "task_reassigned_to:$id:$logId");
                    if ((int)$cur['assigned_to'] !== (int)$u['id']) notify($pdo, (int)$cur['assigned_to'], $id, 'task_reassigned', 'Task "' . $v['title'] . '" was reassigned to someone else.', "task_reassigned_from:$id:$logId");
                }
                $pdo->commit();
                flash('success', $changes || $reassigned ? 'Task updated.' : 'No changes were made.');
                redirect('task_view.php?id=' . $id);
            }
            $pdo->prepare('INSERT INTO tasks (project_id, title, description, assigned_to, created_by, start_date, deadline, priority, status) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$projectId, $v['title'], $v['description'] ?: null, $assignee, $u['id'], $v['start_date'], $v['deadline'], $v['priority'], 'pending']);
            $newId = (int)$pdo->lastInsertId();
            $logId = log_activity($pdo, $newId, (int)$u['id'], 'created', null, 'Pending', 'Task created and assigned to ' . $members[$assignee]['name']);
            if ($assignee !== (int)$u['id']) notify($pdo, $assignee, $newId, 'task_assigned', 'New task assigned to you: "' . $v['title'] . '" (due ' . fmt_date($v['deadline']) . ').', "task_assigned:$newId:$logId");
            $pdo->commit();
            flash('success', 'Task created and assigned to ' . $members[$assignee]['name'] . '.');
            redirect('task_view.php?id=' . $newId);
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            $errors['general'] = 'A completed task cannot be edited. Reopen it first (from the task page).';
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
}

// members per project for the "Assign to" list
$membersByProject = [];
foreach (array_keys($projects) as $pid) {
    $membersByProject[$pid] = [];
    foreach (assignable_members((int)$pid) as $mid => $m) $membersByProject[$pid][] = ['id' => (int)$mid, 'name' => $m['name'], 'role' => ROLES[$m['role']]];
}
$currentMembers = $v['project_id'] !== '' && isset($membersByProject[(int)$v['project_id']]) ? $membersByProject[(int)$v['project_id']] : [];

render_header($editing ? 'Edit Task' : 'New Task', 'tasks.php');
?>
<?php if (!$projects): ?>
  <div class="empty"><strong>No project available</strong>
    <?= is_admin($u) ? 'Create a project (and add team members) before adding tasks.' : 'You are not the manager of any open project yet. Ask an administrator to assign you as a project manager.' ?>
    <p><a class="btn" href="<?= e(url('projects.php')) ?>">Go to projects</a></p></div>
<?php else: ?>
<div class="card">
  <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= isset($errors['general']) ? e($errors['general']) : 'Please fix the highlighted fields below.' ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('task_form.php' . ($editing ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="project_id" value="<?= (int)$task['project_id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="<?= field_class($errors, 'title') ?> full">
        <label for="title">Task title <span class="req">*</span></label>
        <input type="text" id="title" name="title" value="<?= e($v['title']) ?>" maxlength="200" required>
        <?= field_error($errors, 'title') ?>
      </div>
      <div class="<?= field_class($errors, 'description') ?> full">
        <label for="description">Description</label>
        <textarea id="description" name="description" maxlength="5000"><?= e($v['description']) ?></textarea>
        <?= field_error($errors, 'description') ?>
      </div>
      <div class="<?= field_class($errors, 'project_id') ?>">
        <label for="project_id">Project <span class="req">*</span></label>
        <select id="project_id" <?= $editing ? 'disabled' : 'name="project_id"' ?>><?= select_options($projects, $v['project_id'], $editing ? '' : '-- Select a project --') ?></select>
        <?= $editing ? '<div class="hint">The project cannot be changed after creation.</div>' : '' ?>
        <?= field_error($errors, 'project_id') ?>
      </div>
      <div class="<?= field_class($errors, 'assigned_to') ?>">
        <label for="assigned_to">Assign to <span class="req">*</span></label>
        <select id="assigned_to" name="assigned_to" data-selected="<?= e($v['assigned_to']) ?>">
          <option value="">-- Select employee --</option>
          <?php foreach ($currentMembers as $m): ?>
            <option value="<?= (int)$m['id'] ?>" <?= (string)$m['id'] === $v['assigned_to'] ? 'selected' : '' ?>><?= e($m['name'] . ' (' . $m['role'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <div class="hint">Only members of the selected project are listed.</div>
        <?= field_error($errors, 'assigned_to') ?>
      </div>
      <div class="<?= field_class($errors, 'start_date') ?>">
        <label for="start_date">Start date <span class="req">*</span></label>
        <input type="date" id="start_date" name="start_date" value="<?= e($v['start_date']) ?>" required>
        <?= field_error($errors, 'start_date') ?>
      </div>
      <div class="<?= field_class($errors, 'deadline') ?>">
        <label for="deadline">Deadline <span class="req">*</span></label>
        <input type="date" id="deadline" name="deadline" value="<?= e($v['deadline']) ?>" required>
        <?= field_error($errors, 'deadline') ?>
      </div>
      <div class="<?= field_class($errors, 'priority') ?>">
        <label for="priority">Priority</label>
        <select id="priority" name="priority"><?= select_options(PRIORITIES, $v['priority']) ?></select>
        <?= field_error($errors, 'priority') ?>
      </div>
    </div>
    <script type="application/json" id="project-members-data"><?= json_encode($membersByProject, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <div class="form-actions">
      <button class="btn" type="submit"><?= $editing ? 'Save changes' : 'Create task' ?></button>
      <a class="btn btn-light" href="<?= e(url($editing ? 'task_view.php?id=' . $id : 'tasks.php')) ?>">Cancel</a>
    </div>
  </form>
</div>
<?php endif; ?>
<?php render_footer();
