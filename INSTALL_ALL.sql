-- Run this complete setup once in phpMyAdmin.
CREATE DATABASE IF NOT EXISTS vizzy_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vizzy_db;

CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 profile_picture VARCHAR(255) DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS password_resets (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 token_hash VARCHAR(255) NOT NULL,
 expires_at DATETIME NOT NULL,
 used_at DATETIME DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_password_resets_user (user_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notifications (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 title VARCHAR(150) NOT NULL,
 message TEXT NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_notifications_user_read (user_id, is_read)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dashboards (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 title VARCHAR(150) NOT NULL,
 description VARCHAR(500) DEFAULT NULL,
 template_key VARCHAR(60) DEFAULT 'sales_overview',
 is_favorite TINYINT(1) NOT NULL DEFAULT 0,
 deleted_at DATETIME NULL DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_dashboards_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_dashboards_user_updated (user_id, updated_at),
 INDEX idx_dashboards_user_favorite (user_id, is_favorite)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS datasets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 dashboard_id BIGINT UNSIGNED DEFAULT NULL,
 file_name VARCHAR(255) NOT NULL,
 data_type ENUM('sales_records','product_sales','monthly_revenue','other') NOT NULL DEFAULT 'other',
 row_count INT UNSIGNED NOT NULL DEFAULT 0,
 source_type ENUM('csv','excel','google_public','google_oauth') NOT NULL DEFAULT 'csv',
 source_url TEXT NULL,
 content_json LONGTEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_datasets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_datasets_dashboard FOREIGN KEY (dashboard_id) REFERENCES dashboards(id) ON DELETE SET NULL,
 INDEX idx_datasets_user_created (user_id, created_at)
) ENGINE=InnoDB;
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
