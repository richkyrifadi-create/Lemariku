CREATE DATABASE IF NOT EXISTS lemariku CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lemariku;

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name) VALUES
  ('Atasan'), ('Bawahan'), ('Dress'), ('Outerwear'), ('Sepatu'), ('Aksesoris');

CREATE TABLE IF NOT EXISTS items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  category_id  INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  brand        VARCHAR(80) NULL,
  color        VARCHAR(40) NULL,
  color_accent VARCHAR(40) NULL,
  season       VARCHAR(20) NOT NULL DEFAULT 'Semua musim',
  formality    TINYINT UNSIGNED NULL,
  style        VARCHAR(20) NULL,
  fit          VARCHAR(20) NULL,
  `pattern`    VARCHAR(20) NULL,
  price        DECIMAL(12,2) NULL,
  purchased_at DATE NULL,
  image        VARCHAR(64) NULL,
  is_laundry   TINYINT(1) NOT NULL DEFAULT 0,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_items_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_category FOREIGN KEY (category_id) REFERENCES categories(id),
  INDEX idx_items_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wear_logs (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id  INT UNSIGNED NOT NULL,
  worn_on  DATE NOT NULL,
  UNIQUE KEY uq_wear_item_day (item_id, worn_on),
  CONSTRAINT fk_wear_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category   VARCHAR(40) NOT NULL,
  name       VARCHAR(100) NULL,
  email      VARCHAR(150) NULL,
  subject    VARCHAR(100) NOT NULL,
  message    TEXT NOT NULL,
  image      VARCHAR(64) NULL,
  ip         VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_feedback_ip_time (ip, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS auth_attempts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action       VARCHAR(10) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  account_key  CHAR(64) NOT NULL DEFAULT '',
  attempted_at DATETIME NOT NULL,
  INDEX idx_auth_lookup (action, ip, account_key),
  INDEX idx_auth_time (attempted_at)
) ENGINE=InnoDB;
