<?php
declare(strict_types=1);

/**
 * Pengujian Style Engine.
 *
 * Jalankan dari folder proyek:  php tests/style_engine_test.php
 * Tidak butuh database, server, maupun pustaka tambahan.
 */

require __DIR__ . '/../src/style_engine.php';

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

/**
 * Pakaian tiruan. Atribut sengaja null kecuali disebutkan, supaya setiap
 * pengujian hanya menyalakan atribut yang sedang diuji.
 */
function it(int $id, string $category, array $attrs = []): array
{
    return array_merge([
        'id' => $id,
        'name' => 'Item ' . $id,
        'category_name' => $category,
        'color' => null,
        'color_accent' => null,
        'season' => 'Semua musim',
        'formality' => null,
        'style' => null,
        'fit' => null,
        'pattern' => null,
    ], $attrs);
}

echo "\n== Sudut warna diturunkan dari palet ==\n";
check('Hitam tidak punya sudut warna', style_hue('Hitam') === null);
check('Putih tidak punya sudut warna', style_hue('Putih') === null);
check('Abu-abu tidak punya sudut warna', style_hue('Abu-abu') === null);
check('Motif tidak punya sudut warna (hex null)', style_hue('Motif') === null);
check('warna di luar palet mengembalikan null', style_hue('warna karangan') === null);
$hueMerah = style_hue('Merah');
$hueBiru = style_hue('Biru');
check('Merah punya sudut warna', $hueMerah !== null && $hueMerah < 30);
check('Biru punya sudut warna di kisaran biru',
      $hueBiru !== null && $hueBiru > 190 && $hueBiru < 250, 'dapat ' . var_export($hueBiru, true));
check('jarak sudut terpendek lewat 0 derajat',
      abs(style_hue_distance(350.0, 10.0) - 20.0) < 0.001);

echo "\n== 1. Kombinasi warna netral ==\n";
$netral = [it(1, 'Atasan', ['color' => 'Putih']), it(2, 'Bawahan', ['color' => 'Hitam'])];
$aspekNetral = style_aspect_color($netral);
check('putih dengan hitam bernilai tinggi',
      $aspekNetral['score'] >= 0.9, 'dapat ' . $aspekNetral['score']);
check('coverage warna penuh', $aspekNetral['coverage'] === 1.0);

$pairNavyDenim = style_color_pair('Navy', 'Denim');
check('Navy dengan Denim terbaca analog',
      $pairNavyDenim['relation'] === 'analog', $pairNavyDenim['relation']);
check('warna yang sama terbaca monokromatik',
      style_color_pair('Hitam', 'Hitam')['relation'] === 'monokromatik');
check('monokromatik bernilai penuh', style_color_pair('Krem', 'Krem')['score'] === 1.0);

echo "\n== 2. Kombinasi warna yang kurang harmonis ==\n";
$tabrakan = [it(1, 'Atasan', ['color' => 'Merah']), it(2, 'Bawahan', ['color' => 'Hijau'])];
$aspekTabrakan = style_aspect_color($tabrakan);
check('merah dengan hijau jauh lebih rendah daripada netral',
      $aspekTabrakan['score'] < $aspekNetral['score'] - 0.2,
      'tabrakan ' . $aspekTabrakan['score'] . ' vs netral ' . $aspekNetral['score']);
check('keluarga warna yang sama tidak otomatis cocok',
      style_color_pair('Merah', 'Kuning')['score'] < 1.0);
check('satu mencolok di antara netral tetap aman',
      style_color_pair('Merah', 'Hitam')['score'] >= 0.78);
$komplementer = style_color_pair('Biru', 'Oranye');
check('biru dengan oranye terbaca komplementer',
      $komplementer['relation'] === 'komplementer', $komplementer['relation']);

echo "\n== Warna pendukung ==\n";
$terikat = [
    it(1, 'Atasan', ['color' => 'Krem']),
    it(2, 'Bawahan', ['color' => 'Coklat', 'color_accent' => 'Krem']),
];
$lepas = [
    it(1, 'Atasan', ['color' => 'Krem']),
    it(2, 'Bawahan', ['color' => 'Coklat']),
];
check('warna pendukung yang mengikat menaikkan nilai',
      style_aspect_color($terikat)['score'] > style_aspect_color($lepas)['score']);
check('warna pengikat dikenali namanya', style_accent_tie($terikat) === 'Krem');
check('tanpa pengikat mengembalikan null', style_accent_tie($lepas) === null);
check('aksen Motif tidak dihitung sebagai pengikat',
      style_accent_tie([
          it(1, 'Atasan', ['color' => 'Motif']),
          it(2, 'Bawahan', ['color' => 'Coklat', 'color_accent' => 'Motif']),
      ]) === null);

echo "\n== 3. Kombinasi style yang kompatibel ==\n";
check('Casual dengan Smart Casual cocok', style_affinity('Casual', 'Smart Casual') >= 0.8);
check('Streetwear dengan Sporty cocok', style_affinity('Streetwear', 'Sporty') >= 0.8);
check('Vintage dengan Casual cocok', style_affinity('Vintage', 'Casual') >= 0.8);
check('gaya yang sama bernilai tinggi', style_affinity('Casual', 'Casual') === STYLE_AFFINITY_SAME);
check('kedekatan gaya simetris',
      style_affinity('Formal', 'Casual') === style_affinity('Casual', 'Formal'));

$cocokGaya = [
    it(1, 'Atasan', ['style' => 'Casual']),
    it(2, 'Bawahan', ['style' => 'Smart Casual']),
];
$aspekCocok = style_aspect_style($cocokGaya);
check('campuran gaya yang akur tetap bernilai tinggi',
      $aspekCocok['score'] >= 0.8, 'dapat ' . $aspekCocok['score']);
check('tidak ada aturan semua gaya harus sama',
      $aspekCocok['score'] > style_aspect_style([
          it(1, 'Atasan', ['style' => 'Formal']),
          it(2, 'Bawahan', ['style' => 'Sporty']),
      ])['score']);

echo "\n== 4. Kombinasi style yang tidak kompatibel ==\n";
check('Formal dengan Sporty bernilai rendah', style_affinity('Formal', 'Sporty') <= 0.2);
check('Formal dengan Streetwear bernilai rendah', style_affinity('Formal', 'Streetwear') <= 0.25);
$bentrokGaya = [
    it(1, 'Atasan', ['style' => 'Formal']),
    it(2, 'Bawahan', ['style' => 'Sporty']),
];
check('gaya yang bentrok menurunkan nilai aspek',
      style_aspect_style($bentrokGaya)['score'] < 0.4);
check('alasannya menyebut pasangan yang bentrok',
      str_contains(style_aspect_style($bentrokGaya)['note'], 'kurang nyambung'),
      style_aspect_style($bentrokGaya)['note']);

$satuBentrok = [
    it(1, 'Atasan', ['style' => 'Casual']),
    it(2, 'Bawahan', ['style' => 'Casual']),
    it(3, 'Sepatu', ['style' => 'Formal']),
];
check('satu potong yang bentrok tidak tersamarkan rata-rata',
      style_aspect_style($satuBentrok)['score'] < 0.8,
      'dapat ' . style_aspect_style($satuBentrok)['score']);
check('Other bersikap netral', style_affinity('Other', 'Formal') === STYLE_AFFINITY_OTHER);

echo "\n== 5. Fit yang saling melengkapi ==\n";
$seimbang = [
    it(1, 'Atasan', ['fit' => 'Oversized']),
    it(2, 'Bawahan', ['fit' => 'Slim']),
];
$keduanyaLonggar = [
    it(1, 'Atasan', ['fit' => 'Oversized']),
    it(2, 'Bawahan', ['fit' => 'Oversized']),
];
check('oversized dengan slim seimbang',
      style_aspect_fit($seimbang)['score'] >= 0.9);
check('slim dengan relaxed juga seimbang',
      style_aspect_fit([
          it(1, 'Atasan', ['fit' => 'Slim']),
          it(2, 'Bawahan', ['fit' => 'Relaxed']),
      ])['score'] >= 0.85);
check('longgar atas bawah tidak otomatis buruk, hanya lebih rendah',
      style_aspect_fit($keduanyaLonggar)['score'] > 0.3
      && style_aspect_fit($keduanyaLonggar)['score'] < style_aspect_fit($seimbang)['score']);
check('fit sepatu tidak dibandingkan dengan fit atasan',
      style_aspect_fit([
          it(1, 'Atasan', ['fit' => 'Oversized']),
          it(2, 'Sepatu', ['fit' => 'Slim']),
      ])['score'] === null);
check('dress dihitung sebagai atasan untuk proporsi',
      style_aspect_fit([
          it(1, 'Dress', ['fit' => 'Relaxed']),
          it(2, 'Bawahan', ['fit' => 'Slim']),
      ])['score'] !== null);

echo "\n== 6. Formality yang berbeda ==\n";
check('kerapian seragam bernilai penuh',
      style_aspect_formality([
          it(1, 'Atasan', ['formality' => 2]),
          it(2, 'Bawahan', ['formality' => 2]),
      ])['score'] === 1.0);
check('selisih satu tingkat masih selaras',
      style_aspect_formality([
          it(1, 'Atasan', ['formality' => 3]),
          it(2, 'Bawahan', ['formality' => 2]),
      ])['score'] === 0.75);
check('selisih dua tingkat turun tajam',
      style_aspect_formality([
          it(1, 'Atasan', ['formality' => 3]),
          it(2, 'Bawahan', ['formality' => 1]),
      ])['score'] === 0.30);
check('memakai selisih terbesar, bukan rata-rata',
      style_aspect_formality([
          it(1, 'Atasan', ['formality' => 3]),
          it(2, 'Bawahan', ['formality' => 3]),
          it(3, 'Sepatu', ['formality' => 1]),
      ])['score'] === 0.30);

echo "\n== 7. Kombinasi pattern ==\n";
check('semua polos aman',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Plain']),
          it(2, 'Bawahan', ['pattern' => 'Plain']),
      ])['score'] === 0.90);
check('satu motif jadi titik fokus, nilainya tertinggi',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Striped']),
          it(2, 'Bawahan', ['pattern' => 'Plain']),
      ])['score'] === 1.00);
check('dua motif agak ramai',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Striped']),
          it(2, 'Bawahan', ['pattern' => 'Checked']),
      ])['score'] === 0.50);
check('dua motif ramai lebih buruk lagi',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Graphic']),
          it(2, 'Bawahan', ['pattern' => 'Printed']),
      ])['score'] === 0.35);
check('tiga motif terlalu ramai',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Striped']),
          it(2, 'Bawahan', ['pattern' => 'Checked']),
          it(3, 'Sepatu', ['pattern' => 'Graphic']),
      ])['score'] === 0.25);
check('tidak ada aturan semua motif harus sama',
      style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Striped']),
          it(2, 'Bawahan', ['pattern' => 'Plain']),
      ])['score'] > style_aspect_pattern([
          it(1, 'Atasan', ['pattern' => 'Striped']),
          it(2, 'Bawahan', ['pattern' => 'Striped']),
      ])['score']);

echo "\n== Warna Motif dibaca sebagai motif, bukan warna ==\n";
check('warna Motif dikenali sebagai penanda motif',
      style_color_is_pattern_marker('Motif') === true);
check('warna biasa bukan penanda motif',
      style_color_is_pattern_marker('Biru') === false);
check('warna Motif ikut dihitung di aspek motif',
      style_aspect_pattern([
          it(1, 'Atasan', ['color' => 'Motif']),
          it(2, 'Bawahan', ['pattern' => 'Striped']),
      ])['detail']['patterned'] === 2);
check('warna Motif tidak dinilai punya hubungan sudut warna',
      style_color_pair('Motif', 'Merah')['relation'] === 'bermotif');

// Regresi: "Motif" pernah ikut masuk ke penilaian warna dan menggeser
// nilainya, padahal ia penanda kain bermotif, bukan warna.
$motifPlusWarna = [
    it(1, 'Atasan', ['color' => 'Motif']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
    it(3, 'Sepatu', ['color' => 'Putih']),
];
$tanpaMotif = [
    it(2, 'Bawahan', ['color' => 'Hitam']),
    it(3, 'Sepatu', ['color' => 'Putih']),
];
check('Motif tidak memengaruhi nilai warna sama sekali',
      style_aspect_color($motifPlusWarna)['score'] === style_aspect_color($tanpaMotif)['score'],
      'dengan ' . style_aspect_color($motifPlusWarna)['score']
      . ' vs tanpa ' . style_aspect_color($tanpaMotif)['score']);
check('Motif tidak dihitung sebagai warna yang diketahui',
      abs(style_aspect_color($motifPlusWarna)['coverage'] - 2 / 3) < 0.001,
      'dapat ' . style_aspect_color($motifPlusWarna)['coverage']);
check('pakaian bermotif saja tidak bisa dinilai warnanya',
      style_aspect_color([
          it(1, 'Atasan', ['color' => 'Motif']),
          it(2, 'Bawahan', ['color' => 'Motif']),
      ])['score'] === null);
check('Motif tetap terbaca di aspek motif, bukan hilang begitu saja',
      style_aspect_pattern($motifPlusWarna)['detail']['patterned'] === 1);

echo "\n== Regresi: warna pendukung ikut dinilai, bukan cuma dicocokkan ==\n";
// Phase 1 menilai aksen lewat outfit_color_score(); saat penilaian warna
// pindah ke Style Engine, aksen sempat hanya dipakai untuk mendeteksi
// kecocokan persis, sehingga aksen yang bertabrakan lolos tanpa terdeteksi.
$tanpaAksen = [
    it(1, 'Atasan', ['color' => 'Hitam']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
$aksenBentrok = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Merah']),
    it(2, 'Bawahan', ['color' => 'Hitam', 'color_accent' => 'Hijau']),
];
$aksenSerasi = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Merah']),
    it(2, 'Bawahan', ['color' => 'Hitam', 'color_accent' => 'Merah']),
];

$nTanpa = style_aspect_color($tanpaAksen)['score'];
$nBentrok = style_aspect_color($aksenBentrok)['score'];
$nSerasi = style_aspect_color($aksenSerasi)['score'];

// 1. Aksen yang cocok menaikkan nilai secara proporsional.
check('aksen yang serasi bernilai lebih tinggi daripada yang bertabrakan',
      $nSerasi > $nBentrok, sprintf('serasi %.4f vs bentrok %.4f', $nSerasi, $nBentrok));

// 2. Aksen yang bertabrakan menurunkan nilai.
check('aksen yang bertabrakan menurunkan nilai dibanding tanpa aksen',
      $nBentrok < $nTanpa, sprintf('bentrok %.4f vs tanpa %.4f', $nBentrok, $nTanpa));
check('penurunannya wajar, bukan terjun bebas',
      $nBentrok > 0.8, sprintf('dapat %.4f', $nBentrok));

// Warna utama tetap lebih menentukan daripada aksen.
$utamaBentrok = [
    it(1, 'Atasan', ['color' => 'Merah']),
    it(2, 'Bawahan', ['color' => 'Hijau']),
];
check('tabrakan warna utama lebih berat daripada tabrakan aksen',
      style_aspect_color($utamaBentrok)['score'] < $nBentrok,
      sprintf('utama %.4f vs aksen %.4f', style_aspect_color($utamaBentrok)['score'], $nBentrok));
check('bobot aksen lebih kecil daripada warna utama', STYLE_ACCENT_WEIGHT < 1.0);

// 3. Aksen yang sama dengan warna utama pakaian lain tetap terdeteksi.
$pengikat = [
    it(1, 'Atasan', ['color' => 'Krem']),
    it(2, 'Bawahan', ['color' => 'Coklat', 'color_accent' => 'Krem']),
];
check('aksen yang mengikat ke warna utama pakaian lain tetap terdeteksi',
      style_aspect_color($pengikat)['detail']['tie'] === 'Krem');
check('pengikat disebut di catatannya',
      str_contains(style_aspect_color($pengikat)['note'], 'krem'));

// 8. Bonus pengikat tidak berlebihan: diberikan sekali saja.
check('bonus pengikat kecil dan hanya sekali', STYLE_ACCENT_TIE_BONUS <= 0.1);
$duaPengikat = [
    it(1, 'Atasan', ['color' => 'Krem']),
    it(2, 'Bawahan', ['color' => 'Coklat', 'color_accent' => 'Krem']),
    it(3, 'Sepatu', ['color' => 'Navy', 'color_accent' => 'Krem']),
];
check('dua pengikat tidak menumpuk jadi bonus ganda',
      style_aspect_color($duaPengikat)['score'] <= 1.0);

// 4. Aksen NULL tidak menurunkan nilai.
check('aksen NULL tidak menurunkan nilai',
      style_aspect_color($tanpaAksen)['score'] >= $nSerasi);
check('aksen NULL tidak mengurangi coverage',
      style_aspect_color($tanpaAksen)['coverage'] === 1.0);
$satuAksen = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Krem']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
check('satu pakaian beraksen dan satu tanpa aksen tetap bisa dinilai',
      style_aspect_color($satuAksen)['score'] !== null);

// 5. Aksen yang sama dengan warna utama pakaian itu sendiri tidak dihitung dua kali.
$aksenSamaSendiri = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Hitam']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
check('aksen yang sama dengan warna sendiri tidak dihitung dua kali',
      style_aspect_color($aksenSamaSendiri)['score'] === $nTanpa,
      sprintf('%.4f vs %.4f', style_aspect_color($aksenSamaSendiri)['score'], $nTanpa));
check('warna satu pakaian didaftar tanpa duplikat',
      count(style_item_colors(['color' => 'Hitam', 'color_accent' => 'Hitam'])) === 1);
check('warna utama dan aksen yang berbeda didaftar keduanya',
      count(style_item_colors(['color' => 'Hitam', 'color_accent' => 'Merah'])) === 2);
check('warna utama diberi bobot penuh',
      style_item_colors(['color' => 'Hitam'])[0]['weight'] === 1.0);
check('aksen diberi bobot pendukung',
      style_item_colors(['color' => 'Hitam', 'color_accent' => 'Merah'])[1]['weight']
      === STYLE_ACCENT_WEIGHT);

// 6. Marker Motif tidak memengaruhi Color Score, termasuk sebagai aksen.
$aksenMotif = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Motif']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
check('aksen Motif tidak memengaruhi nilai warna',
      style_aspect_color($aksenMotif)['score'] === $nTanpa);
check('aksen Motif tidak masuk daftar warna',
      count(style_item_colors(['color' => 'Hitam', 'color_accent' => 'Motif'])) === 1);
check('warna utama Motif dengan aksen sungguhan tetap memakai aksennya',
      count(style_item_colors(['color' => 'Motif', 'color_accent' => 'Navy'])) === 1
      && style_item_colors(['color' => 'Motif', 'color_accent' => 'Navy'])[0]['color'] === 'Navy');

// 7. Duplikasi warna tidak menggeser hasil secara tidak masuk akal.
$tigaSamaTanpaAksen = [
    it(1, 'Atasan', ['color' => 'Hitam']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
    it(3, 'Sepatu', ['color' => 'Hitam']),
];
check('tiga pakaian sewarna tetap bernilai penuh',
      style_aspect_color($tigaSamaTanpaAksen)['score'] === 1.0);
$tigaSamaBeraksenSama = [
    it(1, 'Atasan', ['color' => 'Hitam', 'color_accent' => 'Putih']),
    it(2, 'Bawahan', ['color' => 'Hitam', 'color_accent' => 'Putih']),
    it(3, 'Sepatu', ['color' => 'Hitam', 'color_accent' => 'Putih']),
];
check('menambah pakaian sewarna tidak membuat nilai melonjak aneh',
      abs(style_aspect_color($tigaSamaBeraksenSama)['score']
          - style_aspect_color([$tigaSamaBeraksenSama[0], $tigaSamaBeraksenSama[1]])['score'])
      < 0.05);
check('nilai warna tidak pernah melebihi satu',
      style_aspect_color($tigaSamaBeraksenSama)['score'] <= 1.0);
check('nilai warna tidak pernah negatif',
      style_aspect_color([
          it(1, 'Atasan', ['color' => 'Merah', 'color_accent' => 'Hijau']),
          it(2, 'Bawahan', ['color' => 'Hijau', 'color_accent' => 'Merah']),
      ])['score'] >= 0.0);

echo "\n== 8. Atribut NULL tidak pernah jadi penalti ==\n";
$kosong = [it(1, 'Atasan'), it(2, 'Bawahan')];
check('gaya kosong mengembalikan null, bukan nol',
      style_aspect_style($kosong)['score'] === null);
check('kerapian kosong mengembalikan null, bukan nol',
      style_aspect_formality($kosong)['score'] === null);
check('motif kosong mengembalikan null, bukan nol',
      style_aspect_pattern($kosong)['score'] === null);
check('potongan kosong mengembalikan null, bukan nol',
      style_aspect_fit($kosong)['score'] === null);

$semuaKosong = style_score($kosong);
check('tanpa atribut sama sekali, skor netral bukan nol',
      $semuaKosong['score'] === 0.5, 'dapat ' . $semuaKosong['score']);
check('tanpa atribut ditandai belum diketahui', $semuaKosong['known'] === false);
check('tanpa atribut confidence nol', $semuaKosong['confidence'] === 0.0);

$berwarna = [
    it(1, 'Atasan', ['color' => 'Putih']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
$berwarnaLengkap = [
    it(1, 'Atasan', ['color' => 'Putih', 'style' => 'Casual', 'formality' => 2,
                     'fit' => 'Regular', 'pattern' => 'Plain']),
    it(2, 'Bawahan', ['color' => 'Hitam', 'style' => 'Casual', 'formality' => 2,
                      'fit' => 'Slim', 'pattern' => 'Plain']),
];
$hanyaWarna = style_score($berwarna);
$lengkap = style_score($berwarnaLengkap);
check('atribut kosong tidak menurunkan skor di bawah yang terisi baik',
      $hanyaWarna['score'] >= 0.85, 'dapat ' . $hanyaWarna['score']);
check('confidence naik saat atribut makin lengkap',
      $lengkap['confidence'] > $hanyaWarna['confidence'],
      $lengkap['confidence'] . ' vs ' . $hanyaWarna['confidence']);
check('confidence penuh saat semua atribut terisi',
      abs($lengkap['confidence'] - 1.0) < 0.001, 'dapat ' . $lengkap['confidence']);
check('bobot aspek yang hilang dibagikan, bukan dihitung nol',
      $hanyaWarna['score'] > 0.5);

$sebagian = [
    it(1, 'Atasan', ['color' => 'Putih', 'style' => 'Casual']),
    it(2, 'Bawahan', ['color' => 'Hitam']),
];
check('coverage sebagian terbaca di antara nol dan penuh',
      style_score($sebagian)['confidence'] > 0.0
      && style_score($sebagian)['confidence'] < 1.0);

echo "\n== Tiga keadaan bisa dibedakan ==\n";
$cocok = style_score($berwarnaLengkap);
$tidakCocok = style_score([
    it(1, 'Atasan', ['color' => 'Merah', 'style' => 'Formal', 'formality' => 3,
                     'fit' => 'Slim', 'pattern' => 'Graphic']),
    it(2, 'Bawahan', ['color' => 'Hijau', 'style' => 'Sporty', 'formality' => 1,
                      'fit' => 'Relaxed', 'pattern' => 'Printed']),
]);
check('cocok bernilai tinggi dan diketahui',
      $cocok['score'] > 0.85 && $cocok['known'] === true);
check('tidak cocok bernilai rendah dan diketahui',
      $tidakCocok['score'] < 0.5 && $tidakCocok['known'] === true,
      'dapat ' . $tidakCocok['score']);
check('belum diketahui dibedakan dari tidak cocok',
      $semuaKosong['known'] === false && $tidakCocok['known'] === true);
check('skor selalu di dalam rentang 0 sampai 1',
      $cocok['score'] <= 1.0 && $tidakCocok['score'] >= 0.0);

echo "\n== Rincian untuk UI ==\n";
$rincian = style_breakdown($berwarnaLengkap);
check('rincian berisi lima aspek', count($rincian) === 5, 'dapat ' . count($rincian));
check('tiap baris punya label dan catatan',
      array_reduce($rincian, fn($c, $r) => $c && $r['label'] !== '' && $r['note'] !== '', true));
check('aspek lengkap tidak ditandai terbatas',
      array_reduce($rincian, fn($c, $r) => $c && $r['limited'] === false, true));

$rincianKosong = style_breakdown($kosong);
check('aspek tanpa data ditandai informasi terbatas',
      array_reduce($rincianKosong, fn($c, $r) => $c && $r['limited'] === true, true));
check('aspek tanpa data tidak mengarang catatan angka',
      array_reduce($rincianKosong, fn($c, $r) => $c && $r['score'] === null, true));

echo "\n== Ketahanan ==\n";
check('set kosong tidak error', is_array(style_score([])));
check('satu pakaian saja tidak error', style_score([it(1, 'Atasan')])['score'] === 0.5);
check('warna di luar palet tidak error',
      is_float(style_score([
          it(1, 'Atasan', ['color' => 'warna karangan']),
          it(2, 'Bawahan', ['color' => 'Hitam']),
      ])['score']));
check('semua bobot aspek berjumlah satu',
      abs(array_sum(STYLE_WEIGHTS) - 1.0) < 0.0001);

echo "\n";
echo str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
