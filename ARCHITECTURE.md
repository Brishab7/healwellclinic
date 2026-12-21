# HEALWELL Clinic Management System — Architecture

Premium clinic operating system for HealWell Physiotherapy & Sports Rehabilitation
(Malepatan, Pokhara-05), built to be sold later to other physiotherapy clinics as SaaS.
Stack: **HTML5 · CSS3 · vanilla JavaScript · PHP (PDO) · MySQL** — no frameworks, no CDN,
works offline on XAMPP and on shared hosting (InfinityFree for demo only).

## 1. System architecture

```
Browser ── HTTPS ──► PHP pages (modules/*) ── PDO prepared statements ──► MySQL (InnoDB, utf8mb4)
                          │
                          ├─ includes/bootstrap.php  session, config, security headers
                          ├─ includes/auth.php       login, session regeneration, idle timeout
                          ├─ includes/permissions.php central RBAC matrix (server-side checks)
                          ├─ includes/functions.php  CSRF, escaping, uploads, money/date, audit log
                          ├─ includes/notifications.php derived live from real data
                          ├─ includes/header|footer.php sidebar + topbar layout
                          └─ uploads/ (web-denied)  patient photos + medical documents,
                                                     served only via authenticated PHP scripts
```

- **Server-rendered MVC-lite**: each module is a small set of PHP pages
  (`index.php` list, `form.php` create/edit, `view.php` detail, `print.php` print layout).
  Shared behaviour lives in `includes/`; no business logic is duplicated per page.
- **Every write is a POST with a CSRF token**, validated on the server, then redirected
  (POST → redirect → GET) with a flash message. Invoice/payment forms also carry a
  one-time `submit_token` (unique column) so double-clicks/refresh cannot duplicate money records.
- **All SQL is prepared** (PDO, emulation off). Output is escaped with `e()` everywhere.
- **clinic_id on every business table** from day one (default clinic `1` = HealWell).
  Every query is scoped `WHERE clinic_id = ?` from the logged-in user's clinic, so
  multi-clinic SaaS isolation is already enforced server-side — Phase 4 only adds
  clinic registration/subscription screens, not a data-model rewrite.

## 2. Database design (ER summary)

```
clinics 1─∞ users ──(optional link)── doctors 1─∞ appointments ∞─1 patients
   │            └─∞ staff                    │                    │
   ├─∞ patients ─∞ appointments              ├─∞ treatment_plans ─∞ therapy_sessions
   ├─∞ services                              │
   ├─∞ invoices ─∞ invoice_items (historical price snapshot, sessions_included)
   │      └─∞ payments (each payment allocated to exactly one invoice; receipt_no unique)
   ├─∞ documents (metadata in MySQL, file in uploads/ with randomized name)
   ├─∞ expenses (is_salary flag + optional staff_id → salary kept separable, reports can consolidate)
   ├─∞ settings (key/value per clinic)
   ├─∞ activity_logs (append-only audit)   └─∞ backups (download history)
```

Key tables (full DDL: `database/schema.sql`, seed: `database/seed.sql`):

| Table | Purpose | Notable columns / rules |
|---|---|---|
| clinics | Tenant root | slug unique, timezone, currency, status |
| users | Logins | `role` admin/doctor/receptionist, `password_hash`, unique (clinic_id,email), is_active |
| doctors | Clinical team | optional `user_id` link, working_days (0=Sun…6=Sat), start/end time |
| staff | Employees | position, joining_date, salary (admin-only), status |
| patients | Patient registry | `patient_code` HW-P-000001, dob→age computed, photo filename, medical fields, is_archived (never hard-deleted with history) |
| services | Price list | price NPR (0 = not set yet), duration, `sessions_included` for packages |
| appointments | Scheduling | date+start/end, 9 statuses incl. `pending_approval` for future website bookings, booking_source, created/updated_by |
| treatment_plans | Clinical plan | complaint, diagnosis, planned_sessions, frequency, status |
| therapy_sessions | Session record | session_no auto, before/after condition, response, home exercise, next visit |
| invoices | Bill header | unique invoice_no, subtotal/discount%/tax%/total, paid_amount + status recomputed from payments, submit_token unique |
| invoice_items | Bill lines | description + unit_price snapshot, quantity, sessions_included |
| payments | Money in | allocated to invoice_id, unique receipt_no, method cash/bank/wallet/qr/other, submit_token unique |
| documents | Medical files | category xray/mri/ct/report/prescription/referral/photo/other, stored_name randomized, mime, size |
| expenses | Money out | category, is_salary, staff_id, method, reference |
| settings | Clinic config | hours, closed_days (default `6` = Saturday), fees, prefixes, invoice footer |
| activity_logs | Audit | user, action, module, record_id, summary, IP — no passwords/tokens |
| backups | Backup history | file name/size, who/when |

**Finance rule (package example):** 10-session package NPR 5,000 invoiced once
(`invoice_items.sessions_included = 10`), payment NPR 2,000 recorded against that invoice →
paid 2,000, due 3,000, status `partially_paid`. Sessions are consumed on the treatment
plan (completed/remaining), never re-billed, and the original payment is never duplicated.
Invoice `paid_amount`/status are always recomputed from `payments` (`recompute_invoice()`),
so reports can separate **invoiced** vs **collected** accurately.

**Scheduling rule:** an appointment is rejected if it overlaps another non-cancelled
appointment for the same doctor, falls on a clinic closed day (Saturday by default),
outside clinic hours (Sun–Fri 08:00–20:00), or outside the doctor's own working days/hours.

## 3. Permission matrix (enforced server-side on every action)

| Capability | Admin | Doctor | Receptionist |
|---|:---:|:---:|:---:|
| Dashboard (role-filtered stats) | ✓ | own data | ✓ (no revenue totals) |
| Patients: register/search/edit/archive | ✓ | view assigned only | ✓ |
| Clinical notes / medical history | ✓ | ✓ assigned | ✗ |
| Appointments CRUD + status | ✓ | own only | ✓ |
| Doctors manage | ✓ | view | view |
| Treatment plans & sessions | ✓ | own only | ✗ |
| Services/prices manage | ✓ | view | view |
| Invoices, payments, receipts | ✓ | ✗ | ✓ |
| Cancel/refund invoice | ✓ | ✗ | ✗ |
| Medical documents | ✓ | assigned patients | ✗ |
| Expenses, staff & salary | ✓ | ✗ | ✗ |
| Financial reports, revenue/outstanding | ✓ | ✗ | ✗ |
| Settings, users, backup, activity log | ✓ | ✗ | ✗ |

Hiding buttons is only UX; each PHP endpoint independently calls `require_perm()` and,
for doctors, record-level ownership checks (`patient_or_403()`, doctor_id matching).

## 4. Page / navigation map

```
auth/login.php · auth/logout.php (POST+CSRF) · setup.php (one-time installer, delete after)
modules/dashboard/        stats, today schedule, charts, notifications, recent activity
modules/patients/         list+search · form (register/edit, photo, duplicate-phone warning)
                          view (tabs: overview/medical/appointments/treatments/sessions/
                                documents/billing/activity) · photo.php (authenticated)
modules/appointments/     day list + week view · form (walk-in quick-register, overlap rules)
modules/doctors/          list · form (working days/hours, login linking)
modules/treatments/       list · form · view (progress %, package value, sessions)
modules/sessions/         list · form (record/edit session, auto-complete plan)
modules/services/         CRUD + activate/deactivate (prices start unset except consultation 600)
modules/billing/          list · form (multi-item, discount/tax, initial payment) · view
                          (receive payment, cancel/refund admin) · print (invoice)
modules/payments/         history + method summary · receipt (print)
modules/documents/        upload/list/filter/delete · download.php (authenticated, inline preview)
modules/expenses/         CRUD, monthly + category summary, salary payments, net balance
modules/staff/            CRUD, salary, paid-this-month
modules/reports/          invoiced vs collected, daily, service-wise, outstanding ageing,
                          patient trend, appointment rates, doctor workload, peak hours, CSV, print
modules/notifications/    derived centre (appointments, pending payments, follow-ups)
modules/activity/         audit log viewer (admin)
modules/backups/          SQL export download + history + restore procedure
modules/users/            user CRUD, roles, activate/deactivate, permission summary
modules/settings/         clinic settings · profile.php (own profile + password)
```

## 5. UI / design system

Deep healthcare blue `#0b4f7c` + teal `#0e9594`, off-white background, white cards,
dark navy text, green/amber/red status colours — all via CSS variables in
`assets/css/app.css`, with a full dark theme (`data-theme`), collapsible sidebar
(mobile drawer), sticky topbar with global patient search, notification bell with live
count, user menu, breadcrumbs, stat cards, data tables with pagination, forms with
grouped fieldsets, confirmation modal, toasts, CSS bar charts, print stylesheet
(invoice/receipt/report), responsive down to small phones. Icons are inline SVG.
Every control performs a real action; there are no decorative buttons or dummy rows.
Seed data is only verified HealWell facts (address, phones, email, hours, 4 treatments
with price unset, consultation NPR 600).

## 6. Security architecture

- `password_hash()`/`password_verify()`, session regeneration on login, HttpOnly +
  SameSite=Lax cookie, Secure flag on HTTPS, 8-hour idle timeout.
- CSRF token on **every** POST form (including logout and status changes).
- Prepared statements everywhere; clinic scoping in every query; role + record checks server-side.
- Uploads: extension derived from **detected MIME** (finfo), allow-list JPG/PNG/WebP (+PDF for
  documents), 5 MB cap (configurable), randomized filenames, stored in web-denied
  `uploads/` (`.htaccess` deny + no script execution), delivered only through
  authenticated PHP with permission checks. Browser compresses photos toward ~300 KB
  before upload; PDFs are never force-compressed.
- `config/`, `database/`, `includes/` are web-denied via `.htaccess`; root `.htaccess`
  disables directory listing and sets security headers. No default password exists —
  `setup.php` creates the first admin with a password chosen during install, locks
  itself once an admin exists, and must be deleted after installation.
- Audit log records login success/failure, CRUD, payments, exports and backups
  (never passwords). Financial history is append-only: invoices are cancelled/refunded
  by status, payments are never edited or deleted through the UI.

## 7. Hosting assessment

| Environment | Verdict |
|---|---|
| XAMPP (localhost) | Development + clinic pilot on a local PC. PHP 7.4+/8.x, MySQL/MariaDB. |
| InfinityFree | **Demo/testing with fictional data only.** ~5 GB disk, ~30,000 files, small per-database cap, daily hit limit, no cron/email guarantee, suspension risk. The app is designed for it (small DB, compressed photos, manual backup download) but real patient records must not live there. |
| Paid shared/VPS (production) | Required for real patients: HTTPS, automated backups + tested restore, enough DB/storage, support. Same codebase, only `config/config.php` changes. |

Storage guidance: text records are tiny (tens of thousands of visits fit in a small DB);
photos/reports dominate disk — hence client-side compression toward ~300 KB and
metadata-only rows in MySQL.

## 8. Roadmap

- **Phase 1 — Core MVP (built):** auth/roles, dashboard, patients, appointments,
  doctors, treatment plans, sessions, services, billing + payments + receipts.
- **Phase 2 — Clinic operations (built):** documents, expenses, staff/salary, reports
  (CSV/print), invoice printing, activity log, backup export + history, notifications centre.
- **Phase 3 — Automation & patient experience (next):** SMS/WhatsApp via official
  providers (confirmations, reminders, follow-ups, payment reminders — only claim
  delivery with a real provider), patient portal (own records only), public online
  booking into `pending_approval`, automated scheduled backups where hosting allows,
  refund/reversal workflow, daily closing/reconciliation report.
- **Phase 4 — Commercial SaaS:** clinic self-registration, platform-owner role,
  subscription plans/trials/expiry, branch management, per-clinic branding/pricing
  (data model already isolated by `clinic_id`), production hosting migration,
  privacy/compliance review before onboarding other clinics.

## 9. Risks & open decisions for the owner

1. Treatment/package prices are intentionally unset (only consultation NPR 600 is known) —
   admin must set them in Services before invoicing treatments.
2. Doctor record for Binay Baral (qualification/registration) should be added and linked
   to a doctor-role login; no doctor is pre-seeded to avoid inventing credentials.
3. Real patient data needs the paid-hosting move + backup routine (see README) —
   the software cannot make free hosting safe.
4. Tax/discount defaults are 0% until the clinic confirms its policy.
5. WhatsApp/SMS needs a provider account and per-message cost decision (Phase 3).
