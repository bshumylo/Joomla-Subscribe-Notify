-- Double opt-in and personal unsubscribe links. Existing subscribers stay confirmed.
ALTER TABLE `#__newsletter_subscribers`
  ADD COLUMN `confirmed` tinyint unsigned NOT NULL DEFAULT 1,
  ADD COLUMN `token` varchar(64) NULL DEFAULT NULL,
  ADD COLUMN `requested_at` datetime NULL DEFAULT NULL,
  ADD UNIQUE KEY `idx_token` (`token`);
