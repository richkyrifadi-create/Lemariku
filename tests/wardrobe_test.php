<?php
declare(strict_types=1);

/**
 * Pengujian Wardrobe Intelligence (Phase 1).
 *
 * Jalankan dari folder proyek:  php tests/wardrobe_test.php
 *
 * Memakai SQLite sementara di memori, bukan MySQL, supaya bisa dijalankan
 * tanpa menyalakan server apa pun. Yang diuji adalah validasi atribut dan
 * repository, yaitu bagian yang menentukan apakah data tersimpan benar dan
 * apakah pakaian milik pengguna lain tetap tidak bisa disentuh.
 */

require __DIR__ . '/../src/wardrobe_repository.php';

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

/** Basis data sementara dengan skema yang sama seperti setelah migrasi 005. */
function fresh_db(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT,
                email TEXT UNIQUE, password_hash TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE)');
    $pdo->exec('INSERT INTO categories (name) VALUES ("Atasan"),("Bawahan"),("Dress"),
                ("Outerwear"),("Sepatu"),("Aksesoris")');
    $pdo->exec('CREATE TABLE items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                category_id INTEGER NOT NULL REFERENCES categories(id),
                name TEXT NOT NULL, brand TEXT, color TEXT, color_accent TEXT,
                season TEXT NOT NULL DEFAULT "Semua musim",
                formality INTEGER NULL, style TEXT NULL, fit TEXT NULL, pattern TEXT NULL,
                price REAL, purchased_at TEXT, image TEXT,
                is_laundry INTEGER NOT NULL DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE wear_logs (id INTEGER PRIMARY KEY AUTOINCREMENT,
                item_id INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
                worn_on TEXT NOT NULL, UNIQUE(item_id, worn_on))');
    $pdo->exec('INSERT INTO users (name,email,password_hash) VALUES ("Richky","r@t.id","x"),("Lain","l@t.id","x")');
    return $pdo;
}

/** Data pakaian minimal, atribut dibiarkan kosong. */
function base_data(string $name, int $categoryId = 1): array
{
    return ['name' => $name, 'brand' => null, 'color' => 'Hitam', 'color_accent' => null,
            'season' => 'Semua musim', 'formality' => null, 'style' => null,
            'fit' => null, 'pattern' => null, 'category_id' => $categoryId, 'image' => null];
}

echo "\n== 1. Validasi atribut: nilai yang sah ==\n";
check('formality "2" jadi angka 2', attr_formality('2') === 2);
check('formality "1" jadi angka 1', attr_formality('1') === 1);
check('formality "3" jadi angka 3', attr_formality('3') === 3);
check('formality kosong jadi null', attr_formality('') === null);
check('formality null jadi null', attr_formality(null) === null);
check('gaya dikembalikan dalam ejaan resmi', attr_pick('smart casual', ITEM_STYLES, 'gaya') === 'Smart Casual');
check('potongan cocok walau huruf besar', attr_pick('OVERSIZED', ITEM_FITS, 'potongan') === 'Oversized');
check('motif kosong jadi null', attr_pick('', ITEM_PATTERNS, 'motif') === null);
check('seluruh gaya dari daftar lolos',
      array_reduce(ITEM_STYLES, fn($c, $o) => $c && attr_pick($o, ITEM_STYLES, 'gaya') === $o, true));

echo "\n== 2. Validasi atribut: nilai yang tidak sah ditolak ==\n";
function tolak(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}
check('formality 0 ditolak', tolak(fn() => attr_formality('0')));
check('formality 4 ditolak', tolak(fn() => attr_formality('4')));
check('formality bukan angka ditolak', tolak(fn() => attr_formality('Neat')));
check('formality negatif ditolak', tolak(fn() => attr_formality('-1')));
check('gaya karangan ditolak', tolak(fn() => attr_pick('Gaya Karangan', ITEM_STYLES, 'gaya')));
check('potongan karangan ditolak', tolak(fn() => attr_pick('Sempit', ITEM_FITS, 'potongan')));
check('penyisipan skrip sebagai motif ditolak',
      tolak(fn() => attr_pick('<script>alert(1)</script>', ITEM_PATTERNS, 'motif')));

echo "\n== 3. Pakaian baru dengan atribut lengkap ==\n";
$pdo = fresh_db();
$lengkap = base_data('Kemeja flanel') + [];
$lengkap['formality'] = 3;
$lengkap['style'] = 'Smart Casual';
$lengkap['fit'] = 'Regular';
$lengkap['pattern'] = 'Checked';
$idLengkap = wardrobe_create($pdo, 1, $lengkap);
$row = wardrobe_find($pdo, 1, $idLengkap);
check('tersimpan dan terbaca kembali', $row !== null);
check('formality tersimpan 3', (int) $row['formality'] === 3);
check('style tersimpan Smart Casual', $row['style'] === 'Smart Casual');
check('fit tersimpan Regular', $row['fit'] === 'Regular');
check('pattern tersimpan Checked', $row['pattern'] === 'Checked');

echo "\n== 4. Pakaian baru tanpa atribut tambahan ==\n";
$idPolos = wardrobe_create($pdo, 1, base_data('Kaos polos'));
$polos = wardrobe_find($pdo, 1, $idPolos);
check('formality tersimpan NULL, bukan 0', $polos['formality'] === null,
      'nilainya ' . var_export($polos['formality'], true));
check('style NULL', $polos['style'] === null);
check('fit NULL', $polos['fit'] === null);
check('pattern NULL', $polos['pattern'] === null);
check('nama dan warna tetap tersimpan', $polos['name'] === 'Kaos polos' && $polos['color'] === 'Hitam');

echo "\n== 5. Pakaian lama dengan atribut NULL ==\n";
// Meniru baris yang dibuat sebelum migrasi 005: kolom atribut tidak disebut sama sekali.
$pdo->exec('INSERT INTO items (user_id, category_id, name, color) VALUES (1, 2, "Celana lama", "Coklat")');
$lama = wardrobe_find($pdo, 1, (int) $pdo->lastInsertId());
check('pakaian lama terbaca', $lama !== null);
check('atributnya NULL semua',
      $lama['formality'] === null && $lama['style'] === null
      && $lama['fit'] === null && $lama['pattern'] === null);
check('attr_is_set menandainya belum ditentukan', attr_is_set($lama['formality']) === false);
check('label tampilnya "Belum ditentukan"', attr_formality_label(null) === ATTR_UNSET_LABEL);
check('nilai anggapan hanya saat membaca', item_formality_value(null) === ITEM_FORMALITY_FALLBACK);
check('nilai asli tidak ditimpa anggapan', item_formality_value(3) === 3);
check('pakaian lama tetap muncul di daftar lemari',
      count(array_filter(wardrobe_list($pdo, 1), fn($i) => $i['name'] === 'Celana lama')) === 1);

echo "\n== 6. Edit atribut pakaian ==\n";
$ubah = base_data('Kaos polos');
$ubah['formality'] = 1;
$ubah['style'] = 'Casual';
check('ubah mengembalikan true', wardrobe_update($pdo, 1, $idPolos, $ubah) === true);
$sesudah = wardrobe_find($pdo, 1, $idPolos);
check('formality jadi 1', (int) $sesudah['formality'] === 1);
check('style jadi Casual', $sesudah['style'] === 'Casual');
check('fit tetap NULL karena tidak diisi', $sesudah['fit'] === null);

$kosongkan = base_data('Kaos polos');
wardrobe_update($pdo, 1, $idPolos, $kosongkan);
$dikosongkan = wardrobe_find($pdo, 1, $idPolos);
check('atribut bisa dikosongkan kembali ke NULL',
      $dikosongkan['formality'] === null && $dikosongkan['style'] === null);

echo "\n== 7. Pengguna lain tidak bisa menyentuh ==\n";
check('pengguna 2 tidak menemukan pakaian pengguna 1', wardrobe_find($pdo, 2, $idLengkap) === null);
$curi = base_data('DIBAJAK');
$curi['formality'] = 1;
check('pengguna 2 gagal mengubahnya', wardrobe_update($pdo, 2, $idLengkap, $curi) === false);
$utuh = wardrobe_find($pdo, 1, $idLengkap);
check('datanya tetap utuh', $utuh['name'] === 'Kemeja flanel' && (int) $utuh['formality'] === 3);
check('lemari pengguna 2 kosong', wardrobe_list($pdo, 2) === []);

echo "\n== 8. Fitur lama tetap berjalan ==\n";
$semua = wardrobe_list($pdo, 1);
check('daftar berisi 3 pakaian', count($semua) === 3, 'dapat ' . count($semua));
check('kolom lama ikut terbaca',
      array_key_exists('category_name', $semua[0]) && array_key_exists('wear_count', $semua[0])
      && array_key_exists('last_worn', $semua[0]) && array_key_exists('price', $semua[0]));
check('filter kategori masih bekerja',
      count(wardrobe_list($pdo, 1, ['category_id' => 2])) === 1);
check('pencarian masih bekerja',
      count(wardrobe_list($pdo, 1, ['q' => 'flanel'])) === 1);
check('tanda persen tidak lagi mencocokkan semuanya',
      count(wardrobe_list($pdo, 1, ['q' => '%'])) === 0,
      'masih ' . count(wardrobe_list($pdo, 1, ['q' => '%'])) . ' baris');

$pdo->exec('INSERT INTO wear_logs (item_id, worn_on) VALUES (' . $idLengkap . ', date("now"))');
$dipakai = array_values(array_filter(wardrobe_list($pdo, 1), fn($i) => (int) $i['id'] === $idLengkap));
check('hitungan pemakaian ikut terbaca', (int) $dipakai[0]['wear_count'] === 1);
check('kombinasi terbaru terbaca',
      count(wardrobe_recent_combos($pdo, 1, date('Y-m-d', strtotime('-14 days')))) === 1);

echo "\n== 9. Mesin rekomendasi memproses pakaian beratribut NULL ==\n";
require_once __DIR__ . '/../src/outfit_engine.php';
$hariIni = date('Y-m-d');
$lemariNull = [
    ['id' => 1, 'name' => 'Atasan lama', 'category_name' => 'Atasan', 'color' => 'Hitam',
     'color_accent' => null, 'season' => 'Semua musim', 'is_laundry' => 0, 'last_worn' => null,
     'image' => null, 'formality' => null, 'style' => null, 'fit' => null, 'pattern' => null],
    ['id' => 2, 'name' => 'Bawahan lama', 'category_name' => 'Bawahan', 'color' => 'Krem',
     'color_accent' => null, 'season' => 'Semua musim', 'is_laundry' => 0, 'last_worn' => null,
     'image' => null, 'formality' => null, 'style' => null, 'fit' => null, 'pattern' => null],
];
$hasilNull = suggest_outfits($lemariNull, ['today' => $hariIni], 3);
check('outfit tetap tersusun walau atributnya NULL', count($hasilNull) >= 1);
check('alasannya tetap muncul', $hasilNull !== [] && $hasilNull[0]['reasons'] !== []);

$campuran = $lemariNull;
$campuran[0]['formality'] = 3;
$campuran[0]['style'] = 'Formal';
check('campuran NULL dan terisi tidak membuat error',
      count(suggest_outfits($campuran, ['today' => $hariIni], 3)) >= 1);

echo "\n";
echo str_repeat('-', 46) . "\n";
echo sprintf("  %d lolos, %d gagal\n", $passed, $failed);
echo str_repeat('-', 46) . "\n";

exit($failed === 0 ? 0 : 1);
