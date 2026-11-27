CREATE DATABASE IF NOT EXISTS `bookmyticket_sync_v2`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bookmyticket_sync_v2`;

CREATE TABLE IF NOT EXISTS `sync_documents` (
  `document_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document_path` TEXT NOT NULL,
  `collection_path` VARCHAR(512) NOT NULL,
  `document_id` VARCHAR(512) NOT NULL,
  `document_data` LONGTEXT NOT NULL,
  `firebase_update_time` VARCHAR(32) DEFAULT NULL,
  `last_seen_run_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ON UPDATE CURRENT_TIMESTAMP(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`document_key`),
  KEY `idx_sync_documents_collection` (`collection_path`(150)),
  KEY `idx_sync_documents_updated` (`updated_at`),
  KEY `idx_sync_documents_deleted` (`is_deleted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `firebase_auth_users` (
  `uid` VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email` VARCHAR(320) DEFAULT NULL,
  `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `display_name` VARCHAR(255) DEFAULT NULL,
  `disabled` TINYINT(1) NOT NULL DEFAULT 0,
  `creation_time` DATETIME(3) DEFAULT NULL,
  `last_sign_in_time` DATETIME(3) DEFAULT NULL,
  `provider_data_json` LONGTEXT NOT NULL,
  `last_seen_run_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `synced_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`uid`),
  KEY `idx_firebase_auth_users_email` (`email`),
  KEY `idx_firebase_auth_users_verified` (`email_verified`, `is_deleted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sync_outbox` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `document_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document_path` TEXT NOT NULL,
  `operation` ENUM('upsert', 'delete') NOT NULL,
  `payload_json` LONGTEXT DEFAULT NULL,
  `base_update_time` VARCHAR(32) DEFAULT NULL,
  `status` ENUM('pending', 'synced', 'conflict', 'blocked', 'error') NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_error` TEXT DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `processed_at` DATETIME(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sync_outbox_pending` (`status`, `id`),
  KEY `idx_sync_outbox_document` (`document_key`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sync_activity` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `direction` VARCHAR(32) NOT NULL,
  `result` VARCHAR(24) NOT NULL,
  `document_path` TEXT DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_sync_activity_created` (`created_at`),
  KEY `idx_sync_activity_run` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `sync_outbox`
  MODIFY `status` ENUM('pending', 'synced', 'conflict', 'blocked', 'error') NOT NULL DEFAULT 'pending';

CREATE TABLE IF NOT EXISTS `sync_state` (
  `id` TINYINT UNSIGNED NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'idle',
  `last_started_at` DATETIME(6) DEFAULT NULL,
  `last_success_at` DATETIME(6) DEFAULT NULL,
  `last_error` TEXT DEFAULT NULL,
  `documents_seen` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `auth_users_seen` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `auth_sync_error` TEXT DEFAULT NULL,
  `pending_changes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `sync_state`
  ADD COLUMN IF NOT EXISTS `auth_users_seen` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `documents_seen`,
  ADD COLUMN IF NOT EXISTS `auth_sync_error` TEXT DEFAULT NULL AFTER `auth_users_seen`;

INSERT INTO `sync_state` (`id`, `status`) VALUES (1, 'idle')
ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

DROP TRIGGER IF EXISTS `sync_documents_after_insert`;
DROP TRIGGER IF EXISTS `sync_documents_after_update`;
DROP TRIGGER IF EXISTS `sync_documents_after_delete`;

DELIMITER //

CREATE TRIGGER `sync_documents_after_insert`
AFTER INSERT ON `sync_documents`
FOR EACH ROW
BEGIN
  IF COALESCE(@bmt_sync_origin, 'sql') <> 'firebase' THEN
    INSERT INTO `sync_outbox`
      (`document_key`, `document_path`, `operation`, `payload_json`, `base_update_time`)
    VALUES
      (NEW.`document_key`, NEW.`document_path`,
       IF(NEW.`is_deleted` = 1, 'delete', 'upsert'),
       IF(NEW.`is_deleted` = 1, NULL, NEW.`document_data`),
       NEW.`firebase_update_time`);
  END IF;
END//

CREATE TRIGGER `sync_documents_after_update`
AFTER UPDATE ON `sync_documents`
FOR EACH ROW
BEGIN
  IF COALESCE(@bmt_sync_origin, 'sql') <> 'firebase'
     AND (NOT (OLD.`document_data` <=> NEW.`document_data`)
          OR OLD.`is_deleted` <> NEW.`is_deleted`) THEN
    INSERT INTO `sync_outbox`
      (`document_key`, `document_path`, `operation`, `payload_json`, `base_update_time`)
    VALUES
      (NEW.`document_key`, NEW.`document_path`,
       IF(NEW.`is_deleted` = 1, 'delete', 'upsert'),
       IF(NEW.`is_deleted` = 1, NULL, NEW.`document_data`),
       OLD.`firebase_update_time`);
  END IF;
END//

CREATE TRIGGER `sync_documents_after_delete`
AFTER DELETE ON `sync_documents`
FOR EACH ROW
BEGIN
  IF COALESCE(@bmt_sync_origin, 'sql') <> 'firebase' THEN
    INSERT INTO `sync_outbox`
      (`document_key`, `document_path`, `operation`, `payload_json`, `base_update_time`)
    VALUES
      (OLD.`document_key`, OLD.`document_path`, 'delete', NULL,
       OLD.`firebase_update_time`);
  END IF;
END//

DELIMITER ;

CREATE OR REPLACE VIEW `sql_users` AS
SELECT
  auth.`uid` AS `firebase_uid`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.fullName')), auth.`display_name`) AS `full_name`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.email')), auth.`email`) AS `email`,
  JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.role')) AS `role`,
  auth.`email_verified`,
  auth.`disabled`,
  auth.`creation_time` AS `auth_created_at`,
  auth.`last_sign_in_time`,
  auth.`synced_at` AS `auth_synced_at`,
  profile.`firebase_update_time`,
  profile.`updated_at` AS `profile_updated_at`
FROM `firebase_auth_users` auth
LEFT JOIN `sync_documents` profile
  ON profile.`collection_path` = 'Users'
 AND profile.`document_id` = auth.`uid`
 AND profile.`is_deleted` = 0
WHERE auth.`is_deleted` = 0
UNION ALL
SELECT
  profile.`document_id` AS `firebase_uid`,
  JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.fullName')) AS `full_name`,
  JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.email')) AS `email`,
  JSON_UNQUOTE(JSON_EXTRACT(profile.`document_data`, '$.role')) AS `role`,
  NULL AS `email_verified`,
  NULL AS `disabled`,
  NULL AS `auth_created_at`,
  NULL AS `last_sign_in_time`,
  NULL AS `auth_synced_at`,
  profile.`firebase_update_time`,
  profile.`updated_at` AS `profile_updated_at`
FROM `sync_documents` profile
LEFT JOIN `firebase_auth_users` auth
  ON auth.`uid` = profile.`document_id` AND auth.`is_deleted` = 0
WHERE profile.`collection_path` = 'Users'
  AND profile.`is_deleted` = 0
  AND auth.`uid` IS NULL;

CREATE OR REPLACE VIEW `sql_movies` AS
SELECT
  `document_id` AS `firebase_id`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.title')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.name'))) AS `title`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.status')), 'Now Showing') AS `status`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.release_date')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.releaseDate'))) AS `release_date`,
  `collection_path`,
  `firebase_update_time`,
  `updated_at`
FROM `sync_documents`
WHERE `collection_path` IN ('Movies', 'movies') AND `is_deleted` = 0;

CREATE OR REPLACE VIEW `sql_bookings` AS
SELECT
  `document_id` AS `firebase_id`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.bookingId')), `document_id`) AS `booking_id`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.userEmail')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.email'))) AS `user_email`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.movieTitle')) AS `movie_title`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.theatreName')) AS `theatre_name`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.date')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.showDate'))) AS `show_date`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.timing')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.showTime'))) AS `show_time`,
  CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.totalPrice')),
                JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.totalAmount')), '0') AS DECIMAL(12,2)) AS `total_price`,
  UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.status')),
                 JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.paymentStatus')), 'CONFIRMED')) AS `status`,
  CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.createdAt')), 'null') AS UNSIGNED) AS `booking_created_at_ms`,
  FROM_UNIXTIME(
    CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.createdAt')), 'null') AS DECIMAL(20,3)) / 1000
  ) AS `booking_created_at`,
  `firebase_update_time`,
  `updated_at`
FROM `sync_documents`
WHERE `collection_path` IN ('bookingticket_app_web', 'Bookings') AND `is_deleted` = 0
ORDER BY `booking_created_at_ms` DESC, `updated_at` DESC;

CREATE OR REPLACE VIEW `sql_theatres` AS
SELECT
  `document_id` AS `firebase_id`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.name')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.theatreName'))) AS `name`,
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.city')),
           JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.area'))) AS `city`,
  `collection_path`,
  `firebase_update_time`,
  `updated_at`
FROM `sync_documents`
WHERE `collection_path` IN ('theatres', 'Theatres', 'cinemas') AND `is_deleted` = 0;

CREATE OR REPLACE VIEW `sql_showtimes` AS
SELECT
  `document_id` AS `firebase_id`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.movieTitle')) AS `movie_title`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.theatreName')) AS `theatre_name`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.date')) AS `show_date`,
  JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.time')) AS `show_time`,
  CAST(JSON_UNQUOTE(JSON_EXTRACT(`document_data`, '$.price')) AS DECIMAL(12,2)) AS `price`,
  `collection_path`,
  `firebase_update_time`,
  `updated_at`
FROM `sync_documents`
WHERE `collection_path` IN ('showtimes', 'Showtimes', 'shows', 'Shows') AND `is_deleted` = 0;
