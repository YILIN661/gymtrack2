-- Items table for the API
CREATE TABLE `items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `image` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `link` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_price` (`price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample data for testing
INSERT INTO `items` (`title`, `description`, `category`, `price`, `image`, `link`) VALUES
('Dumbbell Set 20kg', 'Adjustable dumbbell set with 20kg total weight', 'Equipment', 129.99, 'https://example.com/images/dumbbell-set.jpg', 'https://example.com/products/dumbbell-set'),
('Resistance Bands', 'Set of 5 resistance bands with different tensions', 'Accessories', 24.99, 'https://example.com/images/resistance-bands.jpg', 'https://example.com/products/resistance-bands'),
('Yoga Mat Premium', 'Extra thick non-slip yoga mat 8mm', 'Accessories', 39.99, 'https://example.com/images/yoga-mat.jpg', 'https://example.com/products/yoga-mat'),
('Protein Powder 2kg', 'Whey protein isolate 2kg chocolate flavor', 'Nutrition', 59.99, 'https://example.com/images/protein-powder.jpg', 'https://example.com/products/protein-powder'),
('Foam Roller', 'High density foam roller for muscle recovery', 'Recovery', 19.99, 'https://example.com/images/foam-roller.jpg', 'https://example.com/products/foam-roller'),
('Kettlebell 16kg', 'Cast iron kettlebell 16kg black', 'Equipment', 49.99, 'https://example.com/images/kettlebell.jpg', 'https://example.com/products/kettlebell'),
('Pull-up Bar', 'Doorway pull-up bar adjustable', 'Equipment', 34.99, 'https://example.com/images/pullup-bar.jpg', 'https://example.com/products/pullup-bar'),
('Gym Gloves', 'Weightlifting gloves with wrist support', 'Accessories', 14.99, 'https://example.com/images/gym-gloves.jpg', 'https://example.com/products/gym-gloves'),
('BCAA Supplement', 'Branched-chain amino acids 300g', 'Nutrition', 29.99, 'https://example.com/images/bcaa.jpg', 'https://example.com/products/bcaa'),
('Exercise Ball', 'Anti-burst exercise ball 65cm', 'Accessories', 22.99, 'https://example.com/images/exercise-ball.jpg', 'https://example.com/products/exercise-ball');