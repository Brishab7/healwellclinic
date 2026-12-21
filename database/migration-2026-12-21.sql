-- HEALWELL additive migration 2026-12-21
-- Roles (accountant/lab/pharmacist/staff), appointment room, session pain scores,
-- Nepal payment methods (esewa/khalti/fonepay), physio, inventory, attendance/leave,
-- patient consent/discharge.
--
-- HOW TO APPLY (existing install): back up first, then import this file once in
-- phpMyAdmin (or: mysql -u USER -p DBNAME < database/migration-2026-12-21.sql).
-- It only ADDs columns/tables and WIDENs enums; it never drops or rewrites data,
-- so existing patients/invoices/users are untouched. The ADD COLUMN / ADD KEY
-- statements are not re-runnable in plain MySQL (second run errors with
-- "Duplicate column/key" and stops) -- that error means it was already applied.
-- setup.php applies this file tolerantly on fresh installs (schema.sql already
-- contains everything, duplicate-column errors are ignored there).
SET NAMES utf8mb4;

ALTER TABLE users MODIFY role ENUM('admin','doctor','receptionist','accountant','lab','pharmacist','staff') NOT NULL DEFAULT 'receptionist';

ALTER TABLE appointments ADD COLUMN room VARCHAR(80) NULL AFTER type;
ALTER TABLE appointments ADD KEY idx_appt_room (clinic_id, appointment_date, room);

ALTER TABLE therapy_sessions ADD COLUMN pain_before TINYINT UNSIGNED NULL AFTER duration_min;
ALTER TABLE therapy_sessions ADD COLUMN pain_after TINYINT UNSIGNED NULL AFTER pain_before;

ALTER TABLE payments MODIFY method ENUM('cash','esewa','khalti','fonepay','bank','wallet','qr','other') NOT NULL DEFAULT 'cash';
ALTER TABLE expenses MODIFY method ENUM('cash','esewa','khalti','fonepay','bank','wallet','qr','other') NOT NULL DEFAULT 'cash';

ALTER TABLE patients ADD KEY idx_patients_phone (clinic_id, phone);

-- ===== 2026-12-21 upgrade: physio, inventory, attendance/leave, consent/discharge =====
CREATE TABLE IF NOT EXISTS physio_assessments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NULL,
  treatment_plan_id INT UNSIGNED NULL,
  assessment_date DATE NOT NULL,
  chief_complaint VARCHAR(255) NOT NULL,
  pain_scale TINYINT UNSIGNED NULL,
  pain_location VARCHAR(190) NULL,
  pain_duration VARCHAR(120) NULL,
  pain_type VARCHAR(120) NULL,
  aggravating_factors TEXT NULL,
  relieving_factors TEXT NULL,
  rom_notes TEXT NULL,
  strength_notes TEXT NULL,
  posture_notes TEXT NULL,
  special_tests TEXT NULL,
  diagnosis VARCHAR(255) NULL,
  goals TEXT NULL,
  precautions TEXT NULL,
  treatment_plan TEXT NULL,
  home_exercise TEXT NULL,
  review_date DATE NULL,
  status ENUM('active','completed','discharged','paused') NOT NULL DEFAULT 'active',
  assessed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_physio_patient (clinic_id, patient_id, assessment_date),
  KEY idx_physio_doctor (clinic_id, doctor_id, status),
  KEY idx_physio_review (clinic_id, review_date, status),
  CONSTRAINT fk_physio_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_physio_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_physio_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_physio_plan FOREIGN KEY (treatment_plan_id) REFERENCES treatment_plans(id) ON DELETE SET NULL,
  CONSTRAINT fk_physio_assessor FOREIGN KEY (assessed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS physio_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  assessment_id INT UNSIGNED NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  pain_before TINYINT UNSIGNED NULL,
  pain_after TINYINT UNSIGNED NULL,
  therapy_performed TEXT NULL,
  rom_progress TEXT NULL,
  strength_progress TEXT NULL,
  progress_notes TEXT NULL,
  home_exercise TEXT NULL,
  next_session_date DATE NULL,
  recorded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_physio_sess_assessment (clinic_id, assessment_id, session_date),
  KEY idx_physio_sess_patient (clinic_id, patient_id, session_date),
  CONSTRAINT fk_physess_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_physess_assessment FOREIGN KEY (assessment_id) REFERENCES physio_assessments(id),
  CONSTRAINT fk_physess_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_physess_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suppliers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(190) NOT NULL,
  contact_person VARCHAR(190) NULL, phone VARCHAR(60) NULL, email VARCHAR(190) NULL,
  address VARCHAR(255) NULL, pan_vat VARCHAR(60) NULL, notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_suppliers_clinic (clinic_id, is_active, name),
  CONSTRAINT fk_suppliers_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  supplier_id INT UNSIGNED NULL,
  name VARCHAR(190) NOT NULL,
  sku VARCHAR(80) NULL,
  category ENUM('medicine','equipment','consumable','other') NOT NULL DEFAULT 'medicine',
  unit VARCHAR(40) NOT NULL DEFAULT 'pcs',
  quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
  reorder_level DECIMAL(12,2) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  batch_no VARCHAR(80) NULL,
  expiry_date DATE NULL,
  location VARCHAR(120) NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inventory_sku (clinic_id, sku),
  KEY idx_inventory_clinic (clinic_id, is_active, category),
  KEY idx_inventory_expiry (clinic_id, expiry_date),
  KEY idx_inventory_stock (clinic_id, quantity),
  CONSTRAINT fk_inventory_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_inventory_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventory_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  item_id INT UNSIGNED NOT NULL,
  supplier_id INT UNSIGNED NULL,
  type ENUM('in','out','adjustment','expired','damaged','return') NOT NULL,
  quantity DECIMAL(12,2) NOT NULL,
  balance_after DECIMAL(12,2) NOT NULL,
  unit_cost DECIMAL(12,2) NULL,
  reference VARCHAR(120) NULL,
  reason VARCHAR(255) NULL,
  transaction_date DATE NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_invtx_item (clinic_id, item_id, transaction_date),
  KEY idx_invtx_day (clinic_id, transaction_date, type),
  CONSTRAINT fk_invtx_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_invtx_item FOREIGN KEY (item_id) REFERENCES inventory_items(id),
  CONSTRAINT fk_invtx_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  CONSTRAINT fk_invtx_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_attendance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  staff_id INT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  status ENUM('present','absent','late','half_day','leave','holiday') NOT NULL DEFAULT 'present',
  check_in TIME NULL, check_out TIME NULL,
  notes VARCHAR(255) NULL,
  recorded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attendance_day (clinic_id, staff_id, attendance_date),
  KEY idx_attendance_day (clinic_id, attendance_date, status),
  CONSTRAINT fk_attendance_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_attendance_staff FOREIGN KEY (staff_id) REFERENCES staff(id),
  CONSTRAINT fk_attendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  staff_id INT UNSIGNED NOT NULL,
  leave_type ENUM('sick','casual','annual','unpaid','other') NOT NULL DEFAULT 'casual',
  start_date DATE NOT NULL, end_date DATE NOT NULL,
  days DECIMAL(6,2) NOT NULL DEFAULT 1,
  reason VARCHAR(255) NULL,
  status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_leave_clinic (clinic_id, status, start_date),
  KEY idx_leave_staff (clinic_id, staff_id, start_date),
  CONSTRAINT fk_leave_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_leave_staff FOREIGN KEY (staff_id) REFERENCES staff(id),
  CONSTRAINT fk_leave_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_leave_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS patient_consents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  consent_type ENUM('treatment','data','photo','other') NOT NULL DEFAULT 'treatment',
  consent_text TEXT NULL,
  agreed_by_name VARCHAR(190) NULL,
  relationship VARCHAR(80) NULL,
  status ENUM('given','withdrawn') NOT NULL DEFAULT 'given',
  consented_on DATE NOT NULL,
  notes VARCHAR(255) NULL,
  recorded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_consents_patient (clinic_id, patient_id, consented_on),
  CONSTRAINT fk_consents_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_consents_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_consents_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS patient_discharges (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NULL,
  discharge_date DATE NOT NULL,
  diagnosis VARCHAR(255) NULL,
  treatment_summary TEXT NULL,
  outcome TEXT NULL,
  home_advice TEXT NULL,
  follow_up_date DATE NULL,
  recorded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_discharges_patient (clinic_id, patient_id, discharge_date),
  CONSTRAINT fk_discharges_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_discharges_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_discharges_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_discharges_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- New settings defaults (only inserted when missing; admin values are never overwritten).
INSERT IGNORE INTO settings (clinic_id, setting_key, setting_value) VALUES
(1, 'default_discount_percent', '0'),
(1, 'max_discount_percent', '100'),
(1, 'tax_enabled', '1'),
(1, 'tax_label', 'Tax'),
(1, 'default_payment_method', 'cash'),
(1, 'clinic_rooms', 'Room 1, Room 2, Gym Area'),
(1, 'brand_name', 'HEALWELL'),
(1, 'brand_tagline', 'Clinic Management'),
(1, 'brand_primary_color', ''),
(1, 'brand_accent_color', ''),
(1, 'theme_default', 'light'),
(1, 'consent_text', 'I consent to physiotherapy assessment and treatment at HealWell, and to my clinical records being stored securely by the clinic for my care.');
