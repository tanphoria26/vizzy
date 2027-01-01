CREATE DATABASE IF NOT EXISTS sheetview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sheetview;

CREATE TABLE IF NOT EXISTS dashboards (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    source_name VARCHAR(255) NOT NULL,
    source_type ENUM('excel','csv','google_sheets') NOT NULL,
    data_json LONGTEXT NOT NULL,
    config_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_updated_at (updated_at)
) ENGINE=InnoDB;
