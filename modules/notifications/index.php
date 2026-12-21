<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_perm('notifications.view');
$items = notifications_list(50);
$pageTitle = 'Notification Centre';
$pageSubtitle = 'Live from real data: upcoming/cancelled appointments, pending payments, treatment follow-ups';
$activeNav = 'notifications';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card">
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
