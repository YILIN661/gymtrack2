-- Auth migration for gym_tracker
-- Adds the columns used by api-auth.php and config.php (session_user, login, change_password)
-- Run once in phpMyAdmin on the gym_tracker database

USE `gym_tracker`;

-- Add login columns to users
-- password_hash defaults to '' which never matches password_verify, so rows without a password cannot log in
ALTER TABLE `users`
  ADD COLUMN `username` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `name`,
  ADD COLUMN `role` enum('member','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member' AFTER `username`,
  ADD COLUMN `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER `role`,
  ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT '1' AFTER `password_hash`,
  ADD COLUMN `must_change_password` tinyint(1) NOT NULL DEFAULT '1' AFTER `is_active`,
  ADD UNIQUE KEY `uq_users_username` (`username`);

-- Membership columns used by api-admin.php
-- Skip this ALTER if the users table in phpMyAdmin already has gym_id, email, branch, plan, expires_on and is_suspended
ALTER TABLE `users`
  ADD COLUMN `gym_id` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `id`,
  ADD COLUMN `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `branch` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `plan` enum('monthly','yearly') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `expires_on` date DEFAULT NULL,
  ADD COLUMN `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
  ADD UNIQUE KEY `uq_users_gym_id` (`gym_id`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

-- Give the existing member (id 1) a username
UPDATE `users` SET `username` = 'member', `role` = 'member' WHERE `id` = 1;

-- Create a login for each account
-- 1. Generate a hash: php -r "echo password_hash('ChangeMe123', PASSWORD_DEFAULT);"
-- 2. Paste it below and run the statements
-- must_change_password = 1 forces a new password on first login
-- Keep it 0 for the admin account, because the admin console has no change-password screen

-- UPDATE `users` SET `password_hash` = 'PASTE_HASH_HERE' WHERE `id` = 1;

-- INSERT INTO `users` (`name`, `username`, `role`, `password_hash`, `must_change_password`)
-- VALUES ('Admin', 'admin', 'admin', 'PASTE_HASH_HERE', 0);