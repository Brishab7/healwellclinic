-- HEALWELL Clinic Management System — database schema (MySQL 5.7+/MariaDB 10.3+, InnoDB, utf8mb4)
-- Every business table carries clinic_id for future multi-clinic SaaS isolation (default clinic = 1).
SET NAMES utf8mb4;
SET time_zone = '+05:45';

CREATE TABLE IF NOT EXISTS clinics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(80) NOT NULL UNIQUE,
  address VARCHAR(255) NULL, phone VARCHAR(60) NULL, mobile VARCHAR(60) NULL,
  email VARCHAR(190) NULL, website VARCHAR(190) NULL, logo VARCHAR(255) NULL,
  registration_no VARCHAR(120) NULL, timezone VARCHAR(60) NOT NULL DEFAULT 'Asia/Kathmandu',
  currency VARCHAR(10) NOT NULL DEFAULT 'NPR',
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  pin_hash VARCHAR(255) NULL,
  pin_attempts INT NOT NULL DEFAULT 0,
  pin_locked_until DATETIME NULL,
  role ENUM('admin','doctor','receptionist','accountant','staff') NOT NULL DEFAULT 'receptionist',
  phone VARCHAR(60) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_clinic_email (clinic_id, email),
  KEY idx_users_clinic_role (clinic_id, role),
  CONSTRAINT fk_users_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL,
  full_name VARCHAR(190) NOT NULL,
  qualification VARCHAR(190) NULL, specialization VARCHAR(190) NULL,
  registration_no VARCHAR(120) NULL,
  phone VARCHAR(60) NULL, email VARCHAR(190) NULL,
  working_days VARCHAR(40) NOT NULL DEFAULT '0,1,2,3,4,5',
  start_time TIME NOT NULL DEFAULT '08:00:00', end_time TIME NOT NULL DEFAULT '20:00:00',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_doctors_clinic (clinic_id, is_active),
  UNIQUE KEY uq_doctors_clinic_user (clinic_id, user_id),
  CONSTRAINT fk_doctors_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL,
  full_name VARCHAR(190) NOT NULL, position VARCHAR(120) NOT NULL,
  department VARCHAR(120) NULL, phone VARCHAR(60) NULL, email VARCHAR(190) NULL,
  joining_date DATE NULL, salary DECIMAL(12,2) NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_staff_clinic (clinic_id, status),
  CONSTRAINT fk_staff_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS patients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_code VARCHAR(30) NULL,
  full_name VARCHAR(190) NOT NULL,
  gender ENUM('male','female','other') NULL,
  dob DATE NULL,
  phone VARCHAR(40) NOT NULL, alt_phone VARCHAR(40) NULL, email VARCHAR(190) NULL,
  address VARCHAR(255) NULL, emergency_contact VARCHAR(190) NULL,
  blood_group VARCHAR(10) NULL, occupation VARCHAR(120) NULL,
  photo VARCHAR(255) NULL,
  medical_history TEXT NULL, allergies TEXT NULL, conditions TEXT NULL,
  referral_source VARCHAR(120) NULL, remarks TEXT NULL,
  registered_on DATE NOT NULL,
  is_archived TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_patients_code (clinic_id, patient_code),
  KEY idx_patients_search (clinic_id, full_name, phone),
  KEY idx_patients_reg (clinic_id, registered_on),
  KEY idx_patients_phone (clinic_id, phone),
  CONSTRAINT fk_patients_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_patients_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(190) NOT NULL, category VARCHAR(120) NULL, description TEXT NULL,
  price DECIMAL(12,2) NOT NULL DEFAULT 0,
  default_duration_min INT UNSIGNED NOT NULL DEFAULT 30,
  sessions_included INT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_services_clinic (clinic_id, is_active),
  CONSTRAINT fk_services_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NOT NULL,
  appointment_date DATE NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL,
  type VARCHAR(80) NOT NULL DEFAULT 'Consultation',
  room VARCHAR(80) NULL,
  reason VARCHAR(255) NULL, notes TEXT NULL,
  booking_source ENUM('walk_in','phone','website','other') NOT NULL DEFAULT 'walk_in',
  status ENUM('booked','confirmed','checked_in','in_progress','completed','no_show','cancelled','rescheduled','pending_approval') NOT NULL DEFAULT 'booked',
  created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_appt_day (clinic_id, appointment_date, doctor_id, start_time),
  KEY idx_appt_patient (clinic_id, patient_id, appointment_date),
  KEY idx_appt_status (clinic_id, status, appointment_date),
  KEY idx_appt_room (clinic_id, appointment_date, room),
  CONSTRAINT fk_appt_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id),
  CONSTRAINT fk_appt_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_appt_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS treatment_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NULL,
  main_complaint VARCHAR(255) NOT NULL, diagnosis VARCHAR(255) NULL,
  affected_area VARCHAR(190) NULL, initial_assessment TEXT NULL,
  objectives TEXT NULL, recommended_therapy TEXT NULL,
  planned_sessions INT UNSIGNED NOT NULL DEFAULT 1,
  frequency VARCHAR(80) NULL,
  start_date DATE NOT NULL, expected_end_date DATE NULL,
  status ENUM('active','completed','paused','cancelled') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_plans_patient (clinic_id, patient_id, status),
  KEY idx_plans_doctor (clinic_id, doctor_id, status),
  CONSTRAINT fk_plans_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_plans_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_plans_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id),
  CONSTRAINT fk_plans_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL,
  CONSTRAINT fk_plans_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS therapy_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  treatment_plan_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NOT NULL,
  appointment_id INT UNSIGNED NULL,
  session_no INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  therapy_performed TEXT NULL, duration_min INT UNSIGNED NULL,
  pain_before TINYINT UNSIGNED NULL, pain_after TINYINT UNSIGNED NULL,
  condition_before TEXT NULL, treatment_notes TEXT NULL,
  patient_response TEXT NULL, condition_after TEXT NULL,
  home_exercise TEXT NULL, next_appointment_date DATE NULL,
  status ENUM('scheduled','completed','missed','cancelled') NOT NULL DEFAULT 'completed',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sessions_plan_no (treatment_plan_id, session_no),
  KEY idx_sessions_plan (clinic_id, treatment_plan_id, session_no),
  KEY idx_sessions_patient (clinic_id, patient_id, session_date),
  CONSTRAINT fk_sessions_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_sessions_plan FOREIGN KEY (treatment_plan_id) REFERENCES treatment_plans(id),
  CONSTRAINT fk_sessions_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_sessions_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id),
  CONSTRAINT fk_sessions_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  CONSTRAINT fk_sessions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  invoice_no VARCHAR(40) NOT NULL,
  invoice_date DATE NOT NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0, discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0, tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('unpaid','partially_paid','paid','refunded','cancelled') NOT NULL DEFAULT 'unpaid',
  notes TEXT NULL, submit_token VARCHAR(64) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoices_no (clinic_id, invoice_no),
  UNIQUE KEY uq_invoices_token (submit_token),
  KEY idx_invoices_patient (clinic_id, patient_id, invoice_date),
  KEY idx_invoices_status (clinic_id, status, invoice_date),
  CONSTRAINT fk_invoices_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_invoices_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_invoices_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoice_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  invoice_id INT UNSIGNED NOT NULL, service_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  sessions_included INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_items_invoice (invoice_id),
  CONSTRAINT fk_items_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  invoice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
  receipt_no VARCHAR(40) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method ENUM('cash','esewa','khalti','fonepay','bank','wallet','qr','other') NOT NULL DEFAULT 'cash',
  reference VARCHAR(120) NULL, paid_on DATE NOT NULL, notes TEXT NULL,
  is_reversal TINYINT(1) NOT NULL DEFAULT 0,
  submit_token VARCHAR(64) NULL,
  received_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payments_receipt (clinic_id, receipt_no),
  UNIQUE KEY uq_payments_token (submit_token),
  KEY idx_payments_invoice (invoice_id),
  KEY idx_payments_day (clinic_id, paid_on),
  CONSTRAINT fk_payments_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id),
  CONSTRAINT fk_payments_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_payments_receiver FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  category ENUM('xray','mri','ct','report','prescription','referral','photo','other') NOT NULL DEFAULT 'other',
  title VARCHAR(190) NOT NULL, description TEXT NULL,
  stored_name VARCHAR(120) NOT NULL, original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NOT NULL, file_size INT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_docs_patient (clinic_id, patient_id, created_at),
  CONSTRAINT fk_docs_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_docs_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
  CONSTRAINT fk_docs_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  category VARCHAR(80) NOT NULL, description VARCHAR(255) NOT NULL,
  amount DECIMAL(12,2) NOT NULL, expense_date DATE NOT NULL,
  method ENUM('cash','esewa','khalti','fonepay','bank','wallet','qr','other') NOT NULL DEFAULT 'cash',
  reference VARCHAR(120) NULL, remarks TEXT NULL,
  is_salary TINYINT(1) NOT NULL DEFAULT 0, staff_id INT UNSIGNED NULL,
  recorded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_expenses_month (clinic_id, expense_date, category),
  CONSTRAINT fk_expenses_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_expenses_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL,
  CONSTRAINT fk_expenses_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  setting_key VARCHAR(80) NOT NULL, setting_value TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (clinic_id, setting_key),
  CONSTRAINT fk_settings_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL, username VARCHAR(190) NULL,
  action VARCHAR(80) NOT NULL, module VARCHAR(80) NOT NULL,
  record_id VARCHAR(60) NULL, summary VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_clinic (clinic_id, created_at),
  KEY idx_activity_module (clinic_id, module, record_id),
  CONSTRAINT fk_activity_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS backups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  file_name VARCHAR(190) NOT NULL, file_size INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_backups_clinic (clinic_id, created_at),
  CONSTRAINT fk_backups_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id),
  CONSTRAINT fk_backups_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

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
  category ENUM('equipment','supplies') NOT NULL DEFAULT 'equipment',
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
