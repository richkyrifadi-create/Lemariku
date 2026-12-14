-- Phase 1, Wardrobe Intelligence: atribut karakteristik pakaian.
--
-- Menambahkan empat kolom ke tabel items. Tidak ada kolom yang dihapus,
-- tidak ada data yang diubah, dan tabel lain tidak disentuh.
--
-- Keempat kolom boleh NULL, dan NULL berarti "belum ditentukan", bukan
-- "biasa saja". Pakaian yang sudah ada sebelum migrasi ini tetap bernilai
-- NULL, jadi sistem tidak pernah mengaku tahu karakteristik yang sebenarnya
-- belum pernah kamu isi. Nilai anggapan hanya dipakai saat membaca, dan
-- diatur di src/attributes.php, bukan di basis data.
--
-- IF NOT EXISTS membuat berkas ini aman dijalankan berulang. Sintaks itu
-- didukung MariaDB 10.0 ke atas, termasuk 10.4 bawaan XAMPP. Pada MySQL 8
-- yang tidak mendukungnya, buang bagian "IF NOT EXISTS" pada tiap baris.
--
-- Jalankan sekali: phpMyAdmin -> pilih database lemariku -> tab Import -> file ini.
-- Cadangkan dulu lewat tab Export sebelum menjalankannya.

USE lemariku;

ALTER TABLE items
  ADD COLUMN IF NOT EXISTS formality TINYINT UNSIGNED NULL AFTER season,
  ADD COLUMN IF NOT EXISTS style     VARCHAR(20)      NULL AFTER formality,
  ADD COLUMN IF NOT EXISTS fit       VARCHAR(20)      NULL AFTER style,
  ADD COLUMN IF NOT EXISTS `pattern` VARCHAR(20)      NULL AFTER fit;

-- Memastikan hasilnya:
--
--   SHOW COLUMNS FROM items;
--
-- Menghitung berapa pakaian yang atributnya belum diisi:
--
--   SELECT COUNT(*) AS belum_diisi FROM items WHERE formality IS NULL;
