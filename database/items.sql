-- Items table for the API (the shared API in the activity Appendix)
-- The image is a file name from the images folder or a full link
-- The API builds each item's full image address and its page link (item.php?id=...) itself

USE `gym_tracker`;

DROP TABLE IF EXISTS `items`;

CREATE TABLE `items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `image` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_price` (`price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample data (replace the images with product photos when you have them)
INSERT INTO `items` (`title`, `description`, `category`, `price`, `image`, `created_at`) VALUES
('Dumbbell Set 20kg', 'Adjustable dumbbell set with 20kg total weight', 'Equipment', 18500.00, 'gym-1.png', '2026-11-01 09:00:00'),
('Resistance Bands', 'Set of 5 resistance bands with different tensions', 'Accessories', 2500.00, 'gym-2.png', '2026-11-02 10:30:00'),
('Yoga Mat Premium', 'Extra thick non-slip yoga mat 8mm', 'Accessories', 4200.00, 'gym-3.png', '2026-11-03 14:15:00'),
('Protein Powder 2kg', 'Whey protein isolate 2kg chocolate flavor', 'Nutrition', 16500.00, 'frontpageimage.png', '2026-11-04 08:45:00'),
('Foam Roller', 'High density foam roller for muscle recovery', 'Recovery', 3200.00, 'gym-1.png', '2026-11-05 16:20:00'),
('Kettlebell 16kg', 'Cast iron kettlebell 16kg black', 'Equipment', 7800.00, 'gym-2.png', '2026-11-06 11:00:00'),
('Pull-up Bar', 'Doorway pull-up bar adjustable', 'Equipment', 3900.00, 'gym-3.png', '2026-11-07 13:40:00'),
('Gym Gloves', 'Weightlifting gloves with wrist support', 'Accessories', 1800.00, 'frontpageimage.png', '2026-11-08 09:25:00'),
('BCAA Supplement', 'Branched-chain amino acids 300g', 'Nutrition', 6900.00, 'gym-1.png', '2026-11-09 15:10:00'),
('Exercise Ball', 'Anti-burst exercise ball 65cm', 'Accessories', 2900.00, 'gym-2.png', '2026-11-10 12:05:00');