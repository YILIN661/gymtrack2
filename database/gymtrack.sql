-- Gym Tracker database
-- Import this file in phpMyAdmin (Import tab) or: mysql -u root < gymtrack.sql
-- WARNING: it drops and recreates the four tables below, so rows already in them are lost.

CREATE DATABASE IF NOT EXISTS `gym_tracker` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gym_tracker`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `plan_records`;
DROP TABLE IF EXISTS `workout_logs`;
DROP TABLE IF EXISTS `exercises`;
DROP TABLE IF EXISTS `user_passwords`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- users: members and the admin account share one table (role decides which)
-- username is the login name: the gym ID (IF-XXXXX) for members, "admin" for the admin
-- Password holds the bcrypt hash of the password, never the password itself
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `role` enum('member','admin') NOT NULL DEFAULT 'member',
  `name` varchar(100) NOT NULL,
  `email` varchar(254) NOT NULL,
  `Password` varchar(255) NOT NULL,
  `branch` varchar(100) NOT NULL,
  `plan` enum('monthly','yearly') DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` int DEFAULT NULL,
  `avatar` mediumtext,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_branch` (`branch`),
  KEY `idx_users_expires_on` (`expires_on`),
  CONSTRAINT `fk_users_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- plan_records: one row each time a member joins a plan (the plan history on the profile page)
-- users.plan and users.expires_on hold the current membership that the admin page shows
CREATE TABLE `plan_records` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ref` varchar(20) NOT NULL,
  `member_id` int NOT NULL,
  `plan` enum('monthly','yearly') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` varchar(30) NOT NULL,
  `start_date` date NOT NULL,
  `expires_on` date NOT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_plan_ref` (`ref`),
  KEY `idx_plan_member` (`member_id`,`created_at`),
  CONSTRAINT `fk_plan_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `exercises` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `muscle_group` enum('chest','back','legs','shoulders','arms','core') NOT NULL,
  `created_by` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `idx_muscle` (`muscle_group`),
  KEY `fk_exercises_created_by` (`created_by`),
  CONSTRAINT `fk_exercises_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `workout_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `client_uuid` char(36) DEFAULT NULL,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` smallint NOT NULL,
  `unit` enum('kg','lb') NOT NULL DEFAULT 'kg',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_uuid` (`client_uuid`),
  KEY `idx_member_date` (`member_id`,`workout_date`),
  KEY `idx_member_exercise` (`member_id`,`exercise_id`),
  KEY `fk_logs_exercise` (`exercise_id`),
  CONSTRAINT `fk_logs_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_logs_exercise` FOREIGN KEY (`exercise_id`) REFERENCES `exercises` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starting data: exercise list
INSERT INTO `exercises` (`id`, `name`, `muscle_group`, `created_by`, `is_active`) VALUES
(1, 'Bench Press', 'chest', NULL, 1),
(2, 'Incline Dumbbell Press', 'chest', NULL, 1),
(3, 'Push-up', 'chest', NULL, 1),
(4, 'Deadlift', 'back', NULL, 1),
(5, 'Lat Pulldown', 'back', NULL, 1),
(6, 'Barbell Row', 'back', NULL, 1),
(7, 'Squat', 'legs', NULL, 1),
(8, 'Leg Press', 'legs', NULL, 1),
(9, 'Lunges', 'legs', NULL, 1),
(10, 'Overhead Press', 'shoulders', NULL, 1),
(11, 'Lateral Raise', 'shoulders', NULL, 1),
(12, 'Bicep Curl', 'arms', NULL, 1),
(13, 'Tricep Pushdown', 'arms', NULL, 1),
(14, 'Plank', 'core', NULL, 1),
(15, 'Crunch', 'core', NULL, 1);

-- Starting data: the admin account (log in at admin.html with username admin / password Admin123)
-- Change this password once you are in; the stored value is a bcrypt hash
INSERT INTO `users` (`id`, `username`, `role`, `name`, `email`, `Password`, `branch`, `must_change_password`) VALUES
(1, 'admin', 'admin', 'Administrator', 'admin@invinciblefitness.local', '$2y$10$9Old3BPsC771EiN9MeiAtekfH2sywLZZM3W7exeb0gjkJKuAefsLy', 'Head office', 0);