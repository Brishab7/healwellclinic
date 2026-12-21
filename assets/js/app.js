// HEALWELL Clinic Management — vanilla JS (no dependencies, works offline)
(function () {
  'use strict';

  // Sidebar toggle (desktop collapse / mobile drawer)
  var toggle = document.getElementById('sidebarToggle');
  var overlay = document.getElementById('sidebarOverlay');
  if (toggle) {
    toggle.addEventListener('click', function () {
      if (window.innerWidth <= 860) {
        document.body.classList.toggle('sidebar-open');
      } else {
        var collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
        try { localStorage.setItem('hw-sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) {}
      }
    });
  }
  if (overlay) {
    overlay.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });
  }

  // Dark / light mode
  var themeBtn = document.getElementById('themeToggle');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('hw-theme', next); } catch (e) {}
    });
  }

  // User dropdown
  var userBtn = document.getElementById('userMenuBtn');
  var dropdown = document.getElementById('userDropdown');
  if (userBtn && dropdown) {
    userBtn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      dropdown.classList.toggle('open');
    });
    document.addEventListener('click', function () { dropdown.classList.remove('open'); });
  }

  // Toast helper (also used by inline page scripts)
  window.hwToast = function (message, type) {
    var wrap = document.getElementById('toastWrap');
    if (!wrap) { return; }
    var el = document.createElement('div');
    el.className = 'toast ' + (type || '');
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(function () { el.remove(); }, 4200);
  };

  // Confirmation modal for forms/buttons with data-confirm
  var modal = document.getElementById('confirmModal');
  var confirmText = document.getElementById('confirmText');
  var confirmOk = document.getElementById('confirmOk');
  var confirmCancel = document.getElementById('confirmCancel');
  var pendingForm = null;
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (form.dataset.confirmed === '1') { return; }
      ev.preventDefault();
      pendingForm = form;
      confirmText.textContent = form.dataset.confirm;
      modal.hidden = false;
    });
  });
  if (confirmOk) {
    confirmOk.addEventListener('click', function () {
      modal.hidden = true;
      if (pendingForm) {
        pendingForm.dataset.confirmed = '1';
        pendingForm.requestSubmit ? pendingForm.requestSubmit() : pendingForm.submit();
        pendingForm = null;
      }
    });
    confirmCancel.addEventListener('click', function () { modal.hidden = true; pendingForm = null; });
    modal.addEventListener('click', function (ev) { if (ev.target === modal) { modal.hidden = true; pendingForm = null; } });
  }

  // Prevent double-submit: disable submit buttons after first click (server also de-duplicates)
  document.querySelectorAll('form[data-guard-submit]').forEach(function (form) {
    form.addEventListener('submit', function () {
      form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
        setTimeout(function () { btn.dataset.label = btn.textContent; btn.disabled = true; btn.textContent = 'Saving…'; }, 0);
      });
    });
  });

  // Back-button (bfcache) restore: re-enable submit buttons disabled by the guard above.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-guard-submit] button[type="submit"]').forEach(function (btn) {
      btn.disabled = false;
      if (btn.dataset.label) { btn.textContent = btn.dataset.label; }
    });
  });

  // Auto age display from DOB inputs: <input type="date" data-age-target="#ageOut">
  document.querySelectorAll('input[data-age-target]').forEach(function (input) {
    var out = document.querySelector(input.dataset.ageTarget);
    function update() {
      if (!input.value || !out) { return; }
      var dob = new Date(input.value + 'T00:00:00');
      var now = new Date();
      var age = now.getFullYear() - dob.getFullYear();
      var m = now.getMonth() - dob.getMonth();
      if (m < 0 || (m === 0 && now.getDate() < dob.getDate())) { age--; }
      out.textContent = age >= 0 ? age + ' years' : 'Invalid date';
    }
    input.addEventListener('change', update);
    update();
  });

  // Client-side image compression toward ~300 KB before upload.
  // Usage: <input type="file" accept="image/*" class="compress-image">
  // PDFs and non-images are uploaded untouched (medical report quality is never forced down).
  document.querySelectorAll('input.compress-image').forEach(function (input) {
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || file.type.indexOf('image/') !== 0 || file.size <= 300 * 1024) { return; }
      var img = new Image();
      var objectUrl = URL.createObjectURL(file);
      img.onload = function () {
        URL.revokeObjectURL(objectUrl);
        var maxSide = 1600;
        var scale = Math.min(1, maxSide / Math.max(img.width, img.height));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * scale);
        canvas.height = Math.round(img.height * scale);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        var quality = 0.82;
        (function tryQuality() {
          canvas.toBlob(function (blob) {
            if (!blob) { return; }
            if (blob.size > 320 * 1024 && quality > 0.45) {
              quality -= 0.12;
              tryQuality();
              return;
            }
            try {
              var compressed = new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
              var dt = new DataTransfer();
              dt.items.add(compressed);
              input.files = dt.files;
              window.hwToast('Photo compressed to ' + Math.round(blob.size / 1024) + ' KB before upload.', 'success');
            } catch (e) { /* older browser: original file uploads, server still validates size */ }
          }, 'image/jpeg', quality);
        })();
      };
      img.src = objectUrl;
    });
  });

  // Invoice item rows: add/remove + live totals (server recalculates everything)
  var itemsBody = document.getElementById('invoiceItems');
  if (itemsBody) {
    var addBtn = document.getElementById('addItemRow');
    function recalc() {
      var subtotal = 0;
      itemsBody.querySelectorAll('tr').forEach(function (row) {
        var qty = parseFloat(row.querySelector('.item-qty').value) || 0;
        var price = parseFloat(row.querySelector('.item-price').value) || 0;
        var line = qty * price;
        row.querySelector('.item-line').textContent = line.toFixed(2);
        subtotal += line;
      });
      var discountPct = parseFloat((document.getElementById('discountPercent') || {}).value) || 0;
      var taxPct = parseFloat((document.getElementById('taxPercent') || {}).value) || 0;
      var fixedEl = document.getElementById('discountAmountInput');
      var discount = fixedEl && fixedEl.value !== ''
        ? Math.min(subtotal, Math.max(0, parseFloat(fixedEl.value) || 0))
        : subtotal * discountPct / 100;
      var tax = (subtotal - discount) * taxPct / 100;
      var total = subtotal - discount + tax;
      var set = function (id, v) { var el = document.getElementById(id); if (el) { el.textContent = v.toFixed(2); } };
      set('sumSubtotal', subtotal); set('sumDiscount', discount); set('sumTax', tax); set('sumTotal', total);
    }
    function bindRow(row) {
      row.querySelectorAll('input,select').forEach(function (el) {
        el.addEventListener('input', recalc);
        el.addEventListener('change', function () {
          if (el.classList.contains('item-service') && el.selectedOptions[0]) {
            var price = el.selectedOptions[0].dataset.price;
            var desc = el.selectedOptions[0].dataset.name;
            if (price !== undefined) { row.querySelector('.item-price').value = price; }
            if (desc) { row.querySelector('.item-desc').value = desc; }
            var sessions = el.selectedOptions[0].dataset.sessions;
            var sessInput = row.querySelector('.item-sessions');
            if (sessInput && sessions) { sessInput.value = sessions; }
          }
          recalc();
        });
      });
      var remove = row.querySelector('.remove-row');
      if (remove) {
        remove.addEventListener('click', function () {
          if (itemsBody.querySelectorAll('tr').length > 1) { row.remove(); recalc(); }
          else { window.hwToast('An invoice needs at least one item.', 'error'); }
        });
      }
    }
    itemsBody.querySelectorAll('tr').forEach(bindRow);
    if (addBtn) {
      addBtn.addEventListener('click', function () {
        var first = itemsBody.querySelector('tr');
        var clone = first.cloneNode(true);
        clone.querySelectorAll('input').forEach(function (i) {
          if (i.classList.contains('item-qty')) { i.value = 1; }
          else if (i.classList.contains('item-sessions')) { i.value = 1; }
          else { i.value = ''; }
        });
        clone.querySelector('select').selectedIndex = 0;
        itemsBody.appendChild(clone);
        bindRow(clone);
        recalc();
      });
    }
    ['discountPercent', 'taxPercent', 'discountAmountInput'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) { el.addEventListener('input', recalc); }
    });
    recalc();
  }

  // Print buttons
  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  // --- PIN upgrade: login/unlock tabs, keypad, bottom nav, idle lock ---
  // Method tabs (Email & password | PIN). Panels are separate forms so CSRF
  // and validation stay server-side per method.
  var loginTabs = document.querySelectorAll('[data-login-tab]');
  if (loginTabs.length) {
    var showPanel = function (name) {
      loginTabs.forEach(function (tab) {
        var active = tab.dataset.loginTab === name;
        tab.classList.toggle('active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      document.querySelectorAll('[data-login-panel]').forEach(function (panel) {
        panel.hidden = panel.dataset.loginPanel !== name;
      });
    };
    loginTabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        showPanel(tab.dataset.loginTab);
        // Remember the front-desk preference on the login page only.
        if (document.querySelector('input[name="pin_user_id"]')) {
          try { localStorage.setItem('hw-login-tab', tab.dataset.loginTab); } catch (e) {}
        }
      });
    });
    // Restore last-used method on login, unless the server just returned an
    // error for a specific method (that panel must stay visible).
    if (document.querySelector('input[name="pin_user_id"]')
        && !document.querySelector('.auth-card .alert-error')) {
      try {
        var savedTab = localStorage.getItem('hw-login-tab');
        if (savedTab === 'pin' || savedTab === 'password') { showPanel(savedTab); }
      } catch (e) {}
    }
  }

  // PIN keypad: feeds the focused [data-pin-input] in the same form
  // (set-PIN page has two: new + confirm). Typing digits also works.
  document.querySelectorAll('form[data-pin-form]').forEach(function (form) {
    var inputs = form.querySelectorAll('[data-pin-input]');
    if (!inputs.length) { return; }
    var activeInput = inputs[0];
    inputs.forEach(function (input) {
      input.addEventListener('focus', function () { activeInput = input; });
      input.addEventListener('input', function () {
        input.value = input.value.replace(/\D/g, '').slice(0, 6);
      });
    });
    form.querySelectorAll('[data-pin-key]').forEach(function (key) {
      key.addEventListener('click', function () {
        // If the active field is full and a later PIN field is empty
        // (confirm), move on to it automatically.
        if (activeInput.value.length >= 6) {
          for (var i = 0; i < inputs.length; i++) {
            if (inputs[i].value.length < 6) { activeInput = inputs[i]; break; }
          }
        }
        var action = key.dataset.pinKey;
        if (action === 'clear') { activeInput.value = ''; }
        else if (action === 'back') { activeInput.value = activeInput.value.slice(0, -1); }
        else if (activeInput.value.length < 6) { activeInput.value += action; }
        activeInput.focus();
      });
    });
  });

  // Mobile bottom nav "More" opens the sidebar drawer.
  var bottomMore = document.getElementById('bottomNavMore');
  if (bottomMore) {
    bottomMore.addEventListener('click', function () {
      document.body.classList.add('sidebar-open');
    });
  }

  // Inactivity screen lock: PIN-protected sessions lock after the interval
  // the server put on <body data-pin-idle-lock="300">. Activity resets it;
  // locking posts the topbar lock form (CSRF included) like the button does.
  var idleSeconds = parseInt(document.body.dataset.pinIdleLock || '0', 10);
  var lockForm = document.getElementById('lockScreenForm');
  if (idleSeconds > 0 && lockForm) {
    var idleTimer = null;
    var lockNow = function () {
      var reason = document.getElementById('lockReason');
      if (reason) { reason.value = 'inactivity'; }
      lockForm.submit();
    };
    var armIdleTimer = function () {
      clearTimeout(idleTimer);
      idleTimer = setTimeout(lockNow, idleSeconds * 1000);
    };
    ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(function (eventName) {
      document.addEventListener(eventName, armIdleTimer, { passive: true });
    });
    armIdleTimer();
  }
})();
