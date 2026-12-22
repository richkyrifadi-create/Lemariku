<?php
declare(strict_types=1);

/**
 * Pengujian fungsi keamanan.
 *
 * Jalankan dari folder proyek:  php tests/security_test.php
 * Tidak butuh server maupun MySQL.
 */

ob_start(); // sesi butuh header, jadi keluaran ditahan sampai bootstrap selesai
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/auth_throttle.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  OK    $label\n";
    } else {
        $failed++;
        echo "  GAGAL $label" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

echo "\n== Token CSRF ==\n";
check('sesi tanpa token + kiriman kosong ditolak', !csrf_is_valid(null, ''));
check('kosong lawan kosong ditolak', !csrf_is_valid('', ''));
check('tanpa kiriman ditolak', !csrf_is_valid('abc', null));
check('kiriman berupa array ditolak', !csrf_is_valid('abc', ['abc']));
check('token salah ditolak', !csrf_is_valid('abc', 'abd'));
check('token benar diterima', csrf_is_valid('abc', 'abc'));

echo "\n== Batas percobaan login ==\n";
function throttle_db(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE auth_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT,
        action TEXT, ip TEXT, account_key TEXT, attempted_at TEXT)');
    return $pdo;
}
$pdo = throttle_db();
$now = 1800000000;
$a = auth_account_key(1, 'a@t.id');
$b = auth_account_key(2, 'b@t.id');
$hasil = [];
for ($i = 0; $i < 7; $i++) {
    $hasil[] = auth_attempt($pdo, 'login', '1.1.1.1', $a, $now);
}
check('lima percobaan pertama boleh, sisanya ditolak',
      $hasil === [true, true, true, true, true, false, false]);
check('akun lain dari IP yang sama tidak ikut terblokir', auth_attempt($pdo, 'login', '1.1.1.1', $b, $now));
check('akun yang sama dari IP lain tidak ikut terblokir', auth_attempt($pdo, 'login', '2.2.2.2', $a, $now));
check('percobaan yang ditolak tidak memperpanjang blokir',
      auth_attempt($pdo, 'login', '1.1.1.1', $a, $now + AUTH_WINDOW_MINUTES * 60 + 1));

$pdo = throttle_db();
for ($i = 0; $i < 5; $i++) {
    auth_attempt($pdo, 'login', '1.1.1.1', $a, $now);
}
auth_clear($pdo, '1.1.1.1', $a);
check('login berhasil menghapus catatan gagal', auth_attempt($pdo, 'login', '1.1.1.1', $a, $now));

$pdo = throttle_db();
$lolos = 0;
for ($i = 0; $i < 40; $i++) {
    $lolos += (int) auth_attempt($pdo, 'login', '1.1.1.1', auth_account_key(null, "u$i@t.id"), $now);
}
check('ganti-ganti email dari satu IP tetap dibatasi', $lolos === AUTH_LOGIN_PER_IP, "lolos $lolos");
check('huruf besar-kecil email tidak membuka jatah baru',
      auth_account_key(null, 'A@T.id') === auth_account_key(null, 'a@t.id'));
check('email tidak tersimpan apa adanya', !str_contains(auth_account_key(null, 'a@t.id'), 'a@t.id'));

$pdo = throttle_db();
$lolos = 0;
for ($i = 0; $i < 15; $i++) {
    $lolos += (int) auth_attempt($pdo, 'register', '1.1.1.1', '', $now);
}
check('pendaftaran dari satu IP dibatasi', $lolos === AUTH_REGISTER_PER_IP, "lolos $lolos");
check('jatah daftar terpisah dari jatah login', auth_attempt($pdo, 'login', '1.1.1.1', $a, $now));

echo "\n== Kata sandi ==\n";
$hash = password_hash('benar1234', PASSWORD_DEFAULT);
check('kata sandi benar diterima', password_matches('benar1234', $hash));
check('kata sandi salah ditolak', !password_matches('salah1234', $hash));
check('akun yang tidak ada selalu ditolak', !password_matches('penyama waktu', null));

// --- akhir pengujian ---
echo "\n" . str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
