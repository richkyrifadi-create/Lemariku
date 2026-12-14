<?php
declare(strict_types=1);

/**
 * Pengujian mesin rekomendasi outfit.
 *
 * Jalankan dari folder proyek:  php tests/outfit_engine_test.php
 * Tidak butuh database, server, maupun pustaka tambahan.
 */

require __DIR__ . '/../src/outfit_engine.php';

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

/** Pembantu untuk menyusun data pakaian tiruan. */
function item(int $id, string $name, string $category, ?string $color = null,
              ?string $lastWorn = null, int $laundry = 0, string $season = 'Semua musim',
              ?string $accent = null): array
{
    return [
        'id' => $id, 'name' => $name, 'category_name' => $category,
        'color' => $color, 'color_accent' => $accent, 'season' => $season,
        'is_laundry' => $laundry, 'last_worn' => $lastWorn, 'image' => null,
    ];
}

$today = '2026-11-29';

echo "\n== Warna dari palet terbaca pasti ==\n";
check('Hitam netral', outfit_color_family('Hitam') === 'netral');
check('Navy netral', outfit_color_family('Navy') === 'netral');
check('Merah hangat', outfit_color_family('Merah') === 'hangat');
check('Biru dingin', outfit_color_family('Biru') === 'dingin');
check('Motif diperlakukan sebagai warna mencolok', outfit_color_family('Motif') === 'motif');
check('huruf kecil tetap cocok', outfit_color_family('hitam') === 'netral');
check('color_canonical merapikan huruf', color_canonical('bIrU') === 'Biru');
check('color_canonical menolak yang di luar palet', color_canonical('warna karangan') === null);
check('color_canonical menolak kosong', color_canonical('') === null);
check('tiap warna palet punya keluarga yang sah',
      array_reduce(COLOR_PALETTE, fn($c, $d) =>
          $c && in_array($d['family'], ['netral', 'hangat', 'dingin', 'motif'], true), true));

echo "\n== Tebak keluarga warna (data lama, teks bebas) ==\n";
check('"begie" (salah ketik) terbaca netral', outfit_color_family('begie') === 'netral');
check('"coklat dan krem" netral', outfit_color_family('coklat dan krem') === 'netral');
check('"navy" netral, bukan dingin', outfit_color_family('navy') === 'netral');
check('"biru dongker" netral', outfit_color_family('biru dongker') === 'netral');
check('"biru" dingin', outfit_color_family('biru') === 'dingin');
check('"merah" hangat', outfit_color_family('merah') === 'hangat');
check('warna tak dikenal dianggap netral', outfit_color_family('warna aneh') === 'netral');
check('kosong dianggap netral', outfit_color_family(null) === 'netral');

echo "\n== Skor kesegaran ==\n";
check('belum pernah dipakai bernilai penuh', outfit_freshness(null, $today) === 1.0);
check('dipakai hari ini bernilai nol', outfit_freshness($today, $today) === 0.0);
check('90 hari mencapai batas atas', outfit_freshness('2026-08-31', $today) === 1.0);
check('30 hari kira-kira sepertiga', abs(outfit_freshness('2026-10-30', $today) - 0.333) < 0.01);

echo "\n== Musim ditebak dari bulan ==\n";
check('November penghujan', outfit_current_season('2026-11-29') === 'Penghujan');
check('Juli kemarau', outfit_current_season('2026-07-15') === 'Kemarau');

echo "\n== Penyusunan outfit ==\n";

$lemari = [
    item(1, 'Henley putih', 'Atasan', 'putih', '2026-11-28'),
    item(2, 'Kemeja flanel', 'Atasan', 'navy', null),
    item(3, 'Celana beige', 'Bawahan', 'begie', '2026-06-01'),
    item(4, 'Chino hitam', 'Bawahan', 'hitam', '2026-11-27'),
    item(5, 'Sneakers krem', 'Sepatu', 'krem', '2026-11-20'),
    item(6, 'Boots coklat', 'Sepatu', 'coklat', null),
];

$hasil = suggest_outfits($lemari, ['today' => $today], 3);
check('menghasilkan 3 rekomendasi', count($hasil) === 3, 'dapat ' . count($hasil));

$lengkap = true;
foreach ($hasil as $outfit) {
    $slots = array_map(fn($i) => outfit_slot_of($i['category_name']), $outfit['items']);
    if (!in_array('top', $slots, true) || !in_array('bottom', $slots, true)) {
        $lengkap = false;
    }
}
check('tiap outfit punya atasan dan bawahan', $lengkap);

$semuaId = [];
foreach ($hasil as $outfit) {
    foreach ($outfit['items'] as $i) {
        $semuaId[] = $i['id'];
    }
}
check('ketiganya tidak kembar persis', count(array_unique($semuaId)) >= 5,
      'hanya ' . count(array_unique($semuaId)) . ' pakaian berbeda dipakai');

check('tiap outfit punya alasan', array_reduce($hasil, fn($c, $o) => $c && $o['reasons'] !== [], true));

echo "\n== Pakaian kotor tidak ikut ==\n";
$lemariKotor = $lemari;
$lemariKotor[2]['is_laundry'] = 1;  // Celana beige
$lemariKotor[3]['is_laundry'] = 1;  // Chino hitam
$hasilKotor = suggest_outfits($lemariKotor, ['today' => $today], 3);
check('tanpa bawahan bersih, tidak ada rekomendasi', $hasilKotor === [],
      'malah dapat ' . count($hasilKotor));

$lemariSatu = $lemari;
$lemariSatu[3]['is_laundry'] = 1;  // sisakan Celana beige saja
$hasilSatu = suggest_outfits($lemariSatu, ['today' => $today], 3);
$pakaiKotor = false;
foreach ($hasilSatu as $outfit) {
    foreach ($outfit['items'] as $i) {
        if ($i['id'] === 4) {
            $pakaiKotor = true;
        }
    }
}
check('pakaian yang ditandai dicuci tidak pernah muncul', !$pakaiKotor);

echo "\n== Prioritas pakaian yang lama menganggur ==\n";
$hasilPertama = $hasil[0]['items'];
$idPertama = array_map(fn($i) => $i['id'], $hasilPertama);
check('kemeja flanel yang belum pernah dipakai muncul di rekomendasi teratas',
      in_array(2, $idPertama, true) || in_array(6, $idPertama, true),
      'isi: ' . implode(',', $idPertama));

echo "\n== Dress menggantikan atasan dan bawahan ==\n";
$lemariDress = [
    item(10, 'Dress linen', 'Dress', 'krem', null),
    item(11, 'Sandal kulit', 'Sepatu', 'coklat', null),
];
$hasilDress = suggest_outfits($lemariDress, ['today' => $today], 3);
check('dress saja sudah cukup jadi outfit', count($hasilDress) >= 1);
check('dress tidak dipasangkan dengan bawahan',
      count($hasilDress) > 0 && count($hasilDress[0]['items']) === 2);

echo "\n== Lemari kosong atau kurang ==\n";
check('lemari kosong tidak error', suggest_outfits([], ['today' => $today]) === []);
check('hanya sepatu tidak menghasilkan outfit',
      suggest_outfits([item(20, 'Sepatu', 'Sepatu', 'hitam')], ['today' => $today]) === []);

$tanpaSepatu = [
    item(30, 'Kaos', 'Atasan', 'putih', null),
    item(31, 'Celana', 'Bawahan', 'hitam', null),
];
check('tanpa sepatu, outfit tetap disusun', count(suggest_outfits($tanpaSepatu, ['today' => $today])) >= 1);

echo "\n== Kombinasi yang baru dipakai diturunkan ==\n";
$combos = [[1, 3, 5]];
$hasilUlang = suggest_outfits($lemari, ['today' => $today, 'recent_combos' => $combos], 3);
$teratas = array_map(fn($i) => $i['id'], $hasilUlang[0]['items']);
sort($teratas);
check('kombinasi yang persis pernah dipakai tidak jadi nomor satu',
      $teratas !== [1, 3, 5], 'teratas: ' . implode(',', $teratas));

echo "\n== Keserasian warna ==\n";
$netral = [item(1, 'a', 'Atasan', 'putih'), item(2, 'b', 'Bawahan', 'hitam')];
$satuBerani = [item(1, 'a', 'Atasan', 'merah'), item(2, 'b', 'Bawahan', 'hitam')];
$duaBerani = [item(1, 'a', 'Atasan', 'merah'), item(2, 'b', 'Bawahan', 'hijau')];
$motifPlusBerani = [item(1, 'a', 'Atasan', 'Motif'), item(2, 'b', 'Bawahan', 'Merah')];
$motifPlusNetral = [item(1, 'a', 'Atasan', 'Motif'), item(2, 'b', 'Bawahan', 'Hitam')];
check('serba netral bernilai tertinggi', outfit_color_score($netral) === 1.0);
check('satu warna berani masih bagus', outfit_color_score($satuBerani) === 0.85);
check('dua keluarga warna berani diturunkan', outfit_color_score($duaBerani) === 0.4);
check('motif dengan netral masih bagus', outfit_color_score($motifPlusNetral) === 0.85);
check('motif bertabrakan dengan warna berani lain', outfit_color_score($motifPlusBerani) === 0.4);

echo "\n== Warna pendukung ==\n";

// Celana coklat beraksen krem + atasan krem: warna krem mengikat keduanya.
$terikat = [
    item(1, 'Atasan krem', 'Atasan', 'Krem'),
    item(2, 'Celana coklat', 'Bawahan', 'Coklat', null, 0, 'Semua musim', 'Krem'),
];
$takTerikat = [
    item(1, 'Atasan hitam', 'Atasan', 'Hitam'),
    item(2, 'Celana coklat', 'Bawahan', 'Coklat', null, 0, 'Semua musim', 'Krem'),
];
check('warna pendukung yang senada terdeteksi', outfit_harmony_match($terikat) === 'Krem');
check('tanpa yang senada mengembalikan null', outfit_harmony_match($takTerikat) === null);
check('tanpa warna pendukung sama sekali juga null',
      outfit_harmony_match([item(1, 'a', 'Atasan', 'Hitam'), item(2, 'b', 'Bawahan', 'Krem')]) === null);

// Warna pendukung ikut dihitung saat menilai tabrakan.
$aksenBerani = [
    item(1, 'Atasan krem', 'Atasan', 'Krem', null, 0, 'Semua musim', 'Merah'),
    item(2, 'Celana hitam', 'Bawahan', 'Hitam'),
];
$aksenBeraniTabrakan = [
    item(1, 'Atasan krem', 'Atasan', 'Krem', null, 0, 'Semua musim', 'Merah'),
    item(2, 'Celana biru', 'Bawahan', 'Biru'),
];
check('satu warna pendukung mencolok di antara netral masih bagus',
      outfit_color_score($aksenBerani) === 0.85);
check('warna pendukung mencolok tetap bisa bertabrakan',
      outfit_color_score($aksenBeraniTabrakan) === 0.4);

// Outfit yang terikat warna harus mengalahkan yang tidak, bila sisanya setara.
$lemariAksen = [
    item(1, 'Atasan krem', 'Atasan', 'Krem'),
    item(2, 'Atasan hitam', 'Atasan', 'Hitam'),
    item(3, 'Celana coklat', 'Bawahan', 'Coklat', null, 0, 'Semua musim', 'Krem'),
];
$hasilAksen = suggest_outfits($lemariAksen, ['today' => $today], 1);
$idTeratas = array_map(fn($i) => (int) $i['id'], $hasilAksen[0]['items']);
sort($idTeratas);
check('outfit yang warnanya saling terikat jadi pilihan pertama',
      $idTeratas === [1, 3], 'teratas: ' . implode(',', $idTeratas));
check('alasannya menyebut warna yang mengikat',
      (bool) array_filter($hasilAksen[0]['reasons'], fn($r) => str_contains($r, 'krem')),
      implode(' | ', $hasilAksen[0]['reasons']));

echo "\n== Seed menghasilkan variasi ==\n";

/** Ringkas hasil jadi teks, supaya mudah dibandingkan antar seed. */
function sidik(array $hasil): string
{
    $baris = [];
    foreach ($hasil as $outfit) {
        $ids = array_map(fn($i) => (int) $i['id'], $outfit['items']);
        sort($ids);
        $baris[] = implode('-', $ids);
    }
    return implode('|', $baris);
}

$variasi = [];
foreach ([0, 1, 2, 3, 4, 5] as $s) {
    $hasilSeed = suggest_outfits($lemari, ['today' => $today, 'seed' => $s], 3);
    check("seed $s tetap menghasilkan 3 outfit valid", count($hasilSeed) === 3);
    $variasi[sidik($hasilSeed)] = true;
}
check('"Acak ulang" benar-benar mengubah hasil', count($variasi) >= 2,
      'semua seed memberi hasil sama persis');

$tanpaSeed1 = sidik(suggest_outfits($lemari, ['today' => $today, 'seed' => 0], 3));
$tanpaSeed2 = sidik(suggest_outfits($lemari, ['today' => $today, 'seed' => 0], 3));
check('seed 0 selalu memberi hasil sama (bisa diuji)', $tanpaSeed1 === $tanpaSeed2);

echo "\n";
echo str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
