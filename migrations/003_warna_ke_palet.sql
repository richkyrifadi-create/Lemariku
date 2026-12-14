-- Warna pakaian sekarang dipilih dari palet tetap, bukan diketik bebas.
-- Skrip ini memindahkan data lama ke nama warna resmi.
--
-- Jalankan sekali: phpMyAdmin -> pilih database lemariku -> tab Import -> file ini.
-- Aman dijalankan ulang; yang sudah benar tidak berubah.

USE lemariku;

-- Rapikan dulu: buang spasi berlebih, samakan huruf kecil untuk dicocokkan.
UPDATE items SET color = TRIM(color) WHERE color IS NOT NULL;

-- Ejaan dan variasi yang umum dipakai.
UPDATE items SET color = 'Hitam'   WHERE LOWER(color) IN ('hitam','black');
UPDATE items SET color = 'Putih'   WHERE LOWER(color) IN ('putih','white','broken white','off white');
UPDATE items SET color = 'Abu-abu' WHERE LOWER(color) IN ('abu','abu-abu','abu abu','grey','gray');
UPDATE items SET color = 'Krem'    WHERE LOWER(color) IN ('krem','cream');
UPDATE items SET color = 'Beige'   WHERE LOWER(color) IN ('beige','begie','bege');
UPDATE items SET color = 'Coklat'  WHERE LOWER(color) IN ('coklat','cokelat','brown','mocha','taupe');
UPDATE items SET color = 'Khaki'   WHERE LOWER(color) IN ('khaki','tan');
UPDATE items SET color = 'Navy'    WHERE LOWER(color) IN ('navy','dongker','biru dongker');
UPDATE items SET color = 'Denim'   WHERE LOWER(color) IN ('denim');
UPDATE items SET color = 'Merah'   WHERE LOWER(color) IN ('merah','red');
UPDATE items SET color = 'Maroon'  WHERE LOWER(color) IN ('maroon','burgundy');
UPDATE items SET color = 'Oranye'  WHERE LOWER(color) IN ('oranye','orange');
UPDATE items SET color = 'Kuning'  WHERE LOWER(color) IN ('kuning','yellow','mustard');
UPDATE items SET color = 'Pink'    WHERE LOWER(color) IN ('pink','peach','salem');
UPDATE items SET color = 'Biru'    WHERE LOWER(color) IN ('biru','blue');
UPDATE items SET color = 'Hijau'   WHERE LOWER(color) IN ('hijau','green','olive','sage');
UPDATE items SET color = 'Tosca'   WHERE LOWER(color) IN ('tosca','teal','mint');
UPDATE items SET color = 'Ungu'    WHERE LOWER(color) IN ('ungu','purple','lavender');

-- Warna gabungan seperti "coklat dan krem" diambil warna pertamanya.
UPDATE items SET color = 'Coklat' WHERE LOWER(color) LIKE 'coklat %' OR LOWER(color) LIKE 'cokelat %';
UPDATE items SET color = 'Hitam'  WHERE LOWER(color) LIKE 'hitam %';
UPDATE items SET color = 'Putih'  WHERE LOWER(color) LIKE 'putih %';
UPDATE items SET color = 'Krem'   WHERE LOWER(color) LIKE 'krem %';

-- Sisanya biarkan apa adanya. Form akan menandainya sebagai "warna lama"
-- dan meminta penggantinya saat pakaian itu dibuka untuk diubah.
-- Untuk melihat mana saja yang belum terpetakan:
--
--   SELECT id, name, color FROM items
--   WHERE color IS NOT NULL AND color <> '' AND color NOT IN (
--     'Hitam','Putih','Abu-abu','Krem','Beige','Coklat','Khaki','Navy','Denim',
--     'Merah','Maroon','Oranye','Kuning','Pink','Biru','Hijau','Tosca','Ungu','Motif'
--   );
