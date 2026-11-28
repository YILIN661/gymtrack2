-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:8889
-- Generation Time: Nov 28, 2026 at 02:29 AM
-- Server version: 8.0.44
-- PHP Version: 8.3.30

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
-- Table structure for table `exercises`
--

CREATE TABLE `exercises` (
  `id` int NOT NULL,
  `name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `muscle_group` enum('chest','back','legs','shoulders','arms','core') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE `users` (
  `id` int NOT NULL,
  `gym_id` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('member','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `branch` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `plan` enum('monthly','yearly') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int DEFAULT NULL,
  `avatar` mediumtext COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `gym_id`, `role`, `name`, `email`, `branch`, `plan`, `expires_on`, `is_suspended`, `username`, `password_hash`, `created_at`, `is_active`, `must_change_password`, `created_by`, `avatar`) VALUES
(8, NULL, 'member', 'Jose Chancelon Abaya', 'jose@gmail.com', 'Kurunduwaththa', NULL, NULL, 0, 'IF-K7DBH', '$2y$10$mUGzvOyC2uc04rSsQXEwqewKtTdyq5tIV4xFO4JwSmknBhMFlOCtq', '2026-11-27 15:10:40', 1, 1, NULL, 'data:image/jpeg;base64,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');

-- --------------------------------------------------------

--
-- Table structure for table `workout_logs`
--

CREATE TABLE `workout_logs` (
  `id` int NOT NULL,
  `client_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` smallint NOT NULL,
  `unit` enum('kg','lb') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kg',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_logs`
--

INSERT INTO `workout_logs` (`id`, `client_uuid`, `member_id`, `exercise_id`, `workout_date`, `weight`, `reps`, `unit`, `created_at`) VALUES
(40, '9513ad07-1a25-4670-b93c-d0d06a8416ad', 8, 11, '2026-11-27', 50.00, 23, 'kg', '2026-11-27 15:11:28');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `exercises`
--
ALTER TABLE `exercises`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD KEY `fk_exercises_created_by` (`created_by`),
  ADD KEY `idx_muscle` (`muscle_group`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `uq_users_gym_id` (`gym_id`),
  ADD KEY `fk_users_created_by` (`created_by`);

--
-- Indexes for table `workout_logs`
--
ALTER TABLE `workout_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `client_uuid` (`client_uuid`),
  ADD KEY `fk_logs_exercise` (`exercise_id`),
  ADD KEY `idx_member_date` (`member_id`,`workout_date`),
  ADD KEY `idx_member_exercise` (`member_id`,`exercise_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `exercises`
--
ALTER TABLE `exercises`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `workout_logs`
--
ALTER TABLE `workout_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `exercises`
--
ALTER TABLE `exercises`
  ADD CONSTRAINT `fk_exercises_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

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
