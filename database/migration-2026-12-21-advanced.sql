-- HEALWELL additive migration 2026-12-21 (advanced)
-- Five roles only, Equipment & Supplies categories, clinic departments/rooms/
-- holidays/policies, login history, assessment templates + body region, session
-- sets/reps/duration/intensity/equipment, exercise library, patient queue,
-- communication log, refund/advance payment types, staff tasks, announcements,
-- persistent read/unread notifications, patient-portal readiness status.
--
-- HOW TO APPLY (existing install): back up first (Backup page + uploads/), make
-- sure database/migration-2026-12-21.sql has already been applied, then import
-- this file once in phpMyAdmin (or: mysql -u USER -p DBNAME < this file).
-- It preserves existing data: it only ADDs tables/columns/keys, seeds defaults
-- with INSERT IGNORE, and maps legacy values (below) before narrowing three
-- enums. Nothing is dropped and no user/patient/invoice row is deleted.
-- ADD COLUMN / ADD KEY / ADD CONSTRAINT statements are not re-runnable in plain
-- MySQL; a second import stops with "Duplicate column/key" = already applied.
-- Fresh installs do NOT need this file: database/schema.sql + seed.sql include it.
SET NAMES utf8mb4;

-- Legacy role mapping (minimal note): any pre-existing account on a removed
-- legacy role ('lab' / 'pharmacist') becomes 'staff' -- same login, same
-- password, no deletion. Admin can reassign the role afterwards in Users.
UPDATE users SET role = 'staff' WHERE CAST(role AS CHAR) IN ('lab', 'pharmacist');
ALTER TABLE users MODIFY role ENUM('admin','doctor','receptionist','accountant','staff') NOT NULL DEFAULT 'receptionist';

-- Equipment & Supplies only: legacy stock categories become 'supplies'
-- (equipment rows stay equipment); item rows and stock history are preserved.
UPDATE inventory_items SET category = 'supplies' WHERE CAST(category AS CHAR) IN ('medicine', 'consumable', 'other');
ALTER TABLE inventory_items MODIFY category ENUM('equipment','supplies') NOT NULL DEFAULT 'equipment';

-- Document category rename: legacy report category becomes 'report'; files preserved.
UPDATE documents SET category = 'report' WHERE CAST(category AS CHAR) = 'lab';
ALTER TABLE documents MODIFY category ENUM('xray','mri','ct','report','prescription','referral','photo','other') NOT NULL DEFAULT 'other';

-- ===== 2026-12-21 advanced: clinic ops, BI support, queue, tasks, portal =====
CREATE TABLE IF NOT EXISTS clinic_departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_name (clinic_id, name),
  CONSTRAINT fk_departments_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clinic_rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  department_id INT UNSIGNED NULL,
  name VARCHAR(80) NOT NULL,
  capacity INT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rooms_name (clinic_id, name),
  KEY idx_rooms_department (clinic_id, department_id),
  CONSTRAINT fk_rooms_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_rooms_department FOREIGN KEY (department_id) REFERENCES clinic_departments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clinic_holidays (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  holiday_date DATE NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_closed TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_holidays_date (clinic_id, holiday_date),
  CONSTRAINT fk_holidays_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL,
  email VARCHAR(190) NOT NULL,
  event ENUM('success','failed','blocked','logout') NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_history_clinic (clinic_id, created_at),
  KEY idx_login_history_user (clinic_id, user_id, created_at),
  CONSTRAINT fk_login_history_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_login_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(190) NOT NULL,
  body_region VARCHAR(120) NOT NULL,
  template_fields TEXT NULL,
  instructions TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_templates_name (clinic_id, name),
  KEY idx_templates_region (clinic_id, body_region, is_active),
  CONSTRAINT fk_templates_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS exercise_library (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(190) NOT NULL,
  body_region VARCHAR(120) NOT NULL,
  category VARCHAR(120) NULL,
  instructions TEXT NULL,
  default_sets INT UNSIGNED NULL,
  default_reps INT UNSIGNED NULL,
  default_duration_min INT UNSIGNED NULL,
  intensity ENUM('low','moderate','high') NOT NULL DEFAULT 'moderate',
  equipment VARCHAR(255) NULL,
  precautions TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_exercises_name (clinic_id, name),
  KEY idx_exercises_region (clinic_id, body_region, is_active),
  CONSTRAINT fk_exercises_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_exercises_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS communication_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NULL,
  channel ENUM('phone','sms','whatsapp','email','in_person','other') NOT NULL DEFAULT 'phone',
  direction ENUM('outgoing','incoming','internal') NOT NULL DEFAULT 'outgoing',
  subject VARCHAR(190) NOT NULL,
  message TEXT NULL,
  status ENUM('logged','queued','sent','failed','received') NOT NULL DEFAULT 'logged',
  related_type VARCHAR(60) NULL,
  related_id VARCHAR(60) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comms_patient (clinic_id, patient_id, created_at),
  KEY idx_comms_clinic (clinic_id, created_at),
  CONSTRAINT fk_comms_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_comms_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE SET NULL,
  CONSTRAINT fk_comms_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  assigned_to INT UNSIGNED NULL,
  assigned_role VARCHAR(30) NULL,
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  due_date DATE NULL,
  completed_at DATETIME NULL,
  completed_by INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_tasks_assignee (clinic_id, assigned_to, status, due_date),
  KEY idx_tasks_role (clinic_id, assigned_role, status),
  CONSTRAINT fk_tasks_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_tasks_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_tasks_completer FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  audience_role VARCHAR(30) NULL,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  starts_on DATE NULL,
  ends_on DATE NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_announcements_clinic (clinic_id, is_active, is_pinned),
  CONSTRAINT fk_announcements_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_announcements_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL DEFAULT 'info',
  title VARCHAR(190) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user_notif (clinic_id, user_id, is_read, id),
  CONSTRAINT fk_user_notif_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_user_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN department_id INT UNSIGNED NULL AFTER role;
ALTER TABLE users ADD CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES clinic_departments(id) ON DELETE SET NULL;
ALTER TABLE appointments ADD COLUMN department_id INT UNSIGNED NULL AFTER room;
ALTER TABLE appointments ADD COLUMN queue_status ENUM('not_arrived','waiting','called','in_room','in_treatment','completed','left','no_show') NOT NULL DEFAULT 'not_arrived' AFTER status;
ALTER TABLE appointments ADD COLUMN queue_no INT UNSIGNED NULL AFTER queue_status;
ALTER TABLE appointments ADD COLUMN queue_priority ENUM('normal','urgent') NOT NULL DEFAULT 'normal' AFTER queue_no;
ALTER TABLE appointments ADD COLUMN checked_in_at DATETIME NULL AFTER queue_priority;
ALTER TABLE appointments ADD COLUMN called_at DATETIME NULL AFTER checked_in_at;
ALTER TABLE appointments ADD KEY idx_appt_queue (clinic_id, appointment_date, queue_status, queue_no);
ALTER TABLE appointments ADD CONSTRAINT fk_appt_department FOREIGN KEY (department_id) REFERENCES clinic_departments(id) ON DELETE SET NULL;
ALTER TABLE patients ADD COLUMN portal_status ENUM('not_invited','invited','active','disabled') NOT NULL DEFAULT 'not_invited' AFTER is_archived;
ALTER TABLE payments ADD COLUMN payment_type ENUM('payment','advance','refund','adjustment') NOT NULL DEFAULT 'payment' AFTER method;
ALTER TABLE payments ADD KEY idx_payments_type (clinic_id, payment_type, paid_on);
ALTER TABLE physio_assessments ADD COLUMN template_id INT UNSIGNED NULL AFTER treatment_plan_id;
ALTER TABLE physio_assessments ADD COLUMN body_region VARCHAR(120) NULL AFTER template_id;
ALTER TABLE physio_assessments ADD COLUMN template_data TEXT NULL AFTER body_region;
ALTER TABLE physio_assessments ADD KEY idx_physio_region (clinic_id, body_region, status);
ALTER TABLE physio_assessments ADD CONSTRAINT fk_physio_template FOREIGN KEY (template_id) REFERENCES assessment_templates(id) ON DELETE SET NULL;
ALTER TABLE therapy_sessions ADD COLUMN exercise_id INT UNSIGNED NULL AFTER appointment_id;
ALTER TABLE therapy_sessions ADD COLUMN exercise_sets INT UNSIGNED NULL AFTER duration_min;
ALTER TABLE therapy_sessions ADD COLUMN exercise_reps INT UNSIGNED NULL AFTER exercise_sets;
ALTER TABLE therapy_sessions ADD COLUMN intensity ENUM('low','moderate','high') NULL AFTER exercise_reps;
ALTER TABLE therapy_sessions ADD COLUMN equipment_used VARCHAR(255) NULL AFTER intensity;
ALTER TABLE therapy_sessions ADD CONSTRAINT fk_sessions_exercise FOREIGN KEY (exercise_id) REFERENCES exercise_library(id) ON DELETE SET NULL;
ALTER TABLE physio_sessions ADD COLUMN exercise_id INT UNSIGNED NULL AFTER patient_id;
ALTER TABLE physio_sessions ADD COLUMN duration_min INT UNSIGNED NULL AFTER session_date;
ALTER TABLE physio_sessions ADD COLUMN exercise_sets INT UNSIGNED NULL AFTER duration_min;
ALTER TABLE physio_sessions ADD COLUMN exercise_reps INT UNSIGNED NULL AFTER exercise_sets;
ALTER TABLE physio_sessions ADD COLUMN intensity ENUM('low','moderate','high') NULL AFTER exercise_reps;
ALTER TABLE physio_sessions ADD COLUMN equipment_used VARCHAR(255) NULL AFTER intensity;
ALTER TABLE physio_sessions ADD CONSTRAINT fk_physess_exercise FOREIGN KEY (exercise_id) REFERENCES exercise_library(id) ON DELETE SET NULL;

INSERT IGNORE INTO settings (clinic_id, setting_key, setting_value) VALUES
(1, 'cancellation_policy', 'Please cancel or reschedule at least 4 hours before your appointment.'),
(1, 'late_policy', 'Arriving more than 15 minutes late may shorten or reschedule your session.'),
(1, 'refund_policy', 'Unused package sessions may be refunded with admin approval. Refunds are recorded on the invoice.'),
(1, 'portal_enabled', '0'),
(1, 'portal_welcome_note', 'Welcome to HealWell. Your appointments, balance and home exercises will appear here.');

INSERT IGNORE INTO clinic_departments (clinic_id, name, description) VALUES
(1, 'Physiotherapy', 'General physiotherapy assessment and treatment'),
(1, 'Sports Rehabilitation', 'Sports injury rehabilitation and return-to-sport');
INSERT IGNORE INTO clinic_rooms (clinic_id, name, capacity) VALUES
(1, 'Room 1', 1),
(1, 'Room 2', 1),
(1, 'Gym Area', 6);
INSERT IGNORE INTO assessment_templates (clinic_id, name, body_region, template_fields, instructions) VALUES
(1, 'Lumbar spine assessment', 'Lower back', 'SLR right (degrees)\nSLR left (degrees)\nSlump test\nLumbar flexion (degrees)\nLumbar extension (degrees)', 'Record each field as Field: value in the assessment.'),
(1, 'Knee assessment', 'Knee', 'Knee flexion ROM (degrees)\nKnee extension lag\nEffusion grade\nLachman / drawer test\nSingle-leg balance (seconds)', 'Compare with the other side.'),
(1, 'Shoulder assessment', 'Shoulder', 'Flexion ROM (degrees)\nAbduction ROM (degrees)\nExternal rotation ROM (degrees)\nPainful arc\nRotator cuff strength (0-5)', 'Note pain location during each movement.');
INSERT IGNORE INTO exercise_library (clinic_id, name, body_region, category, instructions, default_sets, default_reps, default_duration_min, intensity, equipment, precautions) VALUES
(1, 'McKenzie press-up', 'Lower back', 'Mobility', 'Prone press-up keeping hips on the floor, as advised by your physiotherapist.', 3, 10, 5, 'low', 'Treatment bed / mat', 'Stop if leg pain increases; clinician to confirm suitability.'),
(1, 'Glute bridge', 'Hip / Pelvis', 'Strengthening', 'Lift hips until shoulders, hips and knees form a straight line; lower slowly.', 3, 12, 5, 'moderate', 'Mat', 'Keep ribs down; stop if sharp pain.'),
(1, 'Quadriceps sets', 'Knee', 'Strengthening', 'Tighten thigh muscle and press knee gently into the bed; hold 5 seconds.', 3, 10, 5, 'low', 'None', 'Suitable early-stage only if clinician advises.'),
(1, 'Heel slides', 'Knee', 'Mobility', 'Slide heel toward you to bend the knee within comfort, then straighten.', 3, 10, 5, 'low', 'Mat / towel', 'Do not force through sharp pain.'),
(1, 'Pendulum swing', 'Shoulder', 'Mobility', 'Lean forward, let arm hang relaxed and swing in small circles.', 2, 10, 3, 'low', 'None', 'Keep shoulder relaxed; small range first.'),
(1, 'Chin tucks', 'Neck', 'Posture', 'Draw chin straight back as if making a double chin; hold 5 seconds.', 3, 10, 3, 'low', 'None', 'Stop if dizziness or arm symptoms increase.');
