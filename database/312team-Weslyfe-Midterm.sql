-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:8889
-- Generation Time: Oct 17, 2026 at 04:04 PM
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
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `muscle_group` enum('chest','back','legs','shoulders','arms','core') COLLATE utf8mb4_unicode_ci NOT NULL,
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
  `gym_id` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` enum('Galle','Kurunduwaththa','Kottawa','Mathara') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan` enum('monthly','yearly') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `gym_id`, `name`, `email`, `branch`, `plan`, `expires_on`, `is_suspended`, `created_at`) VALUES
(1, 'IF-DEMO1', 'Member', 'member@invinciblefitness.test', 'Galle', 'monthly', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0, '2026-10-17 23:35:08');

-- --------------------------------------------------------

--
-- Table structure for table `workout_logs`
--

CREATE TABLE `workout_logs` (
  `id` int NOT NULL,
  `client_uuid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` smallint NOT NULL,
  `unit` enum('kg','lb') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kg',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_logs`
--

INSERT INTO `workout_logs` (`id`, `client_uuid`, `member_id`, `exercise_id`, `workout_date`, `weight`, `reps`, `unit`, `created_at`) VALUES
(1, 'c9d99071-bd4f-4286-8c00-f35f4ba22282', 1, 1, '2026-10-17', 55.00, 15, 'kg', '2026-10-17 23:40:21');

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
  ADD UNIQUE KEY `uq_users_gym_id` (`gym_id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_expires` (`expires_on`);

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
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `workout_logs`
--
ALTER TABLE `workout_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;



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


/* Sample Data Query
USE gym_tracker;

-- The member to add logs for: the first user in the table (your "Member")
SET @member = (SELECT id FROM users ORDER BY id LIMIT 1);

-- Exercise IDs, looked up by name
SET @bench    = (SELECT id FROM exercises WHERE name = 'Bench Press');
SET @squat    = (SELECT id FROM exercises WHERE name = 'Squat');
SET @deadlift = (SELECT id FROM exercises WHERE name = 'Deadlift');
SET @ohp      = (SELECT id FROM exercises WHERE name = 'Overhead Press');
SET @curl     = (SELECT id FROM exercises WHERE name = 'Bicep Curl');
SET @pulldown = (SELECT id FROM exercises WHERE name = 'Lat Pulldown');
SET @row      = (SELECT id FROM exercises WHERE name = 'Barbell Row');
SET @legpress = (SELECT id FROM exercises WHERE name = 'Leg Press');
SET @lunges   = (SELECT id FROM exercises WHERE name = 'Lunges');
SET @pushdown = (SELECT id FROM exercises WHERE name = 'Tricep Pushdown');
SET @lateral  = (SELECT id FROM exercises WHERE name = 'Lateral Raise');

INSERT INTO workout_logs (member_id, exercise_id, workout_date, weight, reps, unit) VALUES
-- Bench Press: steady progress, one entry in lb, and an 80 kg PR
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 28 DAY),  60.00, 10, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 24 DAY),  62.50,  8, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 21 DAY),  65.00,  8, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 17 DAY),  67.50,  6, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 14 DAY),  70.00,  6, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 135.00,  8, 'lb'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 7 DAY),   72.50,  5, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 3 DAY),   75.00,  5, 'kg'),
(@member, @bench, DATE_SUB(CURDATE(), INTERVAL 1 DAY),   80.00,  3, 'kg'),

-- Squat
(@member, @squat, DATE_SUB(CURDATE(), INTERVAL 26 DAY),  80.00, 10, 'kg'),
(@member, @squat, DATE_SUB(CURDATE(), INTERVAL 19 DAY),  90.00,  8, 'kg'),
(@member, @squat, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 100.00,  6, 'kg'),
(@member, @squat, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  110.00,  5, 'kg'),
(@member, @squat, CURDATE(),                            112.50,  5, 'kg'),

-- Deadlift
(@member, @deadlift, DATE_SUB(CURDATE(), INTERVAL 26 DAY), 100.00, 8, 'kg'),
(@member, @deadlift, DATE_SUB(CURDATE(), INTERVAL 19 DAY), 110.00, 6, 'kg'),
(@member, @deadlift, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 120.00, 5, 'kg'),
(@member, @deadlift, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  130.00, 5, 'kg'),

-- Overhead Press
(@member, @ohp, DATE_SUB(CURDATE(), INTERVAL 24 DAY), 30.00, 10, 'kg'),
(@member, @ohp, DATE_SUB(CURDATE(), INTERVAL 17 DAY), 32.50,  8, 'kg'),
(@member, @ohp, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 35.00,  8, 'kg'),
(@member, @ohp, DATE_SUB(CURDATE(), INTERVAL 3 DAY),  37.50,  6, 'kg'),

-- Bicep Curl
(@member, @curl, DATE_SUB(CURDATE(), INTERVAL 21 DAY), 15.00, 12, 'kg'),
(@member, @curl, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 17.50, 10, 'kg'),
(@member, @curl, DATE_SUB(CURDATE(), INTERVAL 7 DAY),  20.00, 10, 'kg'),
(@member, @curl, CURDATE(),                            20.00, 12, 'kg'),

-- Back, legs, and arms variety
(@member, @pulldown, DATE_SUB(CURDATE(), INTERVAL 19 DAY), 50.00, 10, 'kg'),
(@member, @pulldown, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 55.00, 10, 'kg'),
(@member, @pulldown, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  60.00,  8, 'kg'),
(@member, @row,      DATE_SUB(CURDATE(), INTERVAL 12 DAY), 60.00, 10, 'kg'),
(@member, @row,      DATE_SUB(CURDATE(), INTERVAL 5 DAY),  65.00,  8, 'kg'),
(@member, @legpress, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 120.00, 12, 'kg'),
(@member, @legpress, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 140.00, 10, 'kg'),
(@member, @lunges,   DATE_SUB(CURDATE(), INTERVAL 9 DAY),  20.00, 12, 'kg'),
(@member, @pushdown, DATE_SUB(CURDATE(), INTERVAL 7 DAY),  25.00, 12, 'kg'),
(@member, @pushdown, DATE_SUB(CURDATE(), INTERVAL 2 DAY),  27.50, 12, 'kg'),
(@member, @lateral,  DATE_SUB(CURDATE(), INTERVAL 10 DAY),  8.00, 15, 'kg'),
(@member, @lateral,  DATE_SUB(CURDATE(), INTERVAL 3 DAY),  10.00, 12, 'kg');
*/


/* Optional sample members for the admin dashboard demo (run separately).
INSERT INTO `users` (`gym_id`, `name`, `email`, `branch`, `plan`, `expires_on`, `is_suspended`) VALUES
('IF-A2K9M', 'Kerry Rohan',     'kerry@example.com',   'Galle',          'yearly',  DATE_ADD(CURDATE(), INTERVAL 240 DAY), 0),
('IF-B7Q4X', 'Sadun Dilshan',   'sadun@example.com',   'Kottawa',        'monthly', DATE_ADD(CURDATE(), INTERVAL 5 DAY),   0),
('IF-C3T8N', 'Chamith Kavinda', 'chamith@example.com', 'Mathara',        'monthly', DATE_SUB(CURDATE(), INTERVAL 12 DAY),  0),
('IF-D6W2R', 'Nimali Perera',   'nimali@example.com',  'Kurunduwaththa', 'yearly',  DATE_ADD(CURDATE(), INTERVAL 120 DAY), 1),
('IF-E9H5P', 'Ruwan Silva',     'ruwan@example.com',   'Galle',          NULL,      NULL,                                  0);
*/
