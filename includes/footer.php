    </main>
    <footer class="app-footer">
      <span>HEALWELL Clinic Management System</span>
      <span><?= e(setting('clinic_name', 'HealWell')) ?> · <?= e(date('d M Y')) ?></span>
    </footer>
  </div>
</div>

<?php
// Mobile bottom navigation (phones): the five everyday destinations the
// signed-in role can open, plus "More" which opens the full sidebar drawer.
$bottomNav = [
    ['dashboard', 'Home', 'modules/dashboard/', 'dashboard.view'],
    ['patients', 'Patients', 'modules/patients/', 'patients.view'],
    ['appointments', 'Visits', 'modules/appointments/', 'appointments.view'],
    ['queue', 'Queue', 'modules/queue/', 'queue.view'],
    ['billing', 'Billing', 'modules/billing/', 'billing.view'],
];
?>
<nav class="bottom-nav" aria-label="Quick navigation">
  <?php foreach ($bottomNav as [$key, $label, $path, $perm]): ?>
    <?php if (can($perm)): ?>
      <a href="<?= e(url($path)) ?>" class="bottom-nav-link<?= ($activeNav ?? '') === $key ? ' active' : '' ?>">
        <?= function_exists('nav_icon') ? nav_icon($key) : '' ?><span><?= e($label) ?></span>
      </a>
    <?php endif; ?>
  <?php endforeach; ?>
  <button type="button" class="bottom-nav-link" id="bottomNavMore" aria-label="Open full menu">
    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>More</span>
  </button>
</nav>

<div class="modal-backdrop" id="confirmModal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
    <h3 id="confirmTitle">Are you sure?</h3>
    <p id="confirmText">This action cannot be undone.</p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="confirmCancel">Cancel</button>
      <button type="button" class="btn btn-danger" id="confirmOk">Yes, continue</button>
    </div>
  </div>
</div>
<div class="toast-wrap" id="toastWrap" aria-live="polite"></div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
