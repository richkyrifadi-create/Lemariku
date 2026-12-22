-- Tabel pencatat percobaan login dan pendaftaran, untuk membatasi tebak
-- kata sandi. Hanya menambah satu tabel; data lain tidak disentuh.
-- Aman dijalankan berulang.
--
-- WAJIB dijalankan: tanpa tabel ini halaman Masuk dan Daftar menolak bekerja.
-- phpMyAdmin -> pilih database lemariku -> tab Import -> file ini.

USE lemariku;

CREATE TABLE IF NOT EXISTS auth_attempts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action       VARCHAR(10) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  account_key  CHAR(64) NOT NULL DEFAULT '',
  attempted_at DATETIME NOT NULL,
  INDEX idx_auth_lookup (action, ip, account_key),
  INDEX idx_auth_time (attempted_at)
) ENGINE=InnoDB;
