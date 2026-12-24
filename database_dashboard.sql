USE vizzy_db;

CREATE TABLE IF NOT EXISTS dashboards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  description VARCHAR(500) DEFAULT NULL,
  template_key VARCHAR(60) DEFAULT 'sales_overview',
  is_favorite TINYINT(1) NOT NULL DEFAULT 0,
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
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_datasets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_datasets_dashboard FOREIGN KEY (dashboard_id) REFERENCES dashboards(id) ON DELETE SET NULL,
  INDEX idx_datasets_user_created (user_id, created_at)
) ENGINE=InnoDB;
