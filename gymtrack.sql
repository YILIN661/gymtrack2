-- =====================================================================
-- Gym Tracker  |  database/001_initial.sql  |  Version 1
-- Engine: MySQL / MariaDB (XAMPP)   Charset: utf8mb4
--
-- Decisions built into this schema:
--   * Manager creates member accounts; members only log in
--   * Phone number is the unique login, email is optional
--   * No plans/payments yet: renewal updates users.expiry_date
--   * Button check-in/out now; QR/GPS columns kept (nullable) for later
--   * Workout log = one row per weight + reps entry
--   * Membership status, PR, and totals are QUERIES, not stored columns
--   * Later additions go in 002_*.sql, 003_*.sql (never edit this file
--     after teammates have data)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS gym_tracker
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gym_tracker;

SET time_zone = '+08:00';  -- Philippine time for this session

-- ---------------------------------------------------------------------
-- USERS (members and managers)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  role                 ENUM('member','manager') NOT NULL,
  name                 VARCHAR(100) NOT NULL,
  phone                VARCHAR(20)  NOT NULL UNIQUE,      -- login ID, store digits only
  email                VARCHAR(100) NULL UNIQUE,          -- optional
  password_hash        VARCHAR(255) NOT NULL,
  must_change_password TINYINT(1)   NOT NULL DEFAULT 1,   -- force change on first login
  expiry_date          DATE NULL,                          -- members only; status derived from this
  is_active            TINYINT(1)   NOT NULL DEFAULT 1,    -- manager can deactivate
  created_by           INT NULL,                           -- manager who created the account
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_users_role_expiry (role, expiry_date)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CHECK-INS
-- ---------------------------------------------------------------------
CREATE TABLE checkins (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  client_uuid  CHAR(36) NULL UNIQUE,                       -- for offline sync later
  member_id    INT NOT NULL,
  check_in     DATETIME NOT NULL,
  check_out    DATETIME NULL,                              -- NULL = still inside
  source       VARCHAR(20) NOT NULL DEFAULT 'member_button', -- member_button / manager / qr_gps (later)
  manual_by    INT NULL,                                   -- manager who entered or corrected it
  auto_closed  TINYINT(1) NOT NULL DEFAULT 0,              -- closed by the 3-hour / 10 PM rule
  status       VARCHAR(20) NOT NULL DEFAULT 'valid',       -- valid / flagged (GPS later)
  lat_in       DECIMAL(9,6) NULL,
  lng_in       DECIMAL(9,6) NULL,
  lat_out      DECIMAL(9,6) NULL,
  lng_out      DECIMAL(9,6) NULL,
  accuracy_m   SMALLINT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_checkins_member    FOREIGN KEY (member_id) REFERENCES users(id),
  CONSTRAINT fk_checkins_manual_by FOREIGN KEY (manual_by) REFERENCES users(id),
  INDEX idx_checkin_time (check_in),
  INDEX idx_member_open (member_id, check_out)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- EXERCISES (seeded list; members can add their own)
-- Name uniqueness is case-insensitive because of the _ci collation.
-- ---------------------------------------------------------------------
CREATE TABLE exercises (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(80) NOT NULL UNIQUE,
  muscle_group ENUM('chest','back','legs','shoulders','arms','core') NOT NULL,
  created_by   INT NULL,                                   -- NULL = seeded
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_exercises_created_by FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_muscle (muscle_group)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- WORKOUT LOGS (one row = one weight + reps entry)
-- Total workouts logged = COUNT(DISTINCT workout_date) per member
-- PR = MAX(weight) per member per exercise
-- ---------------------------------------------------------------------
CREATE TABLE workout_logs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  client_uuid  CHAR(36) NULL UNIQUE,                       -- for offline sync later
  member_id    INT NOT NULL,
  exercise_id  INT NOT NULL,
  workout_date DATE NOT NULL,
  weight       DECIMAL(6,2) NOT NULL,
  reps         SMALLINT NOT NULL,
  unit         ENUM('kg','lb') NOT NULL DEFAULT 'kg',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_member   FOREIGN KEY (member_id)   REFERENCES users(id),
  CONSTRAINT fk_logs_exercise FOREIGN KEY (exercise_id) REFERENCES exercises(id),
  INDEX idx_member_date (member_id, workout_date),
  INDEX idx_member_exercise (member_id, exercise_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SETTINGS (key/value, so new settings never need a schema change)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  `key`   VARCHAR(50)  NOT NULL PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- AUDIT LOG (renewals, manual check-ins, auto-closes, edits)
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  user_id        INT NULL,                                 -- who did it (NULL = system)
  action         VARCHAR(50) NOT NULL,                     -- renew, manual_checkin, manual_checkout, auto_close, ...
  target_user_id INT NULL,                                 -- member affected
  details        TEXT NULL,                                -- e.g. old and new expiry date
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_time (created_at),
  INDEX idx_audit_target (target_user_id)
) ENGINE=InnoDB;

-- =====================================================================
-- SEED DATA
-- =====================================================================

INSERT INTO settings (`key`, `value`) VALUES
  ('open_time', '09:00'),
  ('close_time', '22:00'),
  ('max_session_hours', '3'),
  ('expiring_soon_days', '7');

INSERT INTO exercises (name, muscle_group) VALUES
  ('Bench Press',            'chest'),
  ('Incline Dumbbell Press', 'chest'),
  ('Push-up',                'chest'),
  ('Deadlift',               'back'),
  ('Lat Pulldown',           'back'),
  ('Barbell Row',            'back'),
  ('Squat',                  'legs'),
  ('Leg Press',              'legs'),
  ('Lunges',                 'legs'),
  ('Overhead Press',         'shoulders'),
  ('Lateral Raise',          'shoulders'),
  ('Bicep Curl',             'arms'),
  ('Tricep Pushdown',        'arms'),
  ('Plank',                  'core'),
  ('Crunch',                 'core');

-- Initial manager account
-- Login: phone 09170000000 / password ChangeMe123
-- must_change_password = 1, so the password must be changed on first login.
INSERT INTO users (role, name, phone, email, password_hash, must_change_password, is_active)
VALUES ('manager', 'Gym Manager', '09170000000', NULL,
        '$2b$10$abcdefghijklmnopqrstuua.EX2BBHcpgesWTPChlA1Ye1eS56PN2',
        1, 1);

-- =====================================================================
-- OPTIONAL TEST MEMBERS (for development only; delete before real use)
-- Same temporary password: ChangeMe123
-- Remove the leading "-- " on each line below to enable.
-- =====================================================================
-- SET @mgr = (SELECT id FROM users WHERE phone = '09170000000');
-- INSERT INTO users (role, name, phone, password_hash, must_change_password, expiry_date, created_by) VALUES
-- ('member', 'Active Member',   '09171111111', '$2b$10$abcdefghijklmnopqrstuua.EX2BBHcpgesWTPChlA1Ye1eS56PN2', 0, DATE_ADD(CURDATE(), INTERVAL 30 DAY), @mgr),
-- ('member', 'Expiring Member', '09172222222', '$2b$10$abcdefghijklmnopqrstuua.EX2BBHcpgesWTPChlA1Ye1eS56PN2', 0, DATE_ADD(CURDATE(), INTERVAL 3 DAY),  @mgr),
-- ('member', 'Expired Member',  '09173333333', '$2b$10$abcdefghijklmnopqrstuua.EX2BBHcpgesWTPChlA1Ye1eS56PN2', 0, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  @mgr);