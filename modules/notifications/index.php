<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('notifications.view');
$cid = clinic_id();
$user = current_user();

// Persistent notifications: mark one / all as read (own rows only, server-checked).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (db_table_exists('user_notifications')) {
        if (input('action') === 'read_all') {
            q('UPDATE user_notifications SET is_read = 1, read_at = NOW() WHERE clinic_id = ? AND user_id = ? AND is_read = 0',
                [$cid, $user['id']]);
            flash('success', 'All notifications marked as read.');
        } elseif (input('action') === 'read_one') {
            q('UPDATE user_notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND clinic_id = ? AND user_id = ?',
                [(int)($_POST['id'] ?? 0), $cid, $user['id']]);
        }
    }
    redirect('modules/notifications/');
}
$persistent = db_table_exists('user_notifications')
    ? q_all('SELECT * FROM user_notifications WHERE clinic_id = ? AND user_id = ? ORDER BY is_read ASC, id DESC LIMIT 50',
        [$cid, $user['id']])
    : [];
$unread = unread_notifications_count();
$items = notifications_list(50);
$pageTitle = 'Notification Centre';
$pageSubtitle = 'Your notifications (read/unread) plus live alerts from real clinic data';
$activeNav = 'notifications';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php if ($persistent): ?>
<div class="card">
  <div class="card-head"><h2>Your notifications <?= $unread ? '(' . $unread . ' unread)' : '' ?></h2>
    <?php if ($unread): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
      <button class="btn btn-sm btn-ghost" type="submit">Mark all read</button></form>
    <?php endif; ?></div>
  <ul class="list-rows">
  <?php foreach ($persistent as $n): ?>
    <li>
      <span><?= status_badge($n['is_read'] ? 'read' : 'unread') ?> <strong><?= e($n['title']) ?></strong><br>
        <span class="muted"><?= e($n['body'] ?: '') ?></span><br>
        <span class="muted small"><?= e(date('d M Y h:i A', strtotime($n['created_at']))) ?></span></span>
      <span class="row-actions">
        <?php if (!empty($n['link'])): ?><a class="btn btn-sm btn-ghost" href="<?= e(url($n['link'])) ?>">Open</a><?php endif; ?>
        <?php if (!$n['is_read']): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_one">
          <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
          <button class="btn btn-sm btn-teal" type="submit">Mark read</button></form>
        <?php endif; ?>
      </span>
    </li>
  <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
<div class="card">
  <h2>Live alerts</h2>
  <?php if (!$items): ?>
    <div class="empty-state"><h2>All clear</h2><p>No upcoming appointments, pending payments or follow-ups need attention right now.</p></div>
  <?php else: ?>
    <ul class="list-rows">
    <?php foreach ($items as $n): ?>
      <li>
        <span><span class="badge badge-<?= e($n['type'] === 'danger' ? 'danger' : ($n['type'] === 'warning' ? 'warning' : 'info')) ?>"><?= e($n['title']) ?></span><br>
          <span class="muted"><?= e($n['body']) ?></span></span>
        <a class="btn btn-sm btn-ghost" href="<?= e(url($n['link'])) ?>">Open</a>
      </li>
    <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <p class="muted small mt">SMS / WhatsApp reminders are Phase 3 and need an official provider account (e.g. WhatsApp Business API).
  This centre never claims a message was sent — it only shows what needs attention inside the clinic.</p>
</div>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
