-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Nov 29, 2026 at 08:14 AM
-- Server version: 8.4.7
-- PHP Version: 8.3.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `gym_tracker`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
CREATE TABLE IF NOT EXISTS `admins` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `password_hash`, `created_at`) VALUES
(1, 'admin', '$2y$10$5kRwmsaTvebA5xZ1PPQ33e5W3zA.qEtVkpSYHVewbvjnmZR3QICoW', '2026-11-29 07:21:32');

-- --------------------------------------------------------

--
-- Table structure for table `exercises`
--

DROP TABLE IF EXISTS `exercises`;
CREATE TABLE IF NOT EXISTS `exercises` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `muscle_group` enum('chest','back','legs','shoulders','arms','core') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `fk_exercises_created_by` (`created_by`),
  KEY `idx_muscle` (`muscle_group`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `exercises`
--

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

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gym_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` enum('Galle','Kurunduwaththa','Kottawa','Mathara') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan` enum('monthly','yearly') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_gym_id` (`gym_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_expires` (`expires_on`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `gym_id`, `name`, `email`, `branch`, `plan`, `expires_on`, `is_suspended`, `created_at`) VALUES
(1, 'IF-DEMO1', 'Member', 'member@invinciblefitness.test', 'Galle', 'monthly', '2026-12-29', 0, '2026-10-17 23:35:08'),
(2, 'IF-A2K9M', 'Kerry Rohan', 'kerry@example.com', 'Galle', 'yearly', '2027-07-27', 0, '2026-11-29 07:21:32'),
(3, 'IF-B7Q4X', 'Sadun Dilshan', 'sadun@example.com', 'Kottawa', 'monthly', '2026-12-04', 0, '2026-11-29 07:21:32'),
(4, 'IF-C3T8N', 'Chamith Kavinda', 'chamith@example.com', 'Mathara', 'monthly', '2026-11-17', 0, '2026-11-29 07:21:32'),
(5, 'IF-D6W2R', 'Nimali Perera', 'nimali@example.com', 'Kurunduwaththa', 'yearly', '2027-03-29', 1, '2026-11-29 07:21:32'),
(6, 'IF-E9H5P', 'ulrich', 'ruwan@example.com', 'Galle', NULL, NULL, 0, '2026-11-29 07:21:32');

-- --------------------------------------------------------

--
-- Table structure for table `workout_logs`
--

DROP TABLE IF EXISTS `workout_logs`;
CREATE TABLE IF NOT EXISTS `workout_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `client_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` smallint NOT NULL,
  `unit` enum('kg','lb') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kg',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_uuid` (`client_uuid`),
  KEY `fk_logs_exercise` (`exercise_id`),
  KEY `idx_member_date` (`member_id`,`workout_date`),
  KEY `idx_member_exercise` (`member_id`,`exercise_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_logs`
--

INSERT INTO `workout_logs` (`id`, `client_uuid`, `member_id`, `exercise_id`, `workout_date`, `weight`, `reps`, `unit`, `created_at`) VALUES
(1, 'c9d99071-bd4f-4286-8c00-f35f4ba22282', 1, 1, '2026-10-17', 55.00, 15, 'kg', '2026-10-17 23:40:21');

--
-- Constraints for dumped tables
--

--
-- Constraints for table `exercises`
--
ALTER TABLE `exercises`
  ADD CONSTRAINT `fk_exercises_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `workout_logs`
--
ALTER TABLE `workout_logs`
  ADD CONSTRAINT `fk_logs_exercise` FOREIGN KEY (`exercise_id`) REFERENCES `exercises` (`id`),
  ADD CONSTRAINT `fk_logs_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
