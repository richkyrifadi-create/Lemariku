<?php
declare(strict_types=1);

/**
 * Pengujian Rotation Engine.
 *
 * Jalankan dari folder proyek:  php tests/rotation_engine_test.php
 * Tidak butuh database, server, maupun pustaka tambahan.
 */

require __DIR__ . '/../src/rotation_engine.php';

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

function it(int $id, string $category, ?string $lastWorn = null, int $wearCount = 0): array
{
    return [
        'id' => $id,
        'name' => 'Item ' . $id,
        'category_name' => $category,
        'last_worn' => $lastWorn,
        'wear_count' => $wearCount,
    ];
}

$today = '2026-12-21';

echo "\n== 11. Item yang sudah lama tidak digunakan ==\n";
check('90 hari mencapai batas atas', rotation_freshness('2026-09-22', $today) === 1.0);
check('180 hari tidak melebihi batas atas', rotation_freshness('2026-06-24', $today) === 1.0);
check('30 hari kira-kira sepertiga',
      abs(rotation_freshness('2026-11-21', $today) - 0.333) < 0.01);
check('dipakai hari ini bernilai nol', rotation_freshness($today, $today) === 0.0);
check('lebih lama tidak dipakai berarti nilai lebih tinggi',
      rotation_freshness('2026-10-21', $today) > rotation_freshness('2026-12-11', $today));

echo "\n== 9. Item tanpa riwayat pemakaian ==\n";
check('belum pernah dipakai bernilai penuh', rotation_freshness(null, $today) === 1.0);
check('string kosong diperlakukan sama dengan belum pernah',
      rotation_freshness('', $today) === 1.0);
check('jarak hari untuk yang belum pernah dipakai adalah null',
      rotation_days_since(null, $today) === null);
check('lemari tanpa riwayat sama sekali tidak error',
      is_float(rotation_score([it(1, 'Atasan'), it(2, 'Bawahan')], ['today' => $today])['score']));
check('lemari tanpa riwayat bernilai tinggi, bukan nol',
      rotation_score([it(1, 'Atasan'), it(2, 'Bawahan')], ['today' => $today])['score'] > 0.9);
check('pakaian yang belum pernah dipakai disebut di alasan',
      str_contains(
          implode(' ', rotation_score([it(1, 'Atasan')], ['today' => $today])['notes']),
          'belum pernah dipakai'
      ));

echo "\n== Masa istirahat ==\n";
$slotBesar = 6;
check('dipakai kemarin sedang istirahat',
      rotation_is_resting(it(1, 'Atasan', '2026-12-20'), $today, $slotBesar) === true);
check('dipakai dua hari lalu sudah boleh muncul',
      rotation_is_resting(it(1, 'Atasan', '2026-12-19'), $today, $slotBesar) === false);
check('belum pernah dipakai tidak pernah istirahat',
      rotation_is_resting(it(1, 'Atasan', null), $today, $slotBesar) === false);
check('sepatu dikecualikan dari masa istirahat',
      rotation_is_resting(it(1, 'Sepatu', '2026-12-20'), $today, $slotBesar) === false);
check('aksesoris dikecualikan dari masa istirahat',
      rotation_is_resting(it(1, 'Aksesoris', '2026-12-20'), $today, $slotBesar) === false);
check('di lemari kecil masa istirahat dilewati',
      rotation_is_resting(it(1, 'Atasan', '2026-12-20'), $today, 3) === false);
check('di lemari cukup besar masa istirahat berlaku',
      rotation_is_resting(it(1, 'Atasan', '2026-12-20'), $today, 4) === true);

echo "\n== 10. Item yang sering digunakan ==\n";
$cukup = ROTATION_MIN_HISTORY + 10;
check('tepat rata-rata bernilai menengah',
      abs(rotation_utilization(5, 5.0, $cukup) - 1.0) < 0.001);
check('dua kali rata-rata ditekan setengah',
      abs(rotation_utilization(10, 5.0, $cukup) - 0.5) < 0.001);
check('tiga kali rata-rata ditekan ke nol',
      rotation_utilization(15, 5.0, $cukup) === 0.0);
check('tidak pernah negatif walau sangat sering dipakai',
      rotation_utilization(100, 5.0, $cukup) === 0.0);
check('belum pernah dipakai bernilai penuh',
      rotation_utilization(0, 5.0, $cukup) === 1.0);
check('jarang dipakai menang atas sering dipakai',
      rotation_utilization(2, 5.0, $cukup) > rotation_utilization(9, 5.0, $cukup));
check('riwayat terlalu sedikit mengembalikan null, bukan tebakan',
      rotation_utilization(5, 5.0, 3) === null);
check('lemari yang belum pernah dipakai sama sekali tidak dibagi nol',
      rotation_utilization(0, 0.0, $cukup) === 1.0);

check('rata-rata pemakaian dihitung benar',
      abs(rotation_average_wear([it(1, 'Atasan', null, 2), it(2, 'Bawahan', null, 4)]) - 3.0) < 0.001);
check('rata-rata lemari kosong adalah nol', rotation_average_wear([]) === 0.0);

echo "\n== Tidak hanya mengutamakan yang paling lama menganggur ==\n";
$konteks = ['today' => $today, 'average_wear' => 5.0, 'history_size' => $cukup];
$lamaTapiSering = rotation_score([it(1, 'Atasan', '2026-10-21', 20)], $konteks);
$agakBaruTapiJarang = rotation_score([it(2, 'Atasan', '2026-12-05', 1)], $konteks);
check('yang sering dipakai tidak otomatis menang walau lama menganggur',
      $agakBaruTapiJarang['score'] > $lamaTapiSering['score'],
      'jarang ' . round($agakBaruTapiJarang['score'], 3)
      . ' vs sering ' . round($lamaTapiSering['score'], 3));

echo "\n== 12. Pengulangan kombinasi ==\n";
$riwayat = [
    ['items' => [1, 2, 3], 'date' => '2026-12-20'],
    ['items' => [4, 5, 6], 'date' => '2026-11-01'],
];
check('kombinasi persis sama dan baru bernilai tinggi',
      rotation_repetition([1, 2, 3], $riwayat, $today) > 0.85);
check('kombinasi yang sama sekali baru bernilai nol',
      rotation_repetition([7, 8, 9], $riwayat, $today) === 0.0);
check('sebagian sama bernilai di antaranya',
      rotation_repetition([1, 2, 9], $riwayat, $today) > 0.0
      && rotation_repetition([1, 2, 9], $riwayat, $today)
         < rotation_repetition([1, 2, 3], $riwayat, $today));
check('berbanding lurus dengan jumlah potong yang berulang',
      rotation_repetition([1, 2, 9], $riwayat, $today)
      > rotation_repetition([1, 8, 9], $riwayat, $today));
check('pengulangan lama tidak seberat pengulangan baru',
      rotation_repetition([4, 5, 6], $riwayat, $today)
      < rotation_repetition([1, 2, 3], $riwayat, $today));
check('pengulangan lebih dari 14 hari lalu tidak dihitung',
      rotation_repetition([4, 5, 6], $riwayat, $today) === 0.0);
check('riwayat kosong tidak menghukum', rotation_repetition([1, 2], [], $today) === 0.0);
check('kombinasi kosong tidak error', rotation_repetition([], $riwayat, $today) === 0.0);
check('nilai pengulangan tidak pernah lebih dari satu',
      rotation_repetition([1, 2, 3], $riwayat, $today) <= 1.0);

$ulang = rotation_score([it(1, 'Atasan', null), it(2, 'Bawahan', null), it(3, 'Sepatu', null)],
                        ['today' => $today, 'history' => $riwayat]);
$baru = rotation_score([it(7, 'Atasan', null), it(8, 'Bawahan', null), it(9, 'Sepatu', null)],
                       ['today' => $today, 'history' => $riwayat]);
check('kombinasi yang baru saja dipakai kalah dari yang baru',
      $baru['score'] > $ulang['score'],
      'baru ' . round($baru['score'], 3) . ' vs ulang ' . round($ulang['score'], 3));
check('alasannya menyebut kemiripan dengan yang baru dipakai',
      str_contains(implode(' ', $ulang['notes']), 'Mirip'));

echo "\n== Riwayat dari wear_logs ==\n";
$byDate = ['2026-12-20' => [1, 2, 3], '2026-12-18' => [4, 5]];
$diubah = rotation_history_from_wear_logs($byDate);
check('jumlah catatan riwayat sesuai', count($diubah) === 2);
check('tanggal ikut terbawa', $diubah[0]['date'] === '2026-12-20');
check('item_id dijadikan bilangan bulat', $diubah[0]['items'] === [1, 2, 3]);
check('riwayat kosong menghasilkan daftar kosong',
      rotation_history_from_wear_logs([]) === []);

echo "\n== Skor rotasi secara keseluruhan ==\n";
$kosongKonteks = ['today' => $today];
check('kombinasi kosong bernilai nol tanpa error',
      rotation_score([], $kosongKonteks)['score'] === 0.0);
check('skor selalu di dalam rentang 0 sampai 1',
      rotation_score([it(1, 'Atasan', '2026-12-20', 50)], $konteks)['score'] >= 0.0
      && rotation_score([it(1, 'Atasan', null, 0)], $konteks)['score'] <= 1.0);
check('confidence turun saat riwayat belum cukup',
      rotation_score([it(1, 'Atasan')], ['today' => $today, 'history_size' => 2])['confidence'] < 1.0);
check('confidence penuh saat riwayat cukup',
      rotation_score([it(1, 'Atasan')], $konteks)['confidence'] === 1.0);
check('riwayat tipis disebutkan terus terang di alasan',
      str_contains(
          implode(' ', rotation_score([it(1, 'Atasan')],
              ['today' => $today, 'history_size' => 2])['notes']),
          'belum cukup'
      ));
check('rincian per aspek ikut dikembalikan',
      array_key_exists('freshness', rotation_score([it(1, 'Atasan')], $konteks)['parts'])
      && array_key_exists('utilization', rotation_score([it(1, 'Atasan')], $konteks)['parts'])
      && array_key_exists('repetition', rotation_score([it(1, 'Atasan')], $konteks)['parts']));
check('pemerataan tercatat null saat riwayat tipis',
      rotation_score([it(1, 'Atasan')], ['today' => $today, 'history_size' => 2])
          ['parts']['utilization'] === null);
check('semua bobot rotasi berjumlah satu',
      abs(array_sum(ROTATION_WEIGHTS) - 1.0) < 0.0001);

echo "\n== Pakaian paling lama menganggur dikenali ==\n";
$set = [it(1, 'Atasan', '2026-12-19'), it(2, 'Bawahan', '2026-10-01'), it(3, 'Sepatu', '2026-12-15')];
$tertua = rotation_oldest($set, $today);
check('memilih yang paling lama menganggur', $tertua['name'] === 'Item 2');
check('jumlah harinya dihitung', $tertua['days'] === 81, 'dapat ' . var_export($tertua['days'], true));
check('yang belum pernah dipakai didahulukan',
      rotation_oldest([it(1, 'Atasan', '2026-10-01'), it(2, 'Bawahan', null)], $today)['days'] === null);
check('set kosong mengembalikan null', rotation_oldest([], $today) === null);

echo "\n";
echo str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
