    </main>
    <footer class="app-footer">
      <span>HEALWELL Clinic Management System</span>
      <span><?= e(setting('clinic_name', 'HealWell')) ?> · <?= e(date('d M Y')) ?></span>
    </footer>
  </div>
</div>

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
