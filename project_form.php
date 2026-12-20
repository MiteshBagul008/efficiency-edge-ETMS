<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/projects.php';

$u = require_role('admin', 'manager');
$pdo = db();
$id = (int)get('id', post('id', '0'));
$editing = $id > 0;
$project = null;
if ($editing) {
    $project = find_project($id, $u);
    if (!$project) { render_error_page(404, 'Project not found', 'This project does not exist or you do not have access to it.'); }
    if (!can_manage_project($u, $project)) { render_error_page(403, 'Access denied', 'Only the administrator or the project manager can edit this project.'); }
} elseif (!is_admin($u)) {
    render_error_page(403, 'Access denied', 'Only an administrator can create projects.');
}

$managers = manager_candidates();
$candidates = member_candidates();
$currentMembers = $editing ? array_column(project_members($id), null, 'id') : [];

$v = [
    'name' => $project['name'] ?? '', 'description' => $project['description'] ?? '',
    'start_date' => $project['start_date'] ?? date('Y-m-d'), 'end_date' => $project['end_date'] ?? '',
    'manager_id' => (string)($project['manager_id'] ?? ''), 'status' => $project['status'] ?? 'planning',
    'members' => array_map('strval', array_keys($currentMembers)),
];
$errors = [];

if (is_post()) {
    require_post();
    $v['name'] = post('name'); $v['description'] = post('description');
    $v['start_date'] = post('start_date'); $v['end_date'] = post('end_date');
    $v['status'] = post('status');
    $v['manager_id'] = is_admin($u) ? post('manager_id') : (string)$project['manager_id'];   // only admin may change the manager
    $postedMembers = $_POST['members'] ?? [];
    $v['members'] = is_array($postedMembers) ? array_values(array_unique(array_map('strval', array_filter($postedMembers, 'is_scalar')))) : [];

    if ($v['name'] === '' || str_len($v['name']) < 2 || str_len($v['name']) > 150) $errors['name'] = 'Enter a project name (2 to 150 characters).';
    if (str_len($v['description']) > 5000) $errors['description'] = 'The description is too long (maximum 5000 characters).';
    if (!valid_date($v['start_date'])) $errors['start_date'] = 'Enter a valid start date.';
    if (!valid_date($v['end_date'])) $errors['end_date'] = 'Enter a valid end date.';
    if (!isset($errors['start_date'], $errors['end_date']) && valid_date($v['start_date']) && valid_date($v['end_date']) && $v['end_date'] < $v['start_date']) {
        $errors['end_date'] = 'The end date cannot be before the start date.';
    }
    if (!isset(PROJECT_STATUSES[$v['status']])) $errors['status'] = 'Choose a status.';

    $mgrId = (int)$v['manager_id'];
    $mgrOk = isset($managers[$mgrId]) || ($editing && $mgrId === (int)$project['manager_id']);   // keeping the current manager is always allowed
    if (!$mgrOk) $errors['manager_id'] = 'Choose an active user with the Manager role.';

    // Team: only active managers/employees may be NEWLY added; existing members can stay.
    $memberIds = [];
    foreach ($v['members'] as $m) {
        if (!ctype_digit($m)) { $errors['members'] = 'Invalid team member selected.'; break; }
        $mi = (int)$m;
        if (!isset($candidates[$mi]) && !isset($currentMembers[$mi])) { $errors['members'] = 'Only active managers and employees can join a team.'; break; }
        $memberIds[$mi] = true;
    }
    if (!isset($errors['members']) && $mgrOk) $memberIds[$mgrId] = true;     // the manager is always a member

    // Members being removed must not have unfinished tasks in this project
    if ($editing && !$errors) {
        $removed = array_diff(array_keys($currentMembers), array_keys($memberIds));
        if ($removed) {
            $in = implode(',', array_fill(0, count($removed), '?'));
            $st = $pdo->prepare("SELECT u.full_name, COUNT(*) n FROM tasks t JOIN users u ON u.id = t.assigned_to
                                  WHERE t.project_id = ? AND t.assigned_to IN ($in) AND t.status <> 'completed' GROUP BY u.id, u.full_name");
            $st->execute(array_merge([$id], array_values($removed)));
            $blocked = $st->fetchAll();
            if ($blocked) {
                $names = implode(', ', array_map(fn($r) => $r['full_name'] . ' (' . $r['n'] . ')', $blocked));
                $errors['members'] = "Cannot remove: still has unfinished tasks in this project - $names. Reassign or complete those tasks first.";
            }
        }
    }
    // Cannot complete a project that still has open tasks
    if ($editing && !$errors && $v['status'] === 'completed') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE project_id = ? AND status <> 'completed'"); $st->execute([$id]);
        if (($n = (int)$st->fetchColumn()) > 0) $errors['status'] = "This project still has $n unfinished task(s). Complete them before marking the project Completed.";
    }

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            if ($editing) {
                $pdo->prepare('UPDATE projects SET name=?, description=?, start_date=?, end_date=?, manager_id=?, status=? WHERE id=?')
                    ->execute([$v['name'], $v['description'] ?: null, $v['start_date'], $v['end_date'], $mgrId, $v['status'], $id]);
                $projectId = $id;
            } else {
                $pdo->prepare('INSERT INTO projects (name, description, start_date, end_date, manager_id, status, created_by) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$v['name'], $v['description'] ?: null, $v['start_date'], $v['end_date'], $mgrId, $v['status'], $u['id']]);
                $projectId = (int)$pdo->lastInsertId();
            }
            $pdo->prepare('DELETE FROM project_members WHERE project_id = ?' . ($memberIds ? ' AND user_id NOT IN (' . implode(',', array_fill(0, count($memberIds), '?')) . ')' : ''))
                ->execute(array_merge([$projectId], array_keys($memberIds)));
            $add = $pdo->prepare('INSERT IGNORE INTO project_members (project_id, user_id) VALUES (?, ?)');
            foreach (array_keys($memberIds) as $uid) $add->execute([$projectId, $uid]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        flash('success', $editing ? 'Project updated.' : 'Project "' . $v['name'] . '" created.');
        redirect('project_view.php?id=' . $projectId);
    }
}

render_header($editing ? 'Edit Project' : 'New Project', 'projects.php');
?>
<div class="card">
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div><?php endif; ?>
  <form method="post" action="<?= e(url('project_form.php' . ($editing ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="<?= field_class($errors, 'name') ?> full">
        <label for="name">Project name <span class="req">*</span></label>
        <input type="text" id="name" name="name" value="<?= e($v['name']) ?>" maxlength="150" required>
        <?= field_error($errors, 'name') ?>
      </div>
      <div class="<?= field_class($errors, 'description') ?> full">
        <label for="description">Description</label>
        <textarea id="description" name="description" maxlength="5000"><?= e($v['description']) ?></textarea>
        <?= field_error($errors, 'description') ?>
      </div>
      <div class="<?= field_class($errors, 'start_date') ?>">
        <label for="start_date">Start date <span class="req">*</span></label>
        <input type="date" id="start_date" name="start_date" value="<?= e($v['start_date']) ?>" required>
        <?= field_error($errors, 'start_date') ?>
      </div>
      <div class="<?= field_class($errors, 'end_date') ?>">
        <label for="end_date">End date <span class="req">*</span></label>
        <input type="date" id="end_date" name="end_date" value="<?= e($v['end_date']) ?>" required>
        <?= field_error($errors, 'end_date') ?>
      </div>
      <div class="<?= field_class($errors, 'manager_id') ?>">
        <label for="manager_id">Project manager <span class="req">*</span></label>
        <?php if (is_admin($u)): ?>
          <?php $mgrOptions = $managers; if ($editing && !isset($mgrOptions[(int)$project['manager_id']])) { $mgrOptions = [(int)$project['manager_id'] => $project['manager_name'] . ' (disabled)'] + $mgrOptions; } ?>
          <select id="manager_id" name="manager_id"><?= select_options($mgrOptions, $v['manager_id'], '-- Select a manager --') ?></select>
          <?php if (!$managers): ?><div class="hint">No active managers exist yet. <a href="<?= e(url('employee_form.php')) ?>">Add a user with the Manager role</a> first.</div><?php endif; ?>
        <?php else: ?>
          <input type="text" value="<?= e($project['manager_name']) ?>" disabled>
          <div class="hint">Only an administrator can change the project manager.</div>
        <?php endif; ?>
        <?= field_error($errors, 'manager_id') ?>
      </div>
      <div class="<?= field_class($errors, 'status') ?>">
        <label for="status">Status</label>
        <select id="status" name="status"><?= select_options(PROJECT_STATUSES, $v['status']) ?></select>
        <?= field_error($errors, 'status') ?>
      </div>
      <div class="<?= field_class($errors, 'members') ?> full">
        <label>Team members</label>
        <div class="member-check">
          <?php
          $list = $candidates;
          foreach ($currentMembers as $mid => $m) { if (!isset($list[$mid])) $list[$mid] = ['full_name' => $m['full_name'] . ' (disabled)', 'role' => $m['role']]; }
          foreach ($list as $mid => $m): ?>
            <label class="check"><input type="checkbox" name="members[]" value="<?= (int)$mid ?>" <?= in_array((string)$mid, $v['members'], true) ? 'checked' : '' ?>>
              <?= e($m['full_name']) ?> <span class="muted small">(<?= e(ROLES[$m['role']]) ?>)</span></label>
          <?php endforeach; ?>
          <?php if (!$list): ?><span class="muted">No active managers or employees yet.</span><?php endif; ?>
        </div>
        <div class="hint">Tasks can only be assigned to team members. The project manager is always part of the team.</div>
        <?= field_error($errors, 'members') ?>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn" type="submit"><?= $editing ? 'Save changes' : 'Create project' ?></button>
      <a class="btn btn-light" href="<?= e(url($editing ? 'project_view.php?id=' . $id : 'projects.php')) ?>">Cancel</a>
    </div>
  </form>
</div>
<?php render_footer();
