<?php
declare(strict_types=1);

/**
 * Style Engine — menilai kualitas sebuah kombinasi pakaian (Phase 2).
 *
 * Menjawab satu pertanyaan: kalau pakaian-pakaian ini dipakai bersamaan,
 * apakah hasilnya terlihat nyambung? Sama sekali tidak peduli kapan terakhir
 * dipakai; itu urusan Rotation Engine.
 *
 * Seluruh fungsi di sini murni: tidak menyentuh basis data, sesi, maupun
 * $_POST. Data masuk lewat argumen, hasil keluar lewat nilai kembalian.
 *
 * ATURAN POKOK — NULL BUKAN PENALTI.
 * Phase 1 sengaja membedakan "belum ditentukan" dari "biasa saja". Janji itu
 * dipegang di sini. Atribut yang kosong tidak membuat nilai turun; aspek yang
 * datanya tidak ada dikeluarkan dari perhitungan, dan bobotnya dibagikan ke
 * aspek lain. Setiap aspek melaporkan coverage, yaitu seberapa banyak data
 * yang benar-benar tersedia untuk menilainya, sehingga pemanggil bisa
 * membedakan tiga hal yang sangat berbeda: cocok, tidak cocok, dan belum
 * diketahui.
 */

require_once __DIR__ . '/attributes.php';
require_once __DIR__ . '/colors.php';

/**
 * Bobot antar-aspek di dalam Style Score. Semua angka berkumpul di sini,
 * tidak tersebar ke berkas lain, supaya gampang digeser kalau hasilnya
 * terasa meleset.
 *
 * Warna diberi bobot terbesar karena warna selalu terisi: dipilih dari palet,
 * bukan diketik, dan pakaian lama pun punya. Aspek yang datanya bisa kosong
 * diberi bobot lebih kecil.
 */
const STYLE_WEIGHTS = [
    'color'     => 0.30,
    'style'     => 0.22,
    'formality' => 0.20,
    'pattern'   => 0.16,
    'fit'       => 0.12,
];

/**
 * Kejenuhan minimum sebelum sebuah warna dianggap punya sudut warna.
 * Di bawah ini warnanya terbaca sebagai hitam, putih, atau abu-abu, yang
 * memang aman dipadukan dengan apa pun.
 */
const STYLE_MIN_SATURATION = 0.10;

/**
 * Bobot warna pendukung terhadap warna utama di dalam aspek warna.
 *
 * Di bawah 0,5 karena warna utama memang yang paling terlihat: aksen pada
 * kerah, saku, atau garis tepi memengaruhi kesan, tetapi tidak sebesar warna
 * badan pakaian. Pasangan aksen dengan aksen otomatis jadi 0,45 x 0,45 =
 * 0,2025, yaitu pengaruh paling kecil, yang memang sesuai: dua detail kecil
 * yang bertabrakan jarang merusak keseluruhan.
 */
const STYLE_ACCENT_WEIGHT = 0.45;

/**
 * Tambahan nilai saat aksen sebuah pakaian sama persis dengan warna utama
 * pakaian lain. Kecil, dan hanya sekali, karena pasangan itu sudah bernilai
 * penuh di rata-rata berbobot.
 */
const STYLE_ACCENT_TIE_BONUS = 0.06;

/** Batas selisih sudut warna (derajat) yang masih dianggap analog. */
const STYLE_HUE_ANALOGOUS = 40.0;

/** Rentang selisih sudut warna yang dianggap komplementer. */
const STYLE_HUE_COMPLEMENT_MIN = 140.0;
const STYLE_HUE_COMPLEMENT_MAX = 220.0;

/**
 * Motif ramai yang menuntut perhatian. Dua sekaligus dalam satu outfit
 * saling berebut, berbeda dengan garis atau kotak yang lebih kalem.
 */
const STYLE_LOUD_PATTERNS = ['Graphic', 'Printed'];

/**
 * Kedekatan antar gaya, 0 sampai 1.
 *
 * Ini penilaian, bukan kebenaran. Sengaja ditulis terbuka sebagai satu
 * konstanta supaya gampang diubah kalau tidak sesuai selera pemakainya.
 * Pasangan yang tidak terdaftar memakai STYLE_AFFINITY_DEFAULT.
 *
 * Tidak ada aturan "semua harus bergaya sama". Gaya yang sama memang aman
 * (0,95), tapi beberapa campuran hampir setara, misalnya Casual dengan
 * Smart Casual (0,85).
 */
const STYLE_AFFINITY = [
    'Casual|Smart Casual'     => 0.85,
    'Casual|Streetwear'       => 0.80,
    'Casual|Vintage'          => 0.80,
    'Casual|Minimalist'       => 0.75,
    'Casual|Sporty'           => 0.70,
    'Casual|Formal'           => 0.35,

    'Minimalist|Smart Casual' => 0.85,
    'Formal|Smart Casual'     => 0.80,
    'Smart Casual|Vintage'    => 0.65,
    'Smart Casual|Streetwear' => 0.55,
    'Smart Casual|Sporty'     => 0.35,

    'Sporty|Streetwear'       => 0.80,
    'Streetwear|Vintage'      => 0.65,
    'Minimalist|Streetwear'   => 0.55,
    'Formal|Streetwear'       => 0.20,

    'Formal|Minimalist'       => 0.70,
    'Minimalist|Vintage'      => 0.50,
    'Minimalist|Sporty'       => 0.50,

    'Formal|Vintage'          => 0.50,
    'Sporty|Vintage'          => 0.40,
    'Formal|Sporty'           => 0.15,
];

/** Nilai untuk gaya yang sama persis. Tinggi, tapi bukan 1,0: bergaya sama
 *  dari atas ke bawah itu aman, belum tentu yang terbaik. */
const STYLE_AFFINITY_SAME = 0.95;

/** "Other" berarti gaya yang tidak terwakili daftar, jadi tidak bisa dinilai
 *  cocok maupun tidak. Nilainya netral, tidak menghukum dan tidak memuji. */
const STYLE_AFFINITY_OTHER = 0.60;

/** Pasangan gaya yang belum terdaftar. */
const STYLE_AFFINITY_DEFAULT = 0.55;

/**
 * Keseimbangan potongan atasan dan bawahan.
 *
 * Kuncinya "atasan|bawahan", berurutan, karena proporsinya tidak simetris:
 * atasan oversized dengan bawahan slim berbeda rasanya dari kebalikannya.
 */
const STYLE_FIT_BALANCE = [
    'Oversized|Slim'     => 0.95,
    'Oversized|Regular'  => 0.90,
    'Oversized|Relaxed'  => 0.60,
    'Oversized|Oversized' => 0.45,

    'Slim|Relaxed'       => 0.90,
    'Slim|Oversized'     => 0.85,
    'Slim|Regular'       => 0.85,
    'Slim|Slim'          => 0.70,

    'Regular|Regular'    => 0.85,
    'Regular|Relaxed'    => 0.85,
    'Regular|Slim'       => 0.85,
    'Regular|Oversized'  => 0.80,

    'Relaxed|Slim'       => 0.90,
    'Relaxed|Regular'    => 0.85,
    'Relaxed|Relaxed'    => 0.65,
    'Relaxed|Oversized'  => 0.60,
];

/**
 * Sudut warna (0..360) sebuah warna palet, diturunkan dari hex yang sudah
 * tersimpan di COLOR_PALETTE.
 *
 * Tidak ada sistem warna baru yang dibuat di sini. Nama warna, keluarga
 * warna, dan hex tetap milik src/colors.php; berkas ini hanya menghitung
 * sudutnya supaya hubungan monokromatik, analog, dan komplementer bisa
 * dinilai. Warna yang hex-nya null, yaitu "Motif", mengembalikan null.
 */
function style_hue(?string $colorName): ?float
{
    $canonical = color_canonical($colorName);
    if ($canonical === null) {
        return null;
    }
    $hex = COLOR_PALETTE[$canonical]['hex'] ?? null;
    if ($hex === null) {
        return null;
    }

    $r = hexdec(substr($hex, 1, 2)) / 255;
    $g = hexdec(substr($hex, 3, 2)) / 255;
    $b = hexdec(substr($hex, 5, 2)) / 255;

    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $delta = $max - $min;

    // Warna dengan kejenuhan sangat rendah dianggap tidak punya sudut warna.
    // Bukan sekadar hitam dan abu-abu murni: "Putih" di palet ini sebenarnya
    // #F7F5F1 yang sedikit hangat, dan memperlakukannya sebagai warna hangat
    // akan membuat putih terbaca bertabrakan dengan biru.
    if ($max < 0.0001 || $delta / $max < STYLE_MIN_SATURATION) {
        return null;
    }

    if ($max === $r) {
        $hue = 60 * fmod(($g - $b) / $delta, 6);
    } elseif ($max === $g) {
        $hue = 60 * ((($b - $r) / $delta) + 2);
    } else {
        $hue = 60 * ((($r - $g) / $delta) + 4);
    }

    return $hue < 0 ? $hue + 360 : $hue;
}

/** Selisih sudut warna terpendek, 0 sampai 180. */
function style_hue_distance(float $a, float $b): float
{
    $diff = abs($a - $b);
    return $diff > 180 ? 360 - $diff : $diff;
}

/**
 * Apakah nilai warna ini sebenarnya penanda motif, bukan warna.
 *
 * "Motif" adalah nilai palet lama dari masa sebelum kolom pattern ada.
 * Datanya tidak dihapus dan tidak diubah massal; nilai itu tetap sah
 * tersimpan. Yang dilakukan di sini hanya membacanya dengan benar: sebagai
 * sinyal bahwa pakaiannya bermotif, bukan sebagai warna yang punya sudut.
 */
function style_color_is_pattern_marker(?string $raw): bool
{
    return color_canonical($raw) === 'Motif';
}

/**
 * Hubungan antara dua warna.
 *
 * @return array{relation: string, score: float}
 */
function style_color_pair(?string $a, ?string $b): array
{
    $ca = color_canonical($a);
    $cb = color_canonical($b);

    if ($ca === null || $cb === null) {
        return ['relation' => 'tidak diketahui', 'score' => 0.0];
    }

    if ($ca === $cb) {
        return ['relation' => 'monokromatik', 'score' => 1.0];
    }

    $fa = COLOR_PALETTE[$ca]['family'];
    $fb = COLOR_PALETTE[$cb]['family'];

    // "Motif" sebagai warna tidak punya sudut, jadi tidak bisa dinilai
    // selaras atau bertabrakan. Dampaknya dihitung di aspek motif.
    if ($fa === 'motif' || $fb === 'motif') {
        return ['relation' => 'bermotif', 'score' => 0.7];
    }

    $ha = style_hue($ca);
    $hb = style_hue($cb);

    // Hitam, putih, dan abu-abu tidak punya sudut warna: aman dengan apa pun.
    if ($ha === null || $hb === null) {
        return ['relation' => 'netral', 'score' => 0.95];
    }

    $distance = style_hue_distance($ha, $hb);

    if ($distance <= STYLE_HUE_ANALOGOUS) {
        // Dua warna netral yang berdekatan sudutnya, misalnya Navy dan Denim,
        // termasuk paling aman. Yang mencolok sedikit di bawahnya.
        $bothNeutral = $fa === 'netral' && $fb === 'netral';
        return ['relation' => 'analog', 'score' => $bothNeutral ? 0.95 : 0.85];
    }

    if ($distance >= STYLE_HUE_COMPLEMENT_MIN && $distance <= STYLE_HUE_COMPLEMENT_MAX) {
        return ['relation' => 'komplementer', 'score' => 0.80];
    }

    // Satu warna mencolok di antara netral tetap aman; dua-duanya mencolok
    // dengan sudut berjauhan itulah yang bertabrakan.
    if ($fa === 'netral' || $fb === 'netral') {
        return ['relation' => 'netral menyeimbangkan', 'score' => 0.78];
    }

    return ['relation' => 'bertabrakan', 'score' => 0.40];
}

/**
 * Warna yang dibawa satu pakaian, beserta bobot perannya.
 *
 * Warna utama berbobot penuh, warna pendukung lebih kecil. Aksen yang sama
 * dengan warna utama pakaian itu sendiri dibuang, supaya satu warna pada
 * satu potong tidak terhitung dua kali.
 *
 * "Motif" tidak pernah ikut: itu penanda kain bermotif dari palet lama,
 * bukan warna. Pengaruhnya dihitung di aspek motif.
 *
 * @return array<int, array{color: string, weight: float, role: string}>
 */
function style_item_colors(array $item): array
{
    $slots = [];

    $primary = color_canonical($item['color'] ?? null);
    if ($primary !== null && $primary !== 'Motif') {
        $slots[] = ['color' => $primary, 'weight' => 1.0, 'role' => 'utama'];
    }

    $accent = color_canonical($item['color_accent'] ?? null);
    if ($accent !== null && $accent !== 'Motif' && $accent !== $primary) {
        $slots[] = ['color' => $accent, 'weight' => STYLE_ACCENT_WEIGHT, 'role' => 'pendukung'];
    }

    return $slots;
}

/**
 * Aspek warna untuk satu set pakaian.
 *
 * Setiap pakaian menyumbang warna utamanya dengan bobot penuh dan warna
 * pendukungnya dengan bobot STYLE_ACCENT_WEIGHT. Semua warna dari pakaian
 * yang berbeda dinilai berpasangan, dan bobot tiap pasangan adalah
 * perkalian bobot kedua warnanya:
 *
 *     utama  x utama      = 1,00
 *     utama  x pendukung  = 0,45
 *     pendukung x pendukung = 0,2025
 *
 * Nilainya rata-rata berbobot dari seluruh pasangan itu. Jadi warna utama
 * tetap paling menentukan, tetapi aksen yang bertabrakan ikut menurunkan
 * nilai — persis yang dulu ditangkap Phase 1 lewat outfit_color_score()
 * dan sempat hilang saat penilaian warna dipindah ke sini.
 *
 * Pasangan di dalam satu pakaian tidak dihitung: warna utama dan aksen pada
 * potong yang sama adalah desain kainnya, bukan padanan yang kita susun.
 *
 * @return array{score: ?float, coverage: float, note: string, detail: array}
 */
function style_aspect_color(array $items): array
{
    $perItem = [];
    $known = 0;
    foreach ($items as $item) {
        $slots = style_item_colors($item);
        if ($slots) {
            $known++;
            $perItem[] = $slots;
        }
    }

    $total = count($items);
    $coverage = $total > 0 ? (float) $known / $total : 0.0;

    // Perlu warna dari minimal dua pakaian yang berbeda untuk bisa menilai
    // padanan. Satu pakaian berwarna lengkap pun belum bisa dibandingkan.
    if (count($perItem) < 2) {
        return [
            'score' => null,
            'coverage' => $coverage,
            'note' => 'Warna belum cukup untuk dinilai',
            'detail' => [],
        ];
    }

    $sum = 0.0;
    $weightTotal = 0.0;
    $relations = [];

    for ($i = 0; $i < count($perItem); $i++) {
        for ($j = $i + 1; $j < count($perItem); $j++) {
            foreach ($perItem[$i] as $a) {
                foreach ($perItem[$j] as $b) {
                    $pair = style_color_pair($a['color'], $b['color']);
                    $weight = $a['weight'] * $b['weight'];

                    $sum += $pair['score'] * $weight;
                    $weightTotal += $weight;

                    // Hubungan dominan dihitung dari pasangan warna utama
                    // saja, supaya ringkasannya menyebut yang paling terlihat.
                    if ($a['role'] === 'utama' && $b['role'] === 'utama') {
                        $relations[$pair['relation']] = ($relations[$pair['relation']] ?? 0) + 1;
                    }
                }
            }
        }
    }

    $score = $weightTotal > 0.0 ? $sum / $weightTotal : 0.0;

    // Warna pengikat: aksen sebuah pakaian yang sama dengan warna utama
    // pakaian lain. Bonusnya kecil dan hanya diberikan sekali, berapa pun
    // banyaknya pengikat, karena pasangan aksen-utama itu sendiri sudah
    // bernilai penuh di rata-rata berbobot di atas. Tanpa pembatasan ini,
    // satu aksen yang kebetulan cocok akan dihargai dua kali.
    $tie = style_accent_tie($items);
    if ($tie !== null) {
        $score = min(1.0, $score + STYLE_ACCENT_TIE_BONUS);
    }

    arsort($relations);
    $dominant = $relations ? (string) array_key_first($relations) : 'tidak diketahui';

    return [
        'score' => $score,
        'coverage' => $coverage,
        'note' => $tie !== null
            ? 'Warna ' . strtolower($tie) . ' muncul di dua pakaian, jadi tampilannya terikat'
            : 'Hubungan warna dominan: ' . $dominant,
        'detail' => ['relations' => $relations, 'tie' => $tie],
    ];
}

/**
 * Warna pendukung sebuah pakaian yang sama dengan warna utama pakaian lain.
 *
 * @return string|null nama warna pengikat, null kalau tidak ada
 */
function style_accent_tie(array $items): ?string
{
    foreach ($items as $a) {
        $accent = color_canonical($a['color_accent'] ?? null);
        if ($accent === null || $accent === 'Motif') {
            continue;
        }
        foreach ($items as $b) {
            if ((int) ($a['id'] ?? 0) === (int) ($b['id'] ?? 0)) {
                continue;
            }
            if (color_canonical($b['color'] ?? null) === $accent) {
                return $accent;
            }
        }
    }
    return null;
}

/** Kunci pencarian di STYLE_AFFINITY, diurutkan supaya simetris. */
function style_affinity_key(string $a, string $b): string
{
    $pair = [$a, $b];
    sort($pair);
    return $pair[0] . '|' . $pair[1];
}

/** Kedekatan dua gaya, 0 sampai 1. */
function style_affinity(string $a, string $b): float
{
    if ($a === 'Other' || $b === 'Other') {
        return STYLE_AFFINITY_OTHER;
    }
    if ($a === $b) {
        return STYLE_AFFINITY_SAME;
    }
    return STYLE_AFFINITY[style_affinity_key($a, $b)] ?? STYLE_AFFINITY_DEFAULT;
}

/**
 * Aspek gaya. Dinilai berpasangan, bukan dengan menuntut semuanya sama.
 *
 * @return array{score: ?float, coverage: float, note: string, detail: array}
 */
function style_aspect_style(array $items): array
{
    $styles = [];
    foreach ($items as $item) {
        if (attr_is_set($item['style'] ?? null)) {
            $styles[] = (string) $item['style'];
        }
    }

    $total = count($items);
    $coverage = $total > 0 ? (float) count($styles) / $total : 0.0;

    if (count($styles) < 2) {
        return [
            'score' => null,
            'coverage' => $coverage,
            'note' => 'Gaya belum diisi di cukup banyak pakaian',
            'detail' => [],
        ];
    }

    $sum = 0.0;
    $pairs = 0;
    $worst = 1.0;
    $worstPair = [];
    for ($i = 0; $i < count($styles); $i++) {
        for ($j = $i + 1; $j < count($styles); $j++) {
            $value = style_affinity($styles[$i], $styles[$j]);
            $sum += $value;
            $pairs++;
            if ($value < $worst) {
                $worst = $value;
                $worstPair = [$styles[$i], $styles[$j]];
            }
        }
    }

    // Rata-rata memberi gambaran umum, tapi satu pasangan yang benar-benar
    // bentrok tidak boleh tersamarkan oleh pasangan lain yang akur.
    $average = $sum / $pairs;
    $score = $average * 0.6 + $worst * 0.4;

    $unique = array_values(array_unique($styles));
    $note = count($unique) === 1
        ? 'Semua bergaya ' . $unique[0]
        : ($worst < 0.5 && $worstPair
            ? $worstPair[0] . ' dan ' . $worstPair[1] . ' kurang nyambung'
            : implode(' dengan ', $unique) . ' cukup cocok');

    return [
        'score' => $score,
        'coverage' => $coverage,
        'note' => $note,
        'detail' => ['styles' => $styles, 'worst' => $worst],
    ];
}

/**
 * Aspek potongan. Hanya membandingkan atasan dengan bawahan.
 *
 * Potongan sepatu dan aksesoris sengaja tidak dibandingkan dengan potongan
 * atasan: "slim" pada sepatu dan "slim" pada kaos bukan hal yang sama, dan
 * membandingkannya menghasilkan penilaian yang tidak berarti.
 *
 * @return array{score: ?float, coverage: float, note: string, detail: array}
 */
function style_aspect_fit(array $items): array
{
    $top = null;
    $bottom = null;
    foreach ($items as $item) {
        $slot = item_slot_of((string) ($item['category_name'] ?? ''));
        if (!attr_is_set($item['fit'] ?? null)) {
            continue;
        }
        if (($slot === 'top' || $slot === 'dress') && $top === null) {
            $top = (string) $item['fit'];
        } elseif ($slot === 'bottom' && $bottom === null) {
            $bottom = (string) $item['fit'];
        }
    }

    if ($top === null || $bottom === null) {
        return [
            'score' => null,
            'coverage' => 0.0,
            'note' => 'Potongan atasan dan bawahan belum lengkap',
            'detail' => [],
        ];
    }

    $score = STYLE_FIT_BALANCE[$top . '|' . $bottom] ?? 0.75;

    return [
        'score' => $score,
        'coverage' => 1.0,
        'note' => $score >= 0.85
            ? 'Proporsi ' . strtolower($top) . ' dan ' . strtolower($bottom) . ' seimbang'
            : 'Proporsi ' . strtolower($top) . ' dan ' . strtolower($bottom) . ' perlu diperhatikan',
        'detail' => ['top' => $top, 'bottom' => $bottom],
    ];
}

/**
 * Aspek kerapian. Memakai selisih terbesar, bukan rata-rata.
 *
 * Satu potong yang jomplang sudah cukup merusak keseluruhan, dan rata-rata
 * justru menyamarkannya: sepatu formal di antara pakaian sporty akan terlihat
 * wajar kalau dirata-rata, padahal justru itu yang bentrok.
 *
 * @return array{score: ?float, coverage: float, note: string, detail: array}
 */
function style_aspect_formality(array $items): array
{
    $levels = [];
    foreach ($items as $item) {
        $raw = $item['formality'] ?? null;
        if (attr_is_set($raw)) {
            $levels[] = (int) $raw;
        }
    }

    $total = count($items);
    $coverage = $total > 0 ? (float) count($levels) / $total : 0.0;

    if (count($levels) < 2) {
        return [
            'score' => null,
            'coverage' => $coverage,
            'note' => 'Tingkat kerapian belum diisi di cukup banyak pakaian',
            'detail' => [],
        ];
    }

    $spread = max($levels) - min($levels);
    $score = match (true) {
        $spread === 0 => 1.0,
        $spread === 1 => 0.75,
        default => 0.30,
    };

    $note = match (true) {
        $spread === 0 => 'Tingkat kerapian seragam',
        $spread === 1 => 'Tingkat kerapian berdekatan, masih selaras',
        default => 'Ada pakaian yang jauh lebih rapi daripada yang lain',
    };

    return [
        'score' => $score,
        'coverage' => $coverage,
        'note' => $note,
        'detail' => ['spread' => $spread, 'levels' => $levels],
    ];
}

/**
 * Aspek motif.
 *
 * Satu pakaian bermotif di antara yang polos justru bagus: ada titik fokus.
 * Dua atau lebih saling berebut perhatian. Tidak ada aturan bahwa semua
 * motif harus sama.
 *
 * Warna "Motif" dari palet lama ikut dihitung sebagai bermotif, karena
 * matanya memang melihat kain bermotif, apa pun nama kolomnya.
 *
 * @return array{score: ?float, coverage: float, note: string, detail: array}
 */
function style_aspect_pattern(array $items): array
{
    $known = 0;
    $patterned = 0;
    $loud = 0;

    foreach ($items as $item) {
        $hasPattern = attr_is_set($item['pattern'] ?? null);
        $colorMarker = style_color_is_pattern_marker($item['color'] ?? null)
            || style_color_is_pattern_marker($item['color_accent'] ?? null);

        if (!$hasPattern && !$colorMarker) {
            continue;
        }
        $known++;

        if ($colorMarker) {
            $patterned++;
            continue;
        }

        $value = (string) $item['pattern'];
        if ($value !== 'Plain') {
            $patterned++;
            if (in_array($value, STYLE_LOUD_PATTERNS, true)) {
                $loud++;
            }
        }
    }

    $total = count($items);
    $coverage = $total > 0 ? (float) $known / $total : 0.0;

    if ($known === 0) {
        return [
            'score' => null,
            'coverage' => 0.0,
            'note' => 'Motif kain belum diisi',
            'detail' => [],
        ];
    }

    $score = match (true) {
        $patterned === 0 => 0.90,
        $patterned === 1 => 1.00,
        $patterned === 2 => $loud >= 2 ? 0.35 : 0.50,
        default => 0.25,
    };

    $note = match (true) {
        $patterned === 0 => 'Semuanya polos, aman dan bersih',
        $patterned === 1 => 'Satu motif jadi titik fokus',
        $patterned === 2 => 'Dua motif sekaligus, agak ramai',
        default => $patterned . ' motif sekaligus, terlalu ramai',
    };

    return [
        'score' => $score,
        'coverage' => $coverage,
        'note' => $note,
        'detail' => ['patterned' => $patterned, 'loud' => $loud],
    ];
}

/**
 * Skor gaya keseluruhan untuk satu kombinasi.
 *
 * Aspek yang datanya tidak ada dikeluarkan sepenuhnya, dan bobotnya
 * dibagikan ke aspek yang tersisa. Jadi pakaian tanpa atribut tidak pernah
 * menurunkan nilai; ia hanya membuat penilaian kurang yakin, dan hal itu
 * dilaporkan lewat confidence.
 *
 * @return array{
 *     score: float, confidence: float, known: bool,
 *     aspects: array<string, array>, notes: array<int, string>
 * }
 */
function style_score(array $items): array
{
    $aspects = [
        'color'     => style_aspect_color($items),
        'style'     => style_aspect_style($items),
        'formality' => style_aspect_formality($items),
        'pattern'   => style_aspect_pattern($items),
        'fit'       => style_aspect_fit($items),
    ];

    $weighted = 0.0;
    $weightUsed = 0.0;
    $confidence = 0.0;
    $confidenceTotal = 0.0;

    foreach ($aspects as $name => $aspect) {
        $weight = STYLE_WEIGHTS[$name];
        $confidenceTotal += $weight;

        if ($aspect['score'] === null) {
            continue;
        }
        $weighted += $aspect['score'] * $weight;
        $weightUsed += $weight;
        $confidence += $weight * $aspect['coverage'];
    }

    // Tidak satu pun aspek bisa dinilai. Nilainya netral dan jujur ditandai
    // sebagai belum diketahui, bukan nol, karena nol berarti "buruk".
    if ($weightUsed <= 0.0) {
        return [
            'score' => 0.5,
            'confidence' => 0.0,
            'known' => false,
            'aspects' => $aspects,
            'notes' => ['Belum ada atribut yang bisa dinilai'],
        ];
    }

    $notes = [];
    foreach ($aspects as $aspect) {
        if ($aspect['score'] !== null) {
            $notes[] = $aspect['note'];
        }
    }

    return [
        'score' => $weighted / $weightUsed,
        'confidence' => $confidenceTotal > 0 ? $confidence / $confidenceTotal : 0.0,
        'known' => true,
        'aspects' => $aspects,
        'notes' => $notes,
    ];
}

/**
 * Rincian siap tampil untuk satu kombinasi.
 *
 * Mengembalikan satu baris per aspek, lengkap dengan penanda apakah
 * informasinya terbatas, supaya halaman bisa menampilkan alasan tanpa
 * perlu tahu isi dalam mesin ini. Teks dikembalikan apa adanya; escaping
 * adalah urusan halaman yang menampilkannya.
 *
 * @return array<int, array{label: string, note: string, limited: bool, score: ?float}>
 */
function style_breakdown(array $items): array
{
    $labels = [
        'color'     => 'Warna',
        'style'     => 'Gaya',
        'formality' => 'Kerapian',
        'pattern'   => 'Motif',
        'fit'       => 'Potongan',
    ];

    $rows = [];
    foreach (style_score($items)['aspects'] as $name => $aspect) {
        $rows[] = [
            'label' => $labels[$name],
            'note' => $aspect['note'],
            'limited' => $aspect['score'] === null || $aspect['coverage'] < 1.0,
            'score' => $aspect['score'],
        ];
    }
    return $rows;
}
