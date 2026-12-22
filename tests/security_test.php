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

// --- akhir pengujian ---
echo "\n" . str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
