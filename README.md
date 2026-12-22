# Lemariku

Aplikasi lemari digital pribadi: catat pakaian, tandai pemakaian harian, dan lihat riwayatnya per tanggal.

Dibangun dengan PHP native (PDO) dan MySQL, tanpa framework.

## Fitur

- Daftar dan masuk (kata sandi di-hash dengan `password_hash`)
- CRUD pakaian dengan foto (validasi tipe dan ukuran file)
- Catat "dipakai hari ini" (satu catatan per pakaian per hari)
- Tandai perlu/sudah dicuci (otomatis perlu dicuci setelah dipakai)
- Lemari terbagi per kategori, tiap kategori punya section dan jumlah itemnya sendiri
- Statistik: jumlah item, perlu dicuci, jumlah yang jarang dipakai (90 hari), total nilai, dan cost per wear
- Pencarian dan filter kategori
- Rekomendasi outfit dari isi lemari sendiri: menghindari pakaian yang sedang
  dicuci, mendahulukan yang lama menganggur, mempertimbangkan keserasian warna
  dan musim, serta menjelaskan alasan tiap rekomendasi
- Riwayat pemakaian dikelompokkan per tanggal, terisi otomatis dari "Pakai hari ini", dan tiap catatan bisa dihapus kalau salah pencet

## Menjalankan dengan XAMPP

1. Salin folder ini ke `C:\xampp\htdocs\`
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel
3. Buka `http://localhost/phpmyadmin`, masuk tab **Import**, pilih `schema.sql`, klik **Import**
4. Buka `http://localhost/lemariku/public/`, lalu daftar akun baru

Pengaturan bawaan sudah cocok dengan XAMPP (user `root`, tanpa password). Jangan dipakai di server online.

Folder selain `public/` ditutup oleh `.htaccess`, jadi `.git`, `src/`, dan
`schema.sql` tidak bisa dibuka lewat browser. Untuk memastikan, buka
`http://localhost/lemariku/schema.sql`: hasilnya harus *Forbidden*.

## Menjalankan tanpa XAMPP

Butuh PHP 8.1+ dengan ekstensi `pdo_mysql` dan `fileinfo`, serta MySQL 8 atau MariaDB.

```bash
mysql -u root -p < schema.sql
export DB_HOST=127.0.0.1 DB_NAME=lemariku DB_USER=root DB_PASS=
php -S localhost:8000 -t public
```

## Struktur

```
lemariku/
├── schema.sql              # Definisi database dan data kategori awal
├── migrations/             # Perubahan skema untuk database yang sudah jalan
├── src/
│   ├── bootstrap.php       # Koneksi DB, CSRF, login, upload foto, helper
│   └── layout.php          # Header dan footer HTML
└── public/                 # Root web server
    ├── index.php           # Daftar lemari + statistik + filter
    ├── item_form.php       # Tambah dan edit pakaian
    ├── item_delete.php     # Hapus pakaian
    ├── wear.php            # Catat dipakai / tandai dicuci
    ├── riwayat.php         # Riwayat pemakaian per tanggal
    ├── masukan.php         # Form masukan dan pengaduan
    ├── login.php, register.php, logout.php
    ├── uploads/            # Foto pakaian (PHP dinonaktifkan lewat .htaccess)
    └── assets/
        ├── style.css       # Tema editorial monokrom
        └── app.js          # Reveal halus saat scroll
```

## Sebelum ditaruh online

1. Arahkan `DocumentRoot` ke folder `public/`, bukan ke folder proyek.
   `.htaccess` hanya dibaca Apache; di Nginx langkah ini satu-satunya pelindung.

   ```apache
   <VirtualHost *:80>
     ServerName lemariku.contoh.id
     DocumentRoot "/var/www/lemariku/public"
     <Directory "/var/www/lemariku/public">
       AllowOverride All
       Require all granted
     </Directory>
   </VirtualHost>
   ```

2. Buat pengguna basis data khusus. Bawaan `root` tanpa kata sandi hanya
   untuk XAMPP di laptop sendiri. Ganti kata sandinya, lalu jalankan:

   ```sql
   CREATE USER 'lemariku_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_SANDI_ACAK_PANJANG';
   GRANT SELECT, INSERT, UPDATE, DELETE ON lemariku.* TO 'lemariku_app'@'localhost';
   ```

   Aplikasi tidak butuh hak lain. Migrasi tetap dijalankan dengan akun admin.
   Isi kredensialnya di dalam blok `<VirtualHost>`, bukan di kode:

   ```apache
   SetEnv DB_HOST localhost
   SetEnv DB_USER lemariku_app
   SetEnv DB_PASS "GANTI_DENGAN_SANDI_ACAK_PANJANG"
   ```

3. Pasang HTTPS. Cookie sesi otomatis diberi tanda `Secure`.
4. Jangan pasang `APP_DEBUG`. Tanpa itu, rincian error hanya masuk log.

Saat mengembangkan di XAMPP, tambahkan `SetEnv APP_DEBUG 1` di `httpd.conf`
kalau ingin error tampil di layar. Log-nya ada di `C:\xampp\php\logs\` atau
`C:\xampp\apache\logs\error.log`.

## Skema database

```
users 1───* items *───1 categories
  │          │
  │          └───* wear_logs      (item_id, worn_on) unik per hari
  │
  └───* feedback  (tabel berdiri sendiri, tidak terikat user)
```

## Pengujian

Mesin rekomendasi dibuat sebagai fungsi murni tanpa sentuhan database,
sehingga bisa diuji tanpa server:

```bash
php tests/outfit_engine_test.php
php tests/style_engine_test.php
php tests/rotation_engine_test.php
php tests/wardrobe_test.php
php tests/security_test.php
```

Semuanya berjalan tanpa server dan tanpa MySQL; pengujian repository memakai
SQLite sementara di memori.

## Keamanan yang sudah diterapkan

- Query memakai prepared statement (PDO)
- Output di-escape dengan `htmlspecialchars`
- Percobaan login dibatasi: 5 gagal per akun dan 20 per alamat IP dalam 15 menit
- Token CSRF pada semua form yang mengubah data
- Setiap query dibatasi `user_id` pemilik data
- Validasi tipe file dengan `finfo` (bukan dari ekstensi nama file), nama file diacak
- Foto disimpan hanya setelah batas pengiriman dan validasi lolos
- Cookie sesi HttpOnly, SameSite, dan Secure saat HTTPS; keluar lewat POST
- Header keamanan (CSP tanpa skrip inline, anti-iframe, nosniff)
- Folder selain `public/` tidak bisa dibuka lewat web
- Folder `uploads/` tidak bisa mengeksekusi PHP

## Rencana berikutnya

- Statistik per kategori dan grafik pemakaian
- Tes otomatis untuk fungsi perhitungan cost per wear
