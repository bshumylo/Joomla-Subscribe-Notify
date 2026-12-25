CREATE TABLE IF NOT EXISTS `#__newsletter_subscribers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `consent_at` datetime NULL DEFAULT NULL,
  `confirmed` tinyint unsigned NOT NULL DEFAULT 1,
  `token` varchar(64) NULL DEFAULT NULL,
  `requested_at` datetime NULL DEFAULT NULL,
  UNIQUE KEY `idx_token` (`token`),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
