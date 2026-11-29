-- Gym Tracker database (gym_tracker), full schema plus starting data
-- Import in phpMyAdmin. This REPLACES the users, exercises and workout_logs tables.
-- Premade admin login: username admin, password Admin@Gym2026

CREATE DATABASE IF NOT EXISTS `gym_tracker` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gym_tracker`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

DROP TABLE IF EXISTS `workout_logs`;
DROP TABLE IF EXISTS `exercises`;
DROP TABLE IF EXISTS `users`;

-- Registered accounts: members and admins
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gym_id` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('member','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '1',
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan` enum('monthly','yearly') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_gym_id` (`gym_id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `exercises` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `muscle_group` enum('chest','back','legs','shoulders','arms','core') COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `fk_exercises_created_by` (`created_by`),
  KEY `idx_muscle` (`muscle_group`),
  CONSTRAINT `fk_exercises_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `workout_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `client_uuid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` smallint NOT NULL,
  `unit` enum('kg','lb') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kg',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_uuid` (`client_uuid`),
  KEY `fk_logs_exercise` (`exercise_id`),
  KEY `idx_member_date` (`member_id`,`workout_date`),
  KEY `idx_member_exercise` (`member_id`,`exercise_id`),
  CONSTRAINT `fk_logs_exercise` FOREIGN KEY (`exercise_id`) REFERENCES `exercises` (`id`),
  CONSTRAINT `fk_logs_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Premade accounts
-- id 1 is the sample member the existing workout log belongs to (no password yet, so it cannot log in)
-- id 2 is the admin: username admin, password Admin@Gym2026 (change it after your first login)
INSERT INTO `users` (`id`, `gym_id`, `name`, `username`, `role`, `password_hash`, `is_active`, `must_change_password`, `email`, `branch`, `plan`, `expires_on`, `is_suspended`, `created_at`) VALUES
(1, 'IF-DEMO1', 'Member', 'member', 'member', '', 1, 1, 'member@example.com', 'Galle', 'monthly', '2026-12-31', 0, '2026-10-17 23:35:08'),
(2, NULL, 'Admin', 'admin', 'admin', '$2y$10$nhcqh5gqnWEkJGjb1wcwx.XE0YRg6Ei9lZ6QwjMwW95kxnvRgrVl2', 1, 0, NULL, NULL, NULL, NULL, 0, '2026-11-26 00:00:00');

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

INSERT INTO `workout_logs` (`id`, `client_uuid`, `member_id`, `exercise_id`, `workout_date`, `weight`, `reps`, `unit`, `created_at`) VALUES
(1, 'c9d99071-bd4f-4286-8c00-f35f4ba22282', 1, 1, '2026-10-17', 55.00, 15, 'kg', '2026-10-17 23:40:21');

ALTER TABLE `users` AUTO_INCREMENT = 3;
ALTER TABLE `exercises` AUTO_INCREMENT = 16;
ALTER TABLE `workout_logs` AUTO_INCREMENT = 2;
