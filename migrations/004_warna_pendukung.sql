-- Warna pendukung: warna kedua sebuah pakaian, misalnya celana coklat
-- beraksen krem. Mesin rekomendasi memakainya untuk dua hal:
--   1. ikut dihitung saat menilai tabrakan warna
--   2. menaikkan skor bila warna pendukung sebuah pakaian sama dengan
--      warna utama pakaian lain di outfit yang sama
--
-- Jalankan sekali: phpMyAdmin -> pilih database lemariku -> tab Import -> file ini.

USE lemariku;

ALTER TABLE items
  ADD COLUMN color_accent VARCHAR(40) NULL AFTER color;
