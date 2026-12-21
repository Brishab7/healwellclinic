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
  role ENUM('admin','doctor','receptionist') NOT NULL DEFAULT 'receptionist',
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
  reason VARCHAR(255) NULL, notes TEXT NULL,
  booking_source ENUM('walk_in','phone','website','other') NOT NULL DEFAULT 'walk_in',
  status ENUM('booked','confirmed','checked_in','in_progress','completed','no_show','cancelled','rescheduled','pending_approval') NOT NULL DEFAULT 'booked',
  created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_appt_day (clinic_id, appointment_date, doctor_id, start_time),
  KEY idx_appt_patient (clinic_id, patient_id, appointment_date),
  KEY idx_appt_status (clinic_id, status, appointment_date),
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
  method ENUM('cash','bank','wallet','qr','other') NOT NULL DEFAULT 'cash',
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
  category ENUM('xray','mri','ct','lab','prescription','referral','photo','other') NOT NULL DEFAULT 'other',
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
  method ENUM('cash','bank','wallet','qr','other') NOT NULL DEFAULT 'cash',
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
