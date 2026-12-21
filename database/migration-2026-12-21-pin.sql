-- HEALWELL additive migration 2026-12-21 (PIN login + screen lock)
-- Adds three nullable/defaulted columns to users for the optional 4-6 digit
-- PIN login (select user + keypad), manual/inactivity screen lock, and the
-- 5-attempt / 60-second PIN lockout. PINs are stored only as password_hash()
-- hashes in pin_hash; the plain PIN is never stored or logged.
--
-- HOW TO APPLY (existing install): back up first (Backup page + uploads/),
-- make sure database/migration-2026-12-21.sql and
-- database/migration-2026-12-21-advanced.sql have already been applied, then
-- import this file once in phpMyAdmin
-- (or: mysql -u USER -p DBNAME < database/migration-2026-12-21-pin.sql).
-- Run order: migration-2026-12-21.sql -> migration-2026-12-21-advanced.sql
--             -> migration-2026-12-21-pin.sql (this file, last).
-- It only ADDs columns; it never drops, rewrites or deletes data, so existing
-- users keep their password login and simply have no PIN until they set one
-- (they are prompted, set-or-skip, at their next password login).
-- Each ADD COLUMN is information_schema-guarded, so this file is safely
-- re-runnable: a second import is a no-op instead of a "Duplicate column"
-- error. Fresh installs do NOT need this file: database/schema.sql already
-- contains these columns (setup.php also applies this file tolerantly).
-- Until this migration is applied the app degrades gracefully: PIN login,
-- screen lock and PIN settings are hidden with a notice and email/password
-- login keeps working exactly as before.
SET NAMES utf8mb4;

SET @hw_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'pin_hash');
SET @hw_sql := IF(@hw_col = 0,
  'ALTER TABLE users ADD COLUMN pin_hash VARCHAR(255) NULL AFTER password_hash',
  'SELECT 1');
PREPARE hw_stmt FROM @hw_sql;
EXECUTE hw_stmt;
DEALLOCATE PREPARE hw_stmt;

SET @hw_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'pin_attempts');
SET @hw_sql := IF(@hw_col = 0,
  'ALTER TABLE users ADD COLUMN pin_attempts INT NOT NULL DEFAULT 0 AFTER pin_hash',
  'SELECT 1');
PREPARE hw_stmt FROM @hw_sql;
EXECUTE hw_stmt;
DEALLOCATE PREPARE hw_stmt;

SET @hw_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'pin_locked_until');
SET @hw_sql := IF(@hw_col = 0,
  'ALTER TABLE users ADD COLUMN pin_locked_until DATETIME NULL AFTER pin_attempts',
  'SELECT 1');
PREPARE hw_stmt FROM @hw_sql;
EXECUTE hw_stmt;
DEALLOCATE PREPARE hw_stmt;
