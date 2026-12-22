-- Run this AFTER INSTALL_ALL.sql if you already had an older VIZZY dashboard setup.
-- It safely adds only missing columns and the Google token table.
USE vizzy_db;
DELIMITER $$
DROP PROCEDURE IF EXISTS vizzy_migrate_existing $$
CREATE PROCEDURE vizzy_migrate_existing()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dashboards' AND COLUMN_NAME='deleted_at') THEN
    ALTER TABLE dashboards ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='datasets' AND COLUMN_NAME='source_type') THEN
    ALTER TABLE datasets ADD COLUMN source_type ENUM('csv','excel','google_public','google_oauth') NOT NULL DEFAULT 'csv';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='datasets' AND COLUMN_NAME='source_url') THEN
    ALTER TABLE datasets ADD COLUMN source_url TEXT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='datasets' AND COLUMN_NAME='content_json') THEN
    ALTER TABLE datasets ADD COLUMN content_json LONGTEXT NULL;
  END IF;
END $$
CALL vizzy_migrate_existing() $$
DROP PROCEDURE vizzy_migrate_existing $$
DELIMITER ;

CREATE TABLE IF NOT EXISTS google_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL UNIQUE,
 access_token TEXT NOT NULL,
 refresh_token TEXT NULL,
 expires_at BIGINT NOT NULL DEFAULT 0,
 scope TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_google_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
