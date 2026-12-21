<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('tasks.view');

$cid = clinic_id();
$user = current_user();
$errors = [];
$pageTitle = 'Tasks & Announcements';
$pageSubtitle = 'Staff tasks with assignees and due dates, plus clinic announcements';
$activeNav = 'tasks';

if (!db_table_exists('staff_tasks') || !db_table_exists('announcements')) {
    include dirname(__DIR__, 2) . '/includes/header.php';
    echo '<div class="alert alert-warning">Task/announcement tables are not installed yet. '
        . 'Ask admin to import <code>database/migration-2026-12-21-advanced.sql</code> (backup first), then reload.</div>';
    include dirname(__DIR__, 2) . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');

    if ($action === 'create_task') {
        if (!can('tasks.manage')) { http_response_code(403); exit('Access denied.'); }
        $title = input('title');
        $assignedTo = (int)($_POST['assigned_to'] ?? 0);
        $assignedRole = input('assigned_role');
        $priority = input('priority', 'normal');
        $due = input('due_date');
        if ($title === '') { $errors[] = 'Task title is required.'; }
        if (($lenErr = too_long('Task title', $title, 190))) { $errors[] = $lenErr; }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) { $errors[] = 'Invalid priority.'; }
        if ($due !== '' && !valid_date($due)) { $errors[] = 'Due date is invalid.'; }
        if ($assignedRole !== '' && !in_array($assignedRole, user_roles(), true)) { $errors[] = 'Invalid assigned role.'; }
        if ($assignedTo > 0 && !q_one('SELECT id FROM users WHERE id = ? AND clinic_id = ? AND is_active = 1', [$assignedTo, $cid])) {
            $errors[] = 'Assigned user was not found.';
        }
        if (!$errors) {
            q('INSERT INTO staff_tasks (clinic_id, title, description, assigned_to, assigned_role, priority, due_date, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $title, input('description') ?: null, $assignedTo ?: null,
                 $assignedTo ? null : ($assignedRole ?: null), $priority, $due ?: null, $user['id']]);
            $taskId = (int)db()->lastInsertId();
            log_activity('create', 'tasks', $taskId, 'Task created: ' . $title);
            if ($assignedTo) {
                notify_user($assignedTo, 'New task: ' . $title, $due ? 'Due ' . fmt_date($due) : '', 'modules/tasks/');
            } elseif ($assignedRole) {
                notify_role($assignedRole, 'New task: ' . $title, $due ? 'Due ' . fmt_date($due) : '', 'modules/tasks/');
            }
            flash('success', 'Task created: ' . $title);
            redirect('modules/tasks/');
        }
    } elseif ($action === 'task_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status = input('status');
        if (!in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'], true)) {
            flash('error', 'Invalid task status.');
            redirect('modules/tasks/');
        }
        $task = q_one('SELECT * FROM staff_tasks WHERE id = ? AND clinic_id = ?', [$id, $cid]);
        if (!$task) { http_response_code(404); exit('Task not found.'); }
        $mine = (int)($task['assigned_to'] ?? 0) === (int)$user['id']
            || (empty($task['assigned_to']) && ($task['assigned_role'] ?? '') === $user['role']);
        if (!can('tasks.manage') && !$mine) {
            http_response_code(403); exit('Access denied: not your task.');
        }
        q('UPDATE staff_tasks SET status = ?,
             completed_at = CASE WHEN ? = \'completed\' THEN NOW() ELSE NULL END,
             completed_by = CASE WHEN ? = \'completed\' THEN ? ELSE NULL END
           WHERE id = ? AND clinic_id = ?',
            [$status, $status, $status, $user['id'], $id, $cid]);
        log_activity('status', 'tasks', $id, 'Task #' . $id . ' -> ' . $status . ': ' . $task['title']);
        flash('success', 'Task marked ' . ucwords(str_replace('_', ' ', $status)) . '.');
        redirect('modules/tasks/');
    } elseif ($action === 'create_announcement') {
        if (!can('announcements.manage')) { http_response_code(403); exit('Access denied.'); }
        $title = input('ann_title');
        $audience = input('audience_role');
        if ($title === '' || input('ann_body') === '') { $errors[] = 'Announcement title and message are required.'; }
        if (($lenErr = too_long('Announcement title', $title, 190))) { $errors[] = $lenErr; }
        if ($audience !== '' && !in_array($audience, user_roles(), true)) { $errors[] = 'Invalid audience role.'; }
        foreach (['starts_on', 'ends_on'] as $key) {
            if (input($key) !== '' && !valid_date(input($key))) { $errors[] = 'Announcement date is invalid.'; }
        }
        if (!$errors) {
            q('INSERT INTO announcements (clinic_id, title, body, audience_role, is_pinned, starts_on, ends_on, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$cid, $title, input('ann_body'), $audience ?: null, !empty($_POST['is_pinned']) ? 1 : 0,
                 input('starts_on') ?: null, input('ends_on') ?: null, $user['id']]);
            log_activity('create', 'announcements', (int)db()->lastInsertId(), 'Announcement: ' . $title);
            if ($audience) {
                notify_role($audience, 'Announcement: ' . $title, '', 'modules/tasks/');
            } else {
                foreach (user_roles() as $role) {
                    notify_role($role, 'Announcement: ' . $title, '', 'modules/tasks/');
                }
            }
            flash('success', 'Announcement published.');
            redirect('modules/tasks/');
        }
    } elseif ($action === 'toggle_announcement') {
        if (!can('announcements.manage')) { http_response_code(403); exit('Access denied.'); }
        $id = (int)($_POST['id'] ?? 0);
        q('UPDATE announcements SET is_active = 1 - is_active WHERE id = ? AND clinic_id = ?', [$id, $cid]);
        log_activity('update', 'announcements', $id, 'Announcement #' . $id . ' visibility toggled');
        flash('success', 'Announcement visibility updated.');
        redirect('modules/tasks/');
    }
}

$filter = input('filter', 'open');
if (!in_array($filter, ['open', 'mine', 'done', 'all'], true)) { $filter = 'open'; }
$where = ['t.clinic_id = ?'];
$params = [$cid];
if ($filter === 'open') {
    $where[] = "t.status IN ('pending','in_progress')";
} elseif ($filter === 'done') {
    $where[] = "t.status IN ('completed','cancelled')";
} elseif ($filter === 'mine') {
    $where[] = '(t.assigned_to = ? OR (t.assigned_to IS NULL AND t.assigned_role = ?))';
    $params[] = $user['id'];
    $params[] = $user['role'];
}
$tasks = q_all(
    "SELECT t.*, ua.name AS assignee_name, uc.name AS creator_name
     FROM staff_tasks t
     LEFT JOIN users ua ON ua.id = t.assigned_to
     LEFT JOIN users uc ON uc.id = t.created_by
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(t.status,'in_progress','pending','completed','cancelled'),
              FIELD(t.priority,'urgent','high','normal','low'), t.due_date IS NULL, t.due_date, t.id DESC
     LIMIT 200",
    $params
);
$announcements = active_announcements(20);
$allAnnouncements = can('announcements.manage')
    ? q_all('SELECT a.*, u.name AS author FROM announcements a LEFT JOIN users u ON u.id = a.created_by
             WHERE a.clinic_id = ? ORDER BY a.is_pinned DESC, a.id DESC LIMIT 50', [$cid])
    : $announcements;
$users = q_all('SELECT id, name, role FROM users WHERE clinic_id = ? AND is_active = 1 ORDER BY name', [$cid]);

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($announcements && can('announcements.view')): ?>
<div class="card">
  <h2>Announcements</h2>
  <ul class="list-rows">
  <?php foreach ($announcements as $a): ?>
    <li><span><strong><?= !empty($a['is_pinned']) ? '📌 ' : '' ?><?= e($a['title']) ?></strong><br>
      <span class="muted"><?= nl2br(e($a['body'])) ?></span><br>
      <span class="muted small"><?= e($a['author'] ?: '') ?> · <?= e(fmt_date(substr((string)$a['created_at'], 0, 10))) ?><?= $a['ends_on'] ? ' · until ' . e(fmt_date($a['ends_on'])) : '' ?></span></span></li>
  <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><h2>Tasks</h2>
      <span class="row-actions">
        <?php foreach (['open' => 'Open', 'mine' => 'Mine', 'done' => 'Done', 'all' => 'All'] as $k => $label): ?>
          <a class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-ghost' ?>" href="?filter=<?= $k ?>"><?= $label ?></a>
        <?php endforeach; ?>
      </span></div>
    <?php if (!$tasks): ?><div class="empty-state"><h2>No tasks here</h2><p>Nothing matches this filter.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Task</th><th>Assigned</th><th>Due</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($tasks as $t):
          $mine = (int)($t['assigned_to'] ?? 0) === (int)$user['id']
              || (empty($t['assigned_to']) && ($t['assigned_role'] ?? '') === $user['role']); ?>
        <tr>
          <td><strong><?= e($t['title']) ?></strong> <?= status_badge($t['priority']) ?>
            <?php if ($t['description']): ?><br><span class="muted small"><?= e($t['description']) ?></span><?php endif; ?></td>
          <td><?= e($t['assignee_name'] ?: ($t['assigned_role'] ? role_label($t['assigned_role']) . ' (role)' : 'Anyone')) ?></td>
          <td class="nowrap"><?= e(fmt_date($t['due_date'])) ?>
            <?php if ($t['due_date'] && $t['due_date'] < date('Y-m-d') && in_array($t['status'], ['pending', 'in_progress'], true)): ?>
              <br><span class="badge badge-danger">Overdue</span><?php endif; ?></td>
          <td><?= status_badge($t['status'] === 'in_progress' ? 'in_progress_task' : $t['status']) ?></td>
          <td>
            <?php if (can('tasks.manage') || $mine): ?>
            <form method="post" style="display:flex;gap:5px">
              <?= csrf_field() ?><input type="hidden" name="action" value="task_status">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <select name="status" aria-label="Task status">
                <?php foreach (['pending', 'in_progress', 'completed', 'cancelled'] as $s): ?>
                  <option value="<?= $s ?>" <?= $t['status'] === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-sm btn-teal" type="submit">Set</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <div>
    <?php if (can('tasks.manage')): ?>
    <div class="card">
      <h2>Create task</h2>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><input type="hidden" name="action" value="create_task">
        <div class="field"><label>Title *</label><input name="title" required maxlength="190" placeholder="e.g. Call patients with dues over 30 days"></div>
        <div class="field"><label>Details</label><textarea name="description" rows="2"></textarea></div>
        <div class="form-grid">
          <div class="field"><label>Assign to user</label>
            <select name="assigned_to"><option value="0">— Or assign to a role below —</option>
              <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u['id'] ?>"><?= e($u['name']) ?> (<?= e(role_label($u['role'])) ?>)</option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Or assign to role</label>
            <select name="assigned_role"><option value="">— Anyone —</option>
              <?php foreach (user_roles() as $role): ?>
                <option value="<?= $role ?>"><?= e(role_label($role)) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Priority</label>
            <select name="priority">
              <?php foreach (['low', 'normal', 'high', 'urgent'] as $p): ?>
                <option value="<?= $p ?>" <?= $p === 'normal' ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Due date</label><input type="date" name="due_date"></div>
        </div>
        <button class="btn btn-primary" type="submit">Create task</button>
      </form>
    </div>
    <?php endif; ?>

    <?php if (can('announcements.manage')): ?>
    <div class="card">
      <h2>Publish announcement</h2>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?><input type="hidden" name="action" value="create_announcement">
        <div class="field"><label>Title *</label><input name="ann_title" required maxlength="190"></div>
        <div class="field"><label>Message *</label><textarea name="ann_body" rows="3" required></textarea></div>
        <div class="form-grid">
          <div class="field"><label>Audience</label>
            <select name="audience_role"><option value="">Everyone</option>
              <?php foreach (user_roles() as $role): ?>
                <option value="<?= $role ?>"><?= e(role_label($role)) ?> only</option>
              <?php endforeach; ?></select></div>
          <div class="field"><label>Show from</label><input type="date" name="starts_on"></div>
          <div class="field"><label>Show until</label><input type="date" name="ends_on"></div>
        </div>
        <label class="checkline mb"><input type="checkbox" name="is_pinned" value="1"> Pin to top</label>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Publish</button></div>
      </form>
      <?php if ($allAnnouncements): ?>
      <h3 class="mt">All announcements (admin)</h3>
      <ul class="list-rows">
      <?php foreach ($allAnnouncements as $a): ?>
        <li><span><strong><?= e($a['title']) ?></strong> <?= status_badge($a['is_active'] ? 'active' : 'inactive') ?><br>
          <span class="muted small"><?= $a['audience_role'] ? e(role_label($a['audience_role'])) . ' only' : 'Everyone' ?></span></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_announcement">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= $a['is_active'] ? 'Hide' : 'Show' ?></button></form></li>
      <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
