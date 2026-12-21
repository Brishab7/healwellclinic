# HEALWELL Clinic Management — Test Checklist

## What was actually tested in the build environment

| Check | Result |
|---|---|
| PHP CLI lint (`php -l`) | **Not run — PHP is not installed in the build environment.** An `apt-get install php-cli php-mysql mariadb-server` attempt was made; package download hung on the network and was stopped. No PHP execution is claimed. |
| Live MySQL install / smoke test | **Not run** — no MySQL/MariaDB available in the build environment (same reason). Schema/seed were reviewed statically (17 tables, FK order, statement splitting used by setup.php). |
| JavaScript syntax | ✅ `node --check assets/js/app.js` passed (Node v24). |
| PHP structural check | ✅ All 45 PHP files: brace/paren/bracket balance verified with a quote/comment-aware tokenizer. |
| CSRF coverage | ✅ Static scan: every `method="post"` form includes a CSRF field. |
| Permission coverage | ✅ Static scan: every module page calls `require_perm()`/`require_login()`. |
| Link targets | ✅ Static scan: all 33 internal `url()` targets exist on disk. |
| SQL injection pattern scan | ✅ No direct `$_GET/$_POST` interpolation into SQL found; queries use PDO prepared statements (clinic_id scoping reviewed per module). |
| Manual code review | ✅ Insert column/placeholder counts reviewed; one session-insert count bug found and fixed; doctor record-scoping added to dashboard/documents lists. |

**Therefore: first real run must happen on Brishab's XAMPP using the checklist below.
Do not enter real patient data until the XAMPP pilot passes and production hosting is ready.**

## XAMPP pilot checklist (tick each)

### Install & auth
- [ ] Copy folder to `htdocs/healwell`, start Apache+MySQL, open `setup.php`
- [ ] Installer creates DB/tables/seed and admin with your chosen password
- [ ] Re-opening `setup.php` says “Already installed” (locked); then delete `setup.php`
- [ ] Wrong password shows error; correct login reaches dashboard; logout works
- [ ] Directly opening `config/config.php`, `database/schema.sql`, `uploads/` in browser is denied (403)

### Roles & permissions (create doctor + receptionist users, link doctor login)
- [ ] Receptionist: cannot open Reports/Expenses/Settings/Users/Backup/Treatments/Documents (403)
- [ ] Receptionist: patient profile has no Medical/Treatment/Documents tabs
- [ ] Doctor: sees only own appointments/patients; opening another doctor's patient gives 403
- [ ] Doctor: cannot open Billing/Reports/Expenses (403)
- [ ] Admin: everything accessible; cannot deactivate own account or last admin

### Patients & appointments
- [ ] Register patient → ID `HW-P-000001`, age auto from DOB, photo uploads and displays
- [ ] Same phone again → duplicate warning with link to existing record
- [ ] Search by name / phone / ID works; archive hides from active list, restore brings back
- [ ] Book appointment Sun–Fri 8 AM–8 PM; Saturday booking is rejected with clear message
- [ ] Overlapping appointment for same doctor is rejected naming the clash; back-to-back slot is allowed
- [ ] Outside doctor hours / non-working day rejected; walk-in quick-register creates patient + booking
- [ ] Walk-in booking rejected (e.g. Saturday/clash) does NOT create a patient; retrying does not duplicate them
- [ ] Status flow Booked → Confirmed → Checked In → In Progress → Completed; week view shows correctly

### Treatments & sessions
- [ ] Create plan (e.g. 10 sessions) → record sessions → completed/remaining/progress % correct
- [ ] Session notes (before/after, response, home exercise, next visit) save and show on plan + patient tab
- [ ] Completing all planned sessions auto-marks plan Completed; missed session does not count as completed
- [ ] Editing the final session to Completed also completes the plan; editing it back to Missed reopens the plan

### Billing — package acceptance test (must match exactly)
- [ ] In Services, create “10-Session Package” price NPR 5,000, sessions included 10
- [ ] New invoice for patient with that package, initial payment NPR 2,000 (cash)
- [ ] Invoice shows total 5,000 · paid 2,000 · **due 3,000** · status Partially Paid · receipt generated
- [ ] Refresh/re-submit same invoice form → no duplicate invoice (token protection)
- [ ] Receive another NPR 3,000 → status Paid, due 0, second receipt; overpayment attempt is rejected
- [ ] Print invoice and receipt: clinic header, items, totals, due, footer, signature lines
- [ ] Change package price in Services → old invoice amounts unchanged (historical snapshot)
- [ ] Discount % and tax % calculate correctly (check one manual example)
- [ ] Admin cancel/refund keeps payment history visible

### Documents, expenses, staff
- [ ] Upload JPG X-ray (large phone photo compresses toward ~300 KB) and a PDF report (test a 3 MB PDF too — upload limits are raised in .htaccess/.user.ini)
- [ ] `.php`/`.exe` upload is rejected; >5 MB file is rejected with clear message
- [ ] Preview/download work after login; copying the file URL without login does not expose it
- [ ] Record expenses incl. Staff Salary linked to a staff member; monthly/category totals and net balance correct
- [ ] Staff salary visible only to admin; “paid this month” updates after salary expense

### Dashboard, reports, notifications, backup
- [ ] Dashboard numbers match hand-counted data (patients, today's appts by status, collection, outstanding)
- [ ] Reports: invoiced ≠ collected shown separately; date ranges, CSV exports open in Excel, print layout clean
- [ ] Outstanding ageing list and service-wise revenue match invoices
- [ ] Notification centre shows upcoming/cancelled appointments, pending payments, follow-ups; bell count matches
- [ ] Backup downloads `.sql`; history row appears; **restore test**: import into a new empty DB,
      point a copy of the app at it, log in and verify counts — only then trust backups
- [ ] Activity log shows logins, patient/invoice/payment/backup actions, with no passwords

### UI / devices
- [ ] Light + dark mode toggle persists; sidebar collapses; mobile drawer opens/closes
- [ ] Patient search in topbar works; tables scroll on phone; forms usable on mobile
- [ ] Every button tested does something real (no dead controls)

## Known limitations (by design, Phase 3/4)

- No SMS/WhatsApp sending yet (needs official provider) — internal notifications only.
- No patient portal **login** / public online booking yet (staff portal preview + readiness tracking exist; `pending_approval` status is ready for booking).
- Single clinic active (clinic_id architecture ready); no subscription/tenant admin screens yet.
- Backup is manual download; scheduled automated backups depend on production hosting.
- Refund records a negative payment row on the invoice (admin); the legacy mark-refunded status action also remains.

## 2026-12-21 upgrade checks (roles, physio, inventory, attendance, rooms, wallets)

Static checks done in build VM (PHP/MySQL still unavailable there): brace/paren
balance on all PHP files, SQL placeholder counts for every new INSERT/UPDATE,
enum/column cross-check PHP↔SQL. Runtime verification still required on XAMPP:

- [ ] Existing DB: backup, import `database/migration-2026-12-21.sql`, old data intact; fresh `setup.php` install also works
- [ ] Create accountant/staff users; each sees only permitted areas (accountant: no invoice cancel, no clinical; staff: no billing/clinical, Equipment & Supplies yes)
- [ ] Appointments Daily/Weekly/Monthly + prev/next; same-room overlap blocked, different room allowed, cancelled slot frees room
- [ ] Physio assessment (pain/ROM/strength/posture/diagnosis/goals/plan) → session pain before/after → recovery summary + print; doctor sees only own assessments
- [ ] Equipment/supplies item + opening stock; stock in/out/adjustment; out beyond balance refused; low-stock + expiry (≤30d and expired) alerts; supplier add
- [ ] Attendance bulk mark with check-in/out; leave request → admin approve → days marked On leave; receptionist cannot approve
- [ ] Billing: eSewa/Khalti/FonePay payment with txn reference; fixed-amount discount; discount above Settings max refused for receptionist, allowed for admin; tax off hides tax
- [ ] Reports: payments/invoices/appointments/patients/expenses/attendance/inventory CSVs for a date range open in Excel
- [ ] Patient duplicate warning for +977 vs 98… phone and name+DOB; timeline per role; consent record+print; discharge record+print
- [ ] Settings: rooms list, brand name/colours, default theme, consent text all take effect

## 2026-12-21 advanced checks (five roles, Equipment & Supplies, BI, queue, tasks)

Static checks done in build VM (PHP/MySQL still unavailable there — no PHP
execution claimed): brace/paren/bracket balance on all PHP files, CSRF field
on every POST form, `require_perm` on every module page, internal `url()`
targets exist, legacy-role/stock-category grep clean outside the advanced
migration's mapping statements, SQL statement/placeholder review. Runtime
verification still required on XAMPP:

- [ ] Existing DB: backup → (migration-2026-12-21.sql if never applied) →
      import `database/migration-2026-12-21-advanced.sql`; old patients/invoices
      intact; any legacy-role user now logs in as Staff with the same password;
      old stock items show as Equipment/Supplies; fresh `setup.php` install also works
- [ ] Users page offers exactly five roles (admin/doctor/receptionist/accountant/staff);
      Equipment & Supplies opens for admin + staff only (doctor/receptionist/accountant get 403,
      including the reports stock CSV as accountant)
- [ ] Insights (BI): hand-check one month — retention, cancellation/no-show %,
      collected vs invoiced, avg revenue/patient, doctor + room utilization hours;
      doctor login sees only own figures and no finance cards
- [ ] Settings: add department + room (room appears in booking), add closed
      holiday (booking that date is blocked with the holiday name), save
      cancellation/late/refund policies (refund policy shows on invoice refund form)
- [ ] Queue: mark Waiting (token # issued) → Called → In room → In treatment →
      Completed; appointment status follows; doctor cannot move another doctor's patient
- [ ] Exercise library: add/edit/hide exercise; create assessment template;
      physio assessment with template + body region + template measurements saves
      and shows on the assessment page; therapy + physio sessions save
      sets/reps/duration/intensity/equipment and display the dose
- [ ] Billing: initial payment marked Advance shows as Advance in history;
      receive-payment Advance likewise; admin refund of part of the paid amount
      reduces paid/due and appears as a negative Refund row; refund above paid
      amount refused; full refund sets status Refunded; non-admin cannot refund
- [ ] Communication log: log a call for a patient; doctor sees only own patients'
      entries; page never claims a message was sent
- [ ] Tasks: create + assign to user and to a role; assignee gets a notification,
      updates status; overdue flag shows; announcement (everyone + one role only)
      appears on dashboard/tasks for the right roles and can be hidden
- [ ] Notifications: unread badge counts persistent notifications; mark one and
      mark all read work; derived live alerts still listed separately
- [ ] Login history: successful, failed and logout events appear in Activity Log
      (admin) with IP; no passwords anywhere
- [ ] Patient Portal page: preview shows upcoming appointments/balance/home
      exercise; portal status saves per patient; page clearly states patient
      login is not live yet

- [ ] PIN migration order on existing DB: backup → migration-2026-12-21.sql (if
      never applied) → migration-2026-12-21-advanced.sql →
      migration-2026-12-21-pin.sql; re-importing the PIN file is a no-op;
      before it is applied, login shows the "not enabled" notice and
      email/password login still works, with no PIN tab/lock button
- [ ] PIN flow: password login with no PIN prompts set-or-skip (skip = header
      reminder + prompt again next password login); set PIN, log out, PIN tab
      lists only PIN-set active users (name + role, no email); correct PIN
      logs in; 5 wrong PINs lock PIN entry 60s (correct PIN also refused,
      countdown shown) while password login still works; weak PINs
      (1234/0000/4321) refused at set/change
- [ ] Screen lock: topbar lock button and user-menu Lock screen go to unlock;
      every module URL bounces to unlock while locked; PIN unlock returns to
      the page you were on; password unlock also works; Log out / switch user
      works; leaving a PIN session idle 5 minutes locks it (open page and
      next navigation); a long form POST is not bounced
- [ ] PIN management: My profile → Login PIN change requires current PIN or
      password, remove requires the same and turns PIN login/lock off;
      admin Users page shows PIN set/No PIN/Locked and Reset PIN clears it
      (user re-prompts at next password login); admin password reset also
      clears the PIN; Activity Log shows pin_login / pin_login_failed /
      pin_locked_out / pin_set / pin_change / session_lock / session_unlock
      and Login history shows PIN success/failed/blocked — never the PIN itself
- [ ] Design: login split screen (green brand panel; compact header on phone),
      PIN keypad + user chips usable by touch and keyboard, sidebar/topbar/
      cards green premium in light + dark, mobile bottom nav (Home/Patients/
      Visits/Queue/Billing per role + More opens drawer), letterhead bill and
      membership card print unchanged
