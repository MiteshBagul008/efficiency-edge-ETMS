<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scope.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/projects.php';

$u = require_login();
$pdo = db();
[$cond, $params] = project_scope($u);

$q = get('q'); $status = get('status'); $mgr = get('manager');
$where = [$cond]; $args = $params;
if ($q !== '') { $where[] = "(p.name LIKE ? ESCAPE '|' OR p.description LIKE ? ESCAPE '|')"; $args[] = like_param($q); $args[] = like_param($q); }
if (isset(PROJECT_STATUSES[$status])) { $where[] = 'p.status = ?'; $args[] = $status; } else { $status = ''; }
if (is_admin($u) && ctype_digit($mgr) && $mgr !== '') { $where[] = 'p.manager_id = ?'; $args[] = (int)$mgr; } else { $mgr = ''; }
$w = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM projects p WHERE $w"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn());
$stmt = $pdo->prepare(
    "SELECT p.*, m.full_name AS manager_name,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id) AS total_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = 'completed') AS done_tasks,
            (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS member_count
       FROM projects p JOIN users m ON m.id = p.manager_id
      WHERE $w ORDER BY p.created_at DESC, p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}"
);
$stmt->execute($args);
$projects = $stmt->fetchAll();
$filtered = ($q !== '' || $status !== '' || $mgr !== '');

render_header('Projects', 'projects.php');
?>
<?php if (is_admin($u)): ?>
<div class="page-actions"><a class="btn" href="<?= e(url('project_form.php')) ?>"><?= icon('plus') ?> New Project</a></div>
<?php endif; ?>

<form class="filters" method="get" action="<?= e(url('projects.php')) ?>">
  <div class="field grow"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Project name or description"></div>
  <div class="field"><label for="status">Status</label><select id="status" name="status"><?= select_options(PROJECT_STATUSES, $status, 'All statuses') ?></select></div>
  <?php if (is_admin($u)): ?>
  <div class="field"><label for="manager">Manager</label><select id="manager" name="manager"><?= select_options(db()->query("SELECT DISTINCT u.id, u.full_name FROM users u JOIN projects p ON p.manager_id = u.id ORDER BY u.full_name")->fetchAll(PDO::FETCH_KEY_PAIR), $mgr, 'All managers') ?></select></div>
  <?php endif; ?>
  <div class="actions"><button class="btn" type="submit">Filter</button><a class="btn btn-light" href="<?= e(url('projects.php')) ?>">Reset</a></div>
</form>

<?php if (!$projects): ?>
  <div class="empty"><strong><?= $filtered ? 'No projects match your search' : 'No projects yet' ?></strong>
    <?php if ($filtered): ?>Try different filters.
    <?php elseif (is_admin($u)): ?>Click "New Project" to create the first one.
    <?php else: ?>You will see projects here once you are added to a team.<?php endif; ?></div>
<?php else: ?>
  <p class="result-count"><?= $pg['total'] ?> project<?= $pg['total'] === 1 ? '' : 's' ?> found</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Project</th><th>Manager</th><th>Dates</th><th>Status</th><th>Progress</th><th>Team</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($projects as $p): $pct = progress_percent((int)$p['total_tasks'], (int)$p['done_tasks']); ?>
      <tr>
        <td><a href="<?= e(url('project_view.php?id=' . (int)$p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a></td>
        <td><?= e($p['manager_name']) ?></td>
        <td class="nowrap"><?= e(fmt_date($p['start_date'])) ?> &ndash; <?= e(fmt_date($p['end_date'])) ?></td>
        <td><?= project_badge($p['status']) ?></td>
        <td class="nowrap"><?php if ((int)$p['total_tasks'] === 0): ?><span class="muted small">No tasks yet</span><?php else: ?><?= progress_bar($pct) ?> <span class="muted small">(<?= (int)$p['done_tasks'] ?>/<?= (int)$p['total_tasks'] ?>)</span><?php endif; ?></td>
        <td><?= (int)$p['member_count'] ?></td>
        <td class="actions">
          <a class="btn btn-light btn-sm" href="<?= e(url('project_view.php?id=' . (int)$p['id'])) ?>">Open</a>
          <?php if (can_manage_project($u, $p)): ?><a class="btn btn-light btn-sm" href="<?= e(url('project_form.php?id=' . (int)$p['id'])) ?>">Edit</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= render_pagination($pg) ?>
<?php endif; ?>
<?php render_footer();
