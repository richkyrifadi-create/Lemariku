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

// ---------------------------------------------------------------------------
// Integrasi Phase 2: Style Engine dan Rotation Engine disatukan di sini.
// ---------------------------------------------------------------------------

echo "\n== Tiga jenis rekomendasi ==\n";
$hasilTiga = suggest_outfits($lemari, ['today' => $today], 3);
$jenis = array_map(fn($o) => $o['kind'], $hasilTiga);
check('jenisnya berurutan: best, alternative, explore',
      $jenis === ['best', 'alternative', 'explore'], implode(', ', $jenis));
check('tiap rekomendasi punya label yang bisa dibaca',
      array_reduce($hasilTiga, fn($c, $o) => $c && $o['kind_label'] !== '', true));
check('tiap rekomendasi punya rincian per aspek',
      array_reduce($hasilTiga, fn($c, $o) => $c && count($o['breakdown']) >= 5, true));
check('rincian memuat aspek rotasi',
      (bool) array_filter($hasilTiga[0]['breakdown'], fn($r) => $r['label'] === 'Rotasi'));
check('tiap rekomendasi memuat skor per komponen',
      isset($hasilTiga[0]['parts']['style'], $hasilTiga[0]['parts']['rotation'],
            $hasilTiga[0]['parts']['season']));
check('skor gabungan tidak keluar rentang',
      array_reduce($hasilTiga, fn($c, $o) => $c && $o['score'] >= 0.0 && $o['score'] <= 1.0, true));
check('limit 1 hanya mengembalikan Paling cocok',
      count(suggest_outfits($lemari, ['today' => $today], 1)) === 1);

echo "\n== 12. Tidak ada outfit duplikat ==\n";
$sidikPerOutfit = [];
foreach ($hasilTiga as $outfit) {
    $ids = array_map(fn($i) => (int) $i['id'], $outfit['items']);
    sort($ids);
    $sidikPerOutfit[] = implode('-', $ids);
}
check('ketiga rekomendasi berbeda isinya',
      count(array_unique($sidikPerOutfit)) === 3, implode(' | ', $sidikPerOutfit));

echo "\n== 13. Explore berbeda dari Best Match ==\n";
$best = array_map(fn($i) => (int) $i['id'], $hasilTiga[0]['items']);
$explore = array_map(fn($i) => (int) $i['id'], $hasilTiga[2]['items']);
sort($best);
sort($explore);
check('Explore tidak sama persis dengan Best Match', $best !== $explore);
check('Explore bukan sekadar nilai terendah',
      $hasilTiga[2]['score'] > 0.0);

// Lemari contoh hanya punya dua pilihan per slot, jadi setelah Best dan
// Alternatif memakai keenamnya, pengulangan tidak terhindarkan. Syarat
// berbagi paling banyak satu pakaian diuji di lemari yang pilihannya cukup.
$lemariLuas = [];
foreach ([['Atasan', 'Putih'], ['Atasan', 'Hitam'], ['Atasan', 'Navy'], ['Atasan', 'Krem'],
          ['Bawahan', 'Hitam'], ['Bawahan', 'Navy'], ['Bawahan', 'Khaki'], ['Bawahan', 'Denim'],
          ['Sepatu', 'Hitam'], ['Sepatu', 'Coklat'], ['Sepatu', 'Putih'], ['Sepatu', 'Krem']]
         as $n => $spec) {
    $lemariLuas[] = item($n + 1, $spec[1] . ' ' . $spec[0], $spec[0], $spec[1]);
}
$hasilLuas = suggest_outfits($lemariLuas, ['today' => $today], 3);
$bestLuas = array_map(fn($i) => (int) $i['id'], $hasilLuas[0]['items']);
$exploreLuas = array_map(fn($i) => (int) $i['id'], $hasilLuas[2]['items']);
check('di lemari yang cukup, Explore berbagi paling banyak satu pakaian',
      count(array_intersect($bestLuas, $exploreLuas)) <= 1,
      'berbagi ' . count(array_intersect($bestLuas, $exploreLuas)));
check('di lemari yang cukup, ketiganya tetap berbeda',
      count(array_unique(array_map(function ($o) {
          $ids = array_map(fn($i) => (int) $i['id'], $o['items']);
          sort($ids);
          return implode('-', $ids);
      }, $hasilLuas))) === 3);
check('Explore tetap lolos batas minimum kecocokan',
      $hasilTiga[2]['parts']['style_known'] === false
      || $hasilTiga[2]['parts']['style'] >= OUTFIT_MIN_STYLE);

echo "\n== 14. Deterministik saat mutunya jelas berbeda ==\n";
// Atasan hitam cocok dengan bawahan hijau; atasan merah bertabrakan.
// Selisih mutunya jauh di atas OUTFIT_TIE_EPSILON, jadi seed tidak boleh
// mengubah siapa yang menang.
$lemariJelas = [
    item(1, 'Atasan merah', 'Atasan', 'Merah'),
    item(2, 'Atasan hitam', 'Atasan', 'Hitam'),
    item(3, 'Celana hijau', 'Bawahan', 'Hijau'),
];
$pemenang = [];
foreach ([0, 1, 2, 3, 4, 5, 6, 7] as $s) {
    $teratas = array_map(fn($i) => (int) $i['id'], suggest_outfits($lemariJelas,
        ['today' => $today, 'seed' => $s], 1)[0]['items']);
    sort($teratas);
    $pemenang[implode('-', $teratas)] = true;
}
check('seed tidak mengubah pemenang saat mutunya jelas berbeda',
      count($pemenang) === 1, 'dapat: ' . implode(' | ', array_keys($pemenang)));
check('yang menang adalah kombinasi yang warnanya cocok',
      array_key_first($pemenang) === '2-3', 'dapat ' . array_key_first($pemenang));

echo "\n== 15. Batas kandidat tidak membuang kombinasi bagus ==\n";
// Tujuh atasan merah yang belum pernah dipakai, dan satu atasan hitam yang
// juga belum pernah dipakai. Dengan pemotongan berdasarkan kesegaran saja,
// atasan hitam bisa terbuang sebelum sempat dinilai, padahal dialah yang
// paling cocok dengan bawahan hijau.
$lemariBanyak = [];
for ($i = 1; $i <= 7; $i++) {
    $lemariBanyak[] = item($i, 'Atasan merah ' . $i, 'Atasan', 'Merah');
}
$lemariBanyak[] = item(8, 'Atasan hitam', 'Atasan', 'Hitam');
$lemariBanyak[] = item(9, 'Celana hijau', 'Bawahan', 'Hijau');

$hasilBanyak = suggest_outfits($lemariBanyak, ['today' => $today], 1);
$idBanyak = array_map(fn($i) => (int) $i['id'], $hasilBanyak[0]['items']);
check('kombinasi terbaik tetap ditemukan walau kandidatnya banyak',
      in_array(8, $idBanyak, true), 'teratas: ' . implode(',', $idBanyak));
check('batas kandidat per slot dinaikkan jadi 12',
      OUTFIT_CANDIDATES_PER_SLOT === 12, 'dapat ' . OUTFIT_CANDIDATES_PER_SLOT);

// Lemari besar: pastikan tidak meledak dan tetap selesai cepat.
$lemariBesar = [];
for ($i = 1; $i <= 40; $i++) {
    $lemariBesar[] = item($i, 'Atasan ' . $i, 'Atasan', 'Hitam');
    $lemariBesar[] = item(100 + $i, 'Bawahan ' . $i, 'Bawahan', 'Navy');
    $lemariBesar[] = item(200 + $i, 'Sepatu ' . $i, 'Sepatu', 'Coklat');
}
$mulai = microtime(true);
$hasilBesar = suggest_outfits($lemariBesar, ['today' => $today], 3);
$durasi = microtime(true) - $mulai;
check('lemari 120 pakaian tetap menghasilkan 3 rekomendasi', count($hasilBesar) === 3);
check('lemari besar selesai di bawah 2 detik', $durasi < 2.0,
      'butuh ' . round($durasi, 2) . ' detik');

echo "\n== Rotasi tidak bisa mengalahkan gaya yang buruk ==\n";
// Kombinasi yang warnanya bertabrakan tapi sudah lama menganggur tidak boleh
// mengalahkan kombinasi yang warnanya cocok walau baru saja dipakai.
$lemariUji = [
    item(1, 'Atasan merah', 'Atasan', 'Merah', '2026-01-01'),
    item(2, 'Atasan hitam', 'Atasan', 'Hitam', '2026-11-26'),
    item(3, 'Celana hijau', 'Bawahan', 'Hijau', '2026-11-26'),
];
$hasilUji = suggest_outfits($lemariUji, ['today' => $today], 1);
$idUji = array_map(fn($i) => (int) $i['id'], $hasilUji[0]['items']);
sort($idUji);
check('gaya tetap dominan atas rotasi', $idUji === [2, 3], 'teratas: ' . implode(',', $idUji));

echo "\n== Atribut NULL tidak menyingkirkan pakaian lama ==\n";
// Seluruh lemari contoh di atas tidak punya satu pun atribut Phase 2.
check('pakaian tanpa atribut tetap direkomendasikan', count($hasilTiga) === 3);
check('gaya tetap dinilai dari warna yang memang diketahui',
      $hasilTiga[0]['parts']['style_known'] === true);
check('tanpa atribut Phase 2, gayanya tidak dinilai buruk',
      $hasilTiga[0]['parts']['style'] >= 0.8, 'dapat ' . $hasilTiga[0]['parts']['style']);
check('confidence rendah saat hanya warna yang diketahui',
      $hasilTiga[0]['parts']['style_confidence'] <= 0.35,
      'dapat ' . $hasilTiga[0]['parts']['style_confidence']);

// Tanpa warna sama sekali dan tanpa atribut, barulah gayanya benar-benar
// tidak diketahui. Di situ skornya netral, bukan nol.
$tanpaApaPun = suggest_outfits([
    item(50, 'Atasan polos', 'Atasan', null),
    item(51, 'Bawahan polos', 'Bawahan', null),
], ['today' => $today], 1);
check('tanpa warna dan atribut, gaya ditandai belum diketahui',
      $tanpaApaPun[0]['parts']['style_known'] === false);
check('belum diketahui bernilai netral, bukan nol',
      $tanpaApaPun[0]['parts']['style'] === 0.5);

$lemariBeratribut = [
    item(1, 'Kemeja', 'Atasan', 'Putih') + ['style' => 'Smart Casual', 'formality' => 3,
        'fit' => 'Regular', 'pattern' => 'Plain'],
    item(2, 'Chino', 'Bawahan', 'Navy') + ['style' => 'Smart Casual', 'formality' => 3,
        'fit' => 'Slim', 'pattern' => 'Plain'],
];
$hasilAtribut = suggest_outfits($lemariBeratribut, ['today' => $today], 1);
check('pakaian beratribut dinilai gayanya',
      $hasilAtribut[0]['parts']['style_known'] === true);
check('confidence ikut dilaporkan',
      $hasilAtribut[0]['parts']['style_confidence'] > 0.0);
check('alasannya menyebut gaya yang terbaca',
      (bool) array_filter($hasilAtribut[0]['reasons'],
          fn($r) => str_contains($r, 'Smart Casual')),
      implode(' | ', $hasilAtribut[0]['reasons']));

echo "\n== Regresi: \"Acak ulang\" tetap bekerja saat slot sempit ==\n";
// Lima atasan tetapi hanya dua bawahan dan dua sepatu. Best dan Alternatif
// menghabiskan seluruh bawahan dan sepatu, sehingga kelompok Explore pernah
// menyusut jadi kosong dan tombol "Acak ulang" tidak mengubah apa pun.
$lemariSempit = [
    item(1, 'Atasan putih', 'Atasan', 'Putih'),
    item(2, 'Atasan navy', 'Atasan', 'Navy'),
    item(3, 'Atasan krem', 'Atasan', 'Krem'),
    item(4, 'Atasan hitam', 'Atasan', 'Hitam'),
    item(5, 'Atasan abu', 'Atasan', 'Abu-abu'),
    item(6, 'Celana hitam', 'Bawahan', 'Hitam'),
    item(7, 'Celana khaki', 'Bawahan', 'Khaki'),
    item(8, 'Sepatu putih', 'Sepatu', 'Putih'),
    item(9, 'Sepatu coklat', 'Sepatu', 'Coklat'),
];
$variasiSempit = [];
foreach ([0, 1, 2, 3, 4, 5] as $s) {
    $hasilSempit = suggest_outfits($lemariSempit, ['today' => $today, 'seed' => $s], 3);
    check("slot sempit, seed $s tetap menghasilkan 3 outfit", count($hasilSempit) === 3);
    $variasiSempit[sidik($hasilSempit)] = true;
}
check('slot sempit tetap memberi variasi antar seed', count($variasiSempit) >= 2,
      'semua seed memberi hasil sama persis');
check('kelompok Explore punya batas bawah yang masuk akal',
      OUTFIT_EXPLORE_POOL >= 2, 'dapat ' . OUTFIT_EXPLORE_POOL);

echo "\n== Regresi: masa istirahat berlaku di lemari yang cukup besar ==\n";
// Slot atasan berisi 5 pakaian, jadi masa istirahat aktif. Atasan yang
// dipakai kemarin tidak boleh muncul sama sekali.
$kemarin = date('Y-m-d', strtotime($today . ' -1 day'));
$lemariIstirahat = $lemariSempit;
$lemariIstirahat[0]['last_worn'] = $kemarin;
$munculIstirahat = false;
foreach ([0, 1, 2, 3] as $s) {
    foreach (suggest_outfits($lemariIstirahat, ['today' => $today, 'seed' => $s], 3) as $outfit) {
        foreach ($outfit['items'] as $i) {
            if ((int) $i['id'] === 1) {
                $munculIstirahat = true;
            }
        }
    }
}
check('pakaian yang dipakai kemarin tidak pernah ditawarkan', !$munculIstirahat);

// Di slot yang pilihannya sedikit, masa istirahat dilewati supaya outfit
// tetap bisa disusun.
$lemariKecil = [
    item(1, 'Atasan', 'Atasan', 'Putih', $kemarin),
    item(2, 'Bawahan', 'Bawahan', 'Hitam'),
];
check('di lemari kecil, masa istirahat tidak mematikan rekomendasi',
      count(suggest_outfits($lemariKecil, ['today' => $today], 1)) === 1);

echo "\n== Bobot terpusat ==\n";
check('bobot penggabungan berjumlah satu',
      abs(array_sum(OUTFIT_WEIGHTS) - 1.0) < 0.0001);
check('gaya berbobot lebih besar daripada rotasi',
      OUTFIT_WEIGHTS['style'] > OUTFIT_WEIGHTS['rotation']);

echo "\n";
echo str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
