# HEALWELL Clinic Software — Audit & Upgrade Plan

Audit date: 21 December 2026. Scope: the PHP/MySQL application in this folder
(`modules/`, `includes/`, `database/`, `setup.php`, `assets/`). The static
`demo/` frontend was **not** audited or changed in this pass.
Method: full code inspection of every module. **PHP and MySQL are not available
in the build VM**, so nothing in this audit or the accompanying upgrade has been
executed yet — see "Verification still required" at the end. Findings marked
**[fixed 2026-12-21]** were addressed in the same upgrade; the rest remain open.

---

## 1. What already existed (before this upgrade)

A surprisingly complete single-clinic system, no frameworks, PDO + prepared
statements throughout, vanilla JS/CSS, works offline on XAMPP/shared hosting:

| Area | Existing capability |
|---|---|
| Auth & roles | Login with `password_hash`, session regeneration, 8h idle timeout, per-request re-validation (deactivation/role/password change applies immediately), CSRF on every POST, security headers. 3 roles: admin, doctor, receptionist, enforced server-side via `includes/permissions.php`. Doctors see only their own patients/appointments/plans. |
| Patients | Register/edit/archive (never hard-delete), photo upload (MIME-checked, random name, browser compression), patient code, search, exact-phone duplicate warning, clinical fields hidden from receptionist, profile tabs (overview/medical/appointments/plans/sessions/documents/billing/activity), membership card print. |
| Appointments | Day list + week view, booking with closed-day, clinic-hours, doctor-hours and doctor-overlap checks, walk-in quick registration inside a transaction, status workflow incl. `pending_approval` for website bookings. |
| Doctors / Staff / Services | Doctor records with working days/hours + linked login; staff records with salary; services/packages with price + sessions included. |
| Treatment plans & sessions | Plans with progress %, session recording that auto-completes/reopens plans, package value bought vs sessions used. |
| Billing | Invoices with items, discount %, tax %, partial/advance payments, duplicate-submit tokens, row-locked payment recording (no overpay race), cancel/refund (admin, history preserved), letterhead bill print, receipts with balance-as-of-receipt. Payment methods: cash/bank/wallet/qr/other. |
| Documents | X-ray/MRI/CT/lab/prescription uploads, web-denied storage, authenticated download/preview, doctor scoping. |
| Expenses | Categories, salary payments linked to staff, edit/delete. |
| Reports | Date range, invoiced vs collected kept separate, daily collection, service revenue, outstanding ageing, patient trend, appointment performance, doctor workload, peak hours, CSV export (daily/services/outstanding), print. Admin only. |
| Dashboard & notifications | Role-aware stats/charts; notifications derived live from real data (appointments, dues, follow-ups) — honestly labelled, no fake SMS. |
| Settings / Users / Backup / Activity | Clinic identity, hours, closed days, fees, prefixes, invoice footer; user CRUD with last-admin protection; full SQL backup download + history; activity log on most writes. |
| Installer | `setup.php` creates schema, seeds verified clinic facts only, first admin password chosen by installer, no default password, locks itself once an admin exists. |
| Data model | Every business table carries `clinic_id` (SaaS-ready), InnoDB, utf8mb4, sensible indexes and FKs, money as `DECIMAL`, price snapshots on invoice items. |

**Strengths to keep:** server-side permission checks everywhere (not just hidden
buttons), transactions around multi-write flows, duplicate-submit protection,
"never hard-delete clinical/financial history" for patients/invoices, honest
free-hosting warnings, seed data with no invented prices.

## 2. What was missing

- **Roles** for accountant, lab, pharmacist and general staff — everyone was
  admin/doctor/receptionist, so finance/stock work forced over-privileged logins. **[fixed]**
- **Structured physio assessment** — pain scale/location/duration, ROM, strength,
  posture, special tests, diagnosis, goals, treatment plan, session pain
  before/after and a recovery summary. Only free-text plan/session notes existed. **[fixed]**
- **Inventory** — medicines/equipment/consumables, stock in/out ledger, batch,
  expiry and low-stock alerts, suppliers. **[fixed]**
- **Attendance & leave** — daily marking, check-in/out, monthly summary, leave
  request/approval. **[fixed]**
- **Appointment rooms** — no room field, so room double-booking was invisible;
  no monthly calendar. **[fixed]**
- **Nepal payment methods** — eSewa/Khalti/FonePay were lumped into "wallet/qr",
  so wallet-wise reconciliation was impossible. **[fixed]**
- **Configurable discount/tax policy** — default/max discount, tax on/off and
  label, default payment method, fixed-amount discount. **[fixed]**
- **Report exports** beyond 3 CSVs (payments, invoices, appointments, patients,
  expenses, attendance, inventory) and quick date presets. **[fixed]**
- **Patient timeline, consent and discharge** records/prints. **[fixed]**
- **Theme/branding settings** — brand name/tagline, colours, default theme,
  clinic rooms, consent wording. **[fixed]**
- Still missing (roadmap §6): SMS/WhatsApp reminders, online booking approval
  inbox UI, patient portal, lab test orders/results, pharmacy dispensing linked
  to invoices, payroll calculation, multi-clinic SaaS billing, API.

## 3. UI/UX problems found

1. **Patient pickers are giant `<select>`s capped at 1,000 rows**
   (appointments, billing, treatments, documents, physio). Slow on mobile,
   unusable past ~1,000 patients, no type-to-search. → Replace with a
   search-as-you-type picker (small JSON endpoint + datalist-style UI). **P1**
2. **No monthly calendar / no prev-next navigation** in appointments. **[fixed]**
3. **Sidebar grows long** with new modules (19 items for admin). Consider
   grouping (Clinical / Front desk / Finance / Admin) with collapsible
   sections. **P2**
4. **Dashboard shows the same widgets to every role**; new roles would have hit
   403s from "+ New appointment" and seen schedule/service data they should not.
   **[fixed — actions/widgets now permission-gated]** A role-specific dashboard
   (accountant: collections/dues; pharmacist: stock alerts) would be better. **P2**
5. **Notifications have no read/dismiss state** and recompute from source data;
   the badge can never reach zero while any due exists. Acceptable, but a
   "snooze" would help. **P3**
6. **Forms lose scroll position / no inline field errors** — errors render as a
   list at the top; on long forms (patient, physio) the user must hunt.
   Values are preserved, which is the important part. **P3**
7. **Print styles** exist per page but there is no shared print header/footer
   component; bill, receipt, card, consent, discharge and recovery prints each
   hand-roll the clinic header. Extract one include. **P2**
8. **Accessibility**: status is partly colour-only (badges do have text — good);
   some icon buttons rely on `aria-label` (present); focus order in the confirm
   modal is not trapped. **P3**
9. **Dark-mode default was hard-coded light** and branding was fixed in code. **[fixed via Settings]**
10. **Week view on small screens** collapses to 1–2 columns, losing the calendar
    feel; month view now has the same treatment. A compact list fallback per
    day would read better on phones. **P3**

## 4. Functional problems / risks found

1. **Documents and expenses are hard-deleted** (`DELETE FROM documents/expenses`),
   unlike patients/invoices. A deleted lab report or expense leaves only an
   activity-log line. → Soft-delete (`deleted_at`, `deleted_by`) + admin restore. **P1**
2. **Backup builds the entire SQL dump in memory** (`modules/backups/index.php`)
   and loads every table fully. Fine at current size; will OOM/time-out as
   records grow. → Stream to output in chunks, paginate rows. Also: uploads
   folder is not included (documented, but easy to forget). **P1**
3. **No login rate limiting / lockout.** Passwords are hashed and sessions are
   solid, but unlimited online guessing is possible. → Throttle by IP+email
   using `activity_logs` or a `login_attempts` table. **P1 (before public hosting)**
4. **Duplicate-patient check was exact-phone only** — `+977-98…` vs `98…`,
   alt-phone and name+DOB duplicates slipped through. **[fixed — normalised
   phone + alt phone + name/DOB + name/similar-phone, warning with match list]**
5. **CSV exports were open to spreadsheet formula injection** (a patient named
   `=cmd…` executes in Excel). **[fixed — `csv_cell()` prefix guard on all exports]**
6. **Discount % had no clinic policy** — any biller could give 100% off.
   **[fixed — max % for non-admin, enforced server-side]**
7. **`reports.operational` permission existed but no page used it**; reports
   were admin-only. **[partly fixed — accountant now gets financial reports;
   a doctor-safe operational report page is still P2]**
8. **Staff records are not linked to login users** (`staff.user_id` exists but
   no UI), so "staff" role users cannot self-mark attendance or request their
   own leave; receptionist/admin mark for everyone. → Link UI + self-service. **P2**
9. **Session numbering race**: two simultaneous session inserts on one plan can
   compute the same `session_no` (unique key turns it into an error, not
   corruption — acceptable, but the user sees a raw DB message). **P3**
10. **Error messages sometimes expose raw exception text** (`$ex->getMessage()`)
    to logged-in users. Low risk internally; log + generic message is cleaner. **P3**
11. **No audit trail for reads** of clinical data (only writes are logged).
    For a clinic handling health records, "who viewed this patient" matters. **P2**
12. **Settings values are free-text** for several keys; validation was added for
    the new billing/branding keys, and colours are hex-validated before they
    reach CSS. Logo upload/branding image is still code-only. **P3**

## 5. Database improvement plan

Done in `database/migration-2026-12-21.sql` (additive only — `ALTER … MODIFY`
enum widening, `ADD COLUMN`, `ADD KEY`, `CREATE TABLE IF NOT EXISTS`,
`INSERT IGNORE` settings; **nothing dropped or rewritten**) and mirrored into
`database/schema.sql` for fresh installs; `setup.php` applies the migration
tolerantly (ignores duplicate-column/key errors) so fresh and retried installs
both work:

- `users.role` += `accountant, lab, pharmacist, staff`.
- `appointments.room` + `(clinic_id, appointment_date, room)` index for room-conflict checks.
- `therapy_sessions.pain_before/pain_after` (0–10).
- `payments.method` / `expenses.method` += `esewa, khalti, fonepay` (legacy `wallet/qr` kept so old rows stay valid).
- `patients (clinic_id, phone)` index for duplicate checks.
- New tables: `physio_assessments`, `physio_sessions`, `suppliers`,
  `inventory_items`, `inventory_transactions` (ledger with `balance_after`),
  `staff_attendance` (unique per staff/day), `leave_requests`,
  `patient_consents`, `patient_discharges` — all `clinic_id`-scoped, FK'd,
  indexed for their list/alert queries.
- New settings keys seeded with `INSERT IGNORE` (admin values never overwritten).

Recommended next DB steps (not in this migration, in priority order):

1. `deleted_at/deleted_by` on `documents`, `expenses` (soft delete) — P1.
2. `login_attempts` table for throttling — P1.
3. `staff.user_id` linking UI + unique key `(clinic_id, user_id)` — P2.
4. Normalised `phone_normalized` column on patients (generated/indexed) once
   patient count makes PHP-side candidate matching slow — P2.
5. `inventory_batches` child table if the same medicine needs multiple
   batches/expiries tracked separately (today: one batch/expiry per item row;
   workaround is one item row per batch) — P2.
6. `notifications` table with read state if derived notifications outgrow
   their usefulness; `message_log` before any SMS/WhatsApp sending — P2/P3.
7. Partition/archival strategy for `activity_logs` and `inventory_transactions`
   (both append-only and unbounded) — P3.
8. Before multi-clinic SaaS: enforce `clinic_id` in every query via a test
   suite (it is convention today), add `subscriptions`/`plans`, and per-clinic
   file storage isolation — P3.

**Migration safety notes:** back up first (Backup page + uploads folder).
The `ADD COLUMN/ADD KEY` statements are not re-runnable in plain MySQL — a
second import stops with "Duplicate column/key", which means "already applied".
New PHP code probes for the new tables/columns (`db_table_exists()` /
`db_column_exists()`) and shows a clear "import the migration" message instead
of fatal errors if code is deployed before the migration, and appointment
booking keeps working without the room column. The one exception: recording an
eSewa/Khalti/FonePay payment before the enum migration will fail at the DB —
apply the migration before using the new methods.

## 6. Roadmap priorities

**P0 — before real patient data on public hosting**
- Apply migration on XAMPP, run the full test checklist (see §7), fix anything found.
- HTTPS + paid hosting, automated backups + tested restore, delete `setup.php`.
- Login throttling; soft-delete for documents/expenses.

**P1 — next functional wins**
- Search-as-you-type patient picker (removes the 1,000-row select ceiling).
- Streaming backup; role-specific dashboard widgets.
- SMS/WhatsApp appointment reminders via a real provider (needs credentials,
  consent wording, message log, opt-out) — do not fake-send.
- Online booking approval inbox (status already exists: `pending_approval`).

**P2 — depth**
- Doctor-safe operational reports page; read-audit for clinical views.
- Staff↔user linking + self-service attendance/leave.
- Inventory batches table; pharmacy dispensing from invoice items (stock-out on sale).
- Lab orders/results module for the lab role (today lab = documents + stock).
- Shared print-header include; grouped sidebar.

**P3 — scale/SaaS**
- Patient portal, API, multi-clinic subscriptions, activity-log archival,
  notifications table, payroll calculation from attendance + salary.

## 7. Verification still required

PHP/MySQL were unavailable in the build environment, so this upgrade received
**static checks only**: brace/paren balance on all PHP files, SQL placeholder
counts vs parameter arrays for every new INSERT/UPDATE, enum/column name
cross-checks between PHP and SQL, and permission-matrix consistency.
Before trusting it with clinic data, on XAMPP:

1. Fresh install via `setup.php` → login → confirm new modules appear.
2. Existing-DB path: restore a backup copy, import
   `database/migration-2026-12-21.sql`, confirm old patients/invoices intact.
3. Create one user per new role; verify each sees only its permitted areas
   (especially: accountant cannot cancel invoices or see clinical notes;
   lab/pharmacist/staff cannot see billing or clinical data).
4. Book two overlapping appointments in the same room → second must be blocked;
   different room / cancelled first booking → must succeed.
5. Physio: assessment → sessions with pain before/after → recovery summary + print.
6. Inventory: opening stock, stock out beyond balance (must refuse), low-stock
   and expiry alerts, adjustment to counted quantity.
7. Attendance: bulk mark, leave request → admin approve → days show "On leave".
8. Billing: eSewa/Khalti/FonePay payment + reference; fixed-amount discount;
   discount above max % as receptionist (must refuse) and as admin (allowed);
   tax off in Settings hides tax and forces 0.
9. Reports: every CSV opens cleanly in Excel/LibreOffice for a chosen date range.
10. Patient duplicate warning with `+977…` vs `98…` formats; consent + discharge
    record and print; timeline shows events per role.
