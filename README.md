# HEALWELL — Clinic Management System

Complete clinic management software for **HealWell Physiotherapy & Sports Rehabilitation**
(Malepatan, Pokhara-05): patients (timeline, consent, discharge), appointments
(daily/weekly/monthly calendar, room-conflict checks), doctors, physio assessments
(pain/ROM/strength/posture/goals, session pain before/after, recovery summary),
treatment plans, therapy sessions, services/prices, billing with partial/advance
payments and recorded refunds, packages and Cash/eSewa/Khalti/FonePay/bank methods,
Equipment & Supplies stock (ledger, expiry/low-stock alerts, suppliers),
attendance & leave, medical documents, expenses, staff/salary, reports with CSV
exports, Insights/BI (retention, cancellation/no-show, revenue per patient,
doctor/room utilization), patient queue, exercise library + assessment templates,
communication log, staff tasks & announcements, notifications with read/unread,
login history, activity log and backups. Sign-in is email & password or —
once a team member sets one — a 4–6 digit PIN (select name + keypad, 5 wrong
attempts lock PIN entry for 60 seconds), with manual + 5-minute inactivity
screen lock. Exactly five roles: admin, doctor,
receptionist, accountant, staff — enforced server-side. Audit + roadmap: see `AUDIT.md`.

**Technology:** HTML5, CSS3, vanilla JavaScript, PHP (PDO), MySQL. No frameworks,
no CDN — runs offline on XAMPP and on normal shared hosting.
Architecture, permissions and roadmap: see `ARCHITECTURE.md` and `AUDIT.md`.

> **Upgrading an existing install:** back up first (Backup page + `uploads/`
> folder), then import the migrations **in this order** in phpMyAdmin, skipping
> any already applied: (1) `database/migration-2026-12-21.sql`,
> (2) `database/migration-2026-12-21-advanced.sql`,
> (3) `database/migration-2026-12-21-pin.sql` (PIN login + screen lock;
> information_schema-guarded, safely re-runnable). Until (3) is applied, PIN
> features stay hidden with a notice and email/password login works as before. The advanced migration is additive (new tables/columns,
> `INSERT IGNORE` defaults) and preserves existing data; any account on a removed
> legacy role is mapped to **staff** (same login/password, never deleted), and
> legacy stock categories become **supplies**. Fresh installs via `setup.php`
> already include everything (schema + seed) and need no migration.
Test status: see `TEST-CHECKLIST.md`.

> **Important:** Free hosting (InfinityFree) is for **demo/testing with fictional data only**.
> Real patient records need secure paid hosting with HTTPS, reliable backups and privacy
> safeguards. Never put real patient data on free hosting.

---

## Install on XAMPP (5 steps)

1. Install XAMPP, start **Apache** and **MySQL** from the XAMPP control panel.
2. Copy this folder into `C:\xampp\htdocs\healwell` (so `index.php` is inside `healwell`).
3. Open `http://localhost/healwell/setup.php` in your browser.
4. Fill the installer: DB host `localhost`, DB name `healwell_clinic`, DB user `root`,
   DB password empty (XAMPP default), then your admin name, email and a password **you choose**
   (minimum 8 characters). Click **Install HEALWELL**.
5. **Delete `setup.php`** from the folder, then log in at `http://localhost/healwell/`.

First things after login:
- **Services & Prices** — set real prices for the 4 treatments and create packages
  (e.g. “10-Session Package”, sessions included = 10). Prices start unset on purpose;
  only Initial Consultation is NPR 600.
- **Users & Roles** — create doctor/receptionist/accountant/staff logins (five roles total with admin).
- **Doctors** — add the physiotherapist (e.g. Binay Baral), set working days
  (Sun–Fri), and link the doctor login so they see only their own patients.
- **Settings** — confirm clinic details, hours (Sun–Fri 8 AM–8 PM, Saturday closed),
  departments/rooms/holidays, cancellation/late/refund policies, invoice footer.
- Register the first patient and book an appointment.

## Install on InfinityFree (demo only)

1. Create the hosting account and a MySQL database in the control panel.
   Note the **MySQL hostname** (like `sql123.infinityfree.com`), database name,
   username and password shown there.
2. Upload all files of this folder into `htdocs/` (File Manager or FTP),
   keeping the folder structure.
3. Open `https://your-domain/setup.php`, enter the InfinityFree database details
   (host is **not** localhost there) and create your admin account.
4. **Delete `setup.php`** immediately after installation.
5. Use fictional/demo patients only. Download a backup from **Backup** regularly;
   free accounts can be suspended and storage/database limits are small
   (~5 GB disk, ~30,000 files, small per-database cap).

## Manual install (alternative)

1. Create a MySQL database and user.
2. Import `database/schema.sql`, then `database/seed.sql` (phpMyAdmin → Import).
3. Copy `config/config.sample.php` to `config/config.php` and fill in DB details.
4. Open `setup.php` once to create the first admin (it detects the existing config;
   leave the DB password blank to reuse the one in `config.php`, or re-enter it),
   then delete `setup.php`.

## Folder structure

```
healwell-clinic-software/
├── index.php  setup.php  .htaccess
├── assets/css/app.css · assets/js/app.js · assets/images/logo.svg
├── config/        config.sample.php · database.php · config.php (created by setup, private)
├── includes/      bootstrap · auth · permissions · functions · clinic_ops · bi · notifications · header · footer
├── auth/          login.php (password or PIN) · set-pin.php · lock.php ·
│                  unlock.php · logout.php
├── modules/       dashboard patients appointments queue doctors physio exercises
│                  treatments sessions services billing payments inventory (Equipment
│                  & Supplies) attendance documents expenses staff reports bi tasks
│                  communications portal notifications activity backups users settings
├── uploads/       patients/ documents/   (web-denied; files served via authenticated PHP)
└── database/      schema.sql · seed.sql · migration-2026-12-21.sql ·
                   migration-2026-12-21-advanced.sql ·
                   migration-2026-12-21-pin.sql  (web-denied)
```

## Everyday use (quick guide)

- **Reception:** register patient → book appointment → after visit create invoice →
  receive full/partial payment → print invoice/receipt. Pending dues show on the
  dashboard and in Notifications.
- **Doctor:** log in to see own appointments/patients → open treatment plan →
  record each session (progress % and remaining sessions update automatically) →
  view X-ray/report documents.
- **Admin/owner:** set prices, manage users/doctors/staff, record expenses and salary,
  read reports (invoiced vs collected kept separate) and Insights/BI, download backups,
  review activity + login history. **Staff:** Equipment & Supplies stock, queue view, tasks.
  **Accountant:** billing/expenses/financial reports + BI finance figures, no clinical data.
- **Package example:** invoice a 10-session package NPR 5,000, receive NPR 2,000 now →
  due NPR 3,000 stays on the invoice; sessions completed/remaining are tracked on the
  treatment plan without re-billing.

## Backup & restore

- **Backup** page (admin) downloads a full `.sql` of the database and logs the history.
  Store it privately (encrypted drive/private cloud). Also copy the `uploads/` folder —
  documents/photos are files, not in the database.
- **Restore:** create an empty database → import the `.sql` → restore `uploads/` →
  update `config/config.php` → log in and verify counts. Test a restore before you need it.
- Recommended: manual backup at least weekly on shared hosting; automated daily backups
  on production hosting.

## Security notes

- No default password exists. The first admin password is chosen in `setup.php`;
  delete `setup.php` after installing. Change passwords in **My profile**.
- Role permissions are checked on the server for every action (receptionist cannot see
  clinical notes/settings/financial reports; doctors see only assigned records).
- Uploads are MIME-validated, size-limited, renamed randomly and stored in a web-denied
  folder; downloads require login. Photos are compressed in the browser toward ~300 KB.
- Keep `config/config.php` private — it contains the database password. It is blocked
  from web access by `.htaccess`, but never share or commit it.

## Requirements

- PHP 7.4+ (8.x recommended) with PDO MySQL, fileinfo, mbstring.

## Troubleshooting

- **Blank page / 500 error:** errors are hidden from visitors on purpose. Check the
  Apache/PHP error log — on XAMPP that is `C:\xampp\apache\logs\error.log`
  (or the **Logs** button beside Apache in the XAMPP control panel).
- MySQL 5.7+ / MariaDB 10.3+ (InnoDB, utf8mb4).
- Apache with `.htaccess` allowed (XAMPP/shared hosting default), or equivalent
  deny rules for `config/`, `database/`, `includes/`, `uploads/` on other servers.
