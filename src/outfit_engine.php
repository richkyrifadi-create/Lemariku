<?php
declare(strict_types=1);

/**
 * Mesin rekomendasi outfit — orchestrator (Phase 2).
 *
 * Berkas ini tidak lagi menilai sendiri. Penilaian dipecah ke dua mesin:
 *
 *   src/style_engine.php     apakah kombinasinya terlihat nyambung
 *   src/rotation_engine.php  apakah pemakaian lemarinya merata
 *
 * Tugas berkas ini menyusun kandidat, memanggil keduanya, menggabungkan
 * nilainya, lalu memilih tiga rekomendasi yang berbeda satu sama lain.
 *
 * Seluruh fungsi tetap murni: tidak menyentuh basis data, sesi, maupun
 * $_POST. Tidak ada SQL di sini; kueri adalah urusan wardrobe_repository.
 */

require_once __DIR__ . '/colors.php';
require_once __DIR__ . '/style_engine.php';
require_once __DIR__ . '/rotation_engine.php';

/** Berapa hari ke belakang dihitung sebagai "baru saja dipakai". */
const OUTFIT_RECENT_DAYS = 14;

/** Batas atas skor kesegaran. Dipertahankan demi pemanggil lama. */
const OUTFIT_FRESH_CAP_DAYS = ROTATION_FRESH_CAP_DAYS;

/**
 * Banyaknya kandidat per slot yang ikut dikombinasikan.
 *
 * Dinaikkan dari 6 ke 12 sebagai perbaikan temuan C1 audit Phase 0. Dengan
 * 6, pakaian yang paling cocok warnanya bisa terbuang sebelum sempat dinilai
 * sama sekali. Dua belas tetap aman secara komputasi: 12 atasan kali 12
 * bawahan kali 12 sepatu masih di bawah dua ribu kombinasi.
 */
const OUTFIT_CANDIDATES_PER_SLOT = 12;

/** Pagar pengaman supaya jumlah kandidat tidak pernah meledak. */
const OUTFIT_MAX_CANDIDATES = 4000;

/**
 * Bobot penggabungan. Terkumpul di satu tempat, tidak tersebar ke berkas lain.
 *
 * Perbandingan gaya terhadap rotasi adalah 0,58 : 0,32, yaitu sekitar 64 : 36
 * dari bagian yang mereka perebutkan — pada dasarnya hipotesis 65 : 35, dengan
 * musim dipisahkan sebagai faktor konteks tersendiri. Gaya sengaja dibuat
 * dominan supaya rotasi tidak pernah bisa mengangkat kombinasi yang jelek
 * secara visual menjadi rekomendasi terbaik.
 */
const OUTFIT_WEIGHTS = [
    'style'    => 0.58,
    'rotation' => 0.32,
    'season'   => 0.10,
];

/**
 * Batas minimum kecocokan gaya. Kombinasi di bawah ini tidak ditawarkan
 * sama sekali, termasuk sebagai Explore.
 *
 * Hanya berlaku kalau gayanya memang bisa dinilai. Kombinasi yang atributnya
 * belum diisi tidak pernah tersaring oleh batas ini, karena belum diketahui
 * bukan berarti buruk.
 */
const OUTFIT_MIN_STYLE = 0.45;

/**
 * Selisih nilai yang masih dianggap "sangat berdekatan". Hanya di dalam
 * rentang inilah seed boleh menukar urutan.
 */
const OUTFIT_TIE_EPSILON = 0.02;

/** Penalti pemakaian ulang pakaian yang sudah muncul di rekomendasi lain. */
const OUTFIT_OVERLAP_PENALTY = 0.22;

/**
 * Jumlah kandidat minimum di kelompok Explore yang boleh diputar oleh seed.
 * Tanpa batas bawah ini, di lemari berukuran sedang kelompoknya sering
 * menyusut jadi satu dan tombol "Acak ulang" tidak mengubah apa pun.
 */
const OUTFIT_EXPLORE_POOL = 4;

/** Label ketiga jenis rekomendasi. */
const OUTFIT_KINDS = [
    'best' => 'Paling cocok',
    'alternative' => 'Alternatif',
    'explore' => 'Coba yang beda',
];

/**
 * Peta kategori ke slot outfit.
 * Diteruskan ke item_slot_of() di attributes.php, yang kini jadi rumahnya
 * supaya Style Engine dan Rotation Engine bisa ikut memakainya.
 */
function outfit_slot_of(string $categoryName): ?string
{
    return item_slot_of($categoryName);
}

/**
 * Keluarga warna sebuah pakaian.
 *
 * Warna dari palet dibaca langsung dari sana. Penebakan dari teks bebas
 * tetap dipertahankan sebagai cadangan untuk data lama yang warnanya
 * masih diketik manual.
 *
 * @return string 'netral' | 'hangat' | 'dingin' | 'motif'
 */
function outfit_color_family(?string $raw): string
{
    $canonical = color_canonical($raw);
    if ($canonical !== null) {
        return COLOR_PALETTE[$canonical]['family'];
    }

    $text = strtolower(trim((string) $raw));
    if ($text === '') {
        return 'netral';
    }

    $netral = ['hitam', 'black', 'putih', 'white', 'abu', 'grey', 'gray', 'krem', 'cream',
               'beige', 'begie', 'navy', 'dongker', 'coklat', 'cokelat', 'brown', 'khaki',
               'tan', 'denim', 'silver', 'charcoal', 'mocha', 'taupe'];
    $hangat = ['merah', 'red', 'oranye', 'orange', 'kuning', 'yellow', 'maroon', 'burgundy',
               'mustard', 'peach', 'pink', 'magenta', 'coral', 'salem'];
    $dingin = ['biru', 'blue', 'hijau', 'green', 'tosca', 'teal', 'ungu', 'purple',
               'lavender', 'mint', 'sage', 'olive'];

    // "biru dongker" dan "navy" harus netral, jadi netral diperiksa lebih dulu.
    foreach ($netral as $word) {
        if (str_contains($text, $word)) {
            return 'netral';
        }
    }
    foreach ($hangat as $word) {
        if (str_contains($text, $word)) {
            return 'hangat';
        }
    }
    foreach ($dingin as $word) {
        if (str_contains($text, $word)) {
            return 'dingin';
        }
    }

    return 'netral';
}

/**
 * Musim yang sedang berjalan di Indonesia, ditebak dari bulan.
 * Oktober sampai Maret penghujan, April sampai September kemarau.
 */
function outfit_current_season(?string $today = null): string
{
    $month = (int) date('n', strtotime($today ?? 'today'));
    return ($month >= 4 && $month <= 9) ? 'Kemarau' : 'Penghujan';
}

/** Kesegaran satu pakaian. Diteruskan ke Rotation Engine. */
function outfit_freshness(?string $lastWorn, string $today): float
{
    return rotation_freshness($lastWorn, $today);
}

/**
 * Skor kasar keserasian warna, 0 sampai 1.
 *
 * Aturan sederhana dari Phase 1 yang hanya menghitung berapa keluarga warna
 * mencolok yang hadir. Style Engine kini menilai warna jauh lebih rinci,
 * tetapi fungsi ini dipertahankan karena masih dipakai untuk menyusun
 * peringkat kandidat sebelum penilaian penuh, dan jauh lebih murah dihitung.
 */
function outfit_color_score(array $items): float
{
    $bold = [];
    foreach ($items as $item) {
        foreach ([$item['color'] ?? null, $item['color_accent'] ?? null] as $raw) {
            if ($raw === null || $raw === '') {
                continue;
            }
            $family = outfit_color_family($raw);
            if ($family !== 'netral') {
                $bold[$family] = true;
            }
        }
    }

    return match (count($bold)) {
        0 => 1.0,
        1 => 0.85,
        default => 0.4,
    };
}

/**
 * Warna yang mengikat outfit: warna pendukung sebuah pakaian yang sama
 * dengan warna utama pakaian lain. Diteruskan ke Style Engine.
 */
function outfit_harmony_match(array $items): ?string
{
    return style_accent_tie($items);
}

/** Skor 0..1 untuk kecocokan musim. */
function outfit_season_score(array $items, string $season): float
{
    $total = 0.0;
    foreach ($items as $item) {
        $itemSeason = (string) ($item['season'] ?? 'Semua musim');
        if ($itemSeason === 'Semua musim') {
            $total += 0.8;
        } elseif ($itemSeason === $season) {
            $total += 1.0;
        } else {
            $total += 0.2;
        }
    }
    return $items ? $total / count($items) : 0.0;
}

/**
 * Penalti kalau set pakaian ini pernah dipakai bersamaan belakangan.
 * Dipertahankan demi pemanggil lama; penilaian sesungguhnya kini memakai
 * rotation_repetition() yang berbanding lurus dengan derajat kemiripan.
 *
 * @param array<int, array<int, int>> $recentCombos daftar set item_id per tanggal
 */
function outfit_repeat_penalty(array $itemIds, array $recentCombos): float
{
    sort($itemIds);
    foreach ($recentCombos as $combo) {
        $overlap = count(array_intersect($itemIds, $combo));
        if ($overlap === count($itemIds)) {
            return 1.0;
        }
        if ($overlap >= 2) {
            return 0.4;
        }
    }
    return 0.0;
}

/**
 * Seberapa luwes warna sebuah pakaian dipadukan. Dipakai saat memilih
 * kandidat, supaya pemotongan tidak lagi hanya berdasarkan kesegaran
 * (temuan C1): pakaian yang warnanya gampang dipadukan ikut dipertahankan
 * walau belakangan sering dipakai.
 */
function outfit_versatility(array $item): float
{
    $family = outfit_color_family($item['color'] ?? null);
    return match ($family) {
        'netral' => 1.0,
        'motif' => 0.55,
        default => 0.7,
    };
}

/**
 * Susun rekomendasi outfit.
 *
 * @param array<int, array<string, mixed>> $items pakaian milik satu pengguna
 * @param array<string, mixed> $context today, season, recent_combos, seed
 * @return array<int, array{
 *     items: array, score: float, kind: string, kind_label: string,
 *     reasons: array<int, string>, breakdown: array, parts: array
 * }>
 */
function suggest_outfits(array $items, array $context = [], int $limit = 3): array
{
    $today = (string) ($context['today'] ?? date('Y-m-d'));
    $season = (string) ($context['season'] ?? outfit_current_season($today));
    $recentCombos = (array) ($context['recent_combos'] ?? []);
    $seed = (int) ($context['seed'] ?? 0);

    // Pakaian yang perlu dicuci tidak ikut direkomendasikan.
    $available = array_values(array_filter($items, fn($i) => empty($i['is_laundry'])));

    $history = rotation_history_from_wear_logs($recentCombos);
    $averageWear = rotation_average_wear($available);
    $historySize = 0;
    foreach ($available as $item) {
        $historySize += (int) ($item['wear_count'] ?? 0);
    }

    $bySlot = outfit_candidates_by_slot($available, $today, $seed);

    $shoes = $bySlot['shoes'] ?? [];
    $tops = $bySlot['top'] ?? [];
    $bottoms = $bySlot['bottom'] ?? [];
    $dresses = $bySlot['dress'] ?? [];
    $outers = $bySlot['outer'] ?? [];

    // Rangka outfit: atasan + bawahan, atau dress sebagai pengganti keduanya.
    $bases = [];
    foreach ($tops as $top) {
        foreach ($bottoms as $bottom) {
            $bases[] = [$top, $bottom];
        }
    }
    foreach ($dresses as $dress) {
        $bases[] = [$dress];
    }
    if (!$bases) {
        return [];
    }

    // Sepatu opsional: kalau belum ada sepatu di lemari, outfit tetap disusun.
    $shoeOptions = $shoes ?: [null];

    $rotationContext = [
        'today' => $today,
        'history' => $history,
        'average_wear' => $averageWear,
        'history_size' => $historySize,
    ];

    $candidates = [];
    foreach ($bases as $base) {
        foreach ($shoeOptions as $shoe) {
            $set = $shoe === null ? $base : array_merge($base, [$shoe]);

            // Di musim penghujan, outerwear paling segar ditawarkan juga.
            $variants = [$set];
            if ($season === 'Penghujan' && $outers) {
                $variants[] = array_merge($set, [$outers[0]]);
            }

            foreach ($variants as $variant) {
                if (count($candidates) >= OUTFIT_MAX_CANDIDATES) {
                    break 3;
                }
                $candidate = outfit_evaluate($variant, $season, $rotationContext);
                if ($candidate !== null) {
                    $candidates[] = $candidate;
                }
            }
        }
    }

    if (!$candidates) {
        return [];
    }

    return outfit_choose($candidates, $limit, $seed, $today, $season);
}

/**
 * Nilai satu kombinasi dengan kedua mesin lalu gabungkan.
 *
 * Mengembalikan null kalau kombinasinya di bawah batas minimum kecocokan.
 */
function outfit_evaluate(array $variant, string $season, array $rotationContext): ?array
{
    $style = style_score($variant);

    // Batas minimum hanya berlaku kalau gayanya memang bisa dinilai.
    if ($style['known'] && $style['score'] < OUTFIT_MIN_STYLE) {
        return null;
    }

    $rotation = rotation_score($variant, $rotationContext);
    $seasonFit = outfit_season_score($variant, $season);

    $score = OUTFIT_WEIGHTS['style'] * $style['score']
           + OUTFIT_WEIGHTS['rotation'] * $rotation['score']
           + OUTFIT_WEIGHTS['season'] * $seasonFit;

    return [
        'items' => $variant,
        'ids' => array_map(fn($i) => (int) ($i['id'] ?? 0), $variant),
        'score' => $score,
        'style' => $style,
        'rotation' => $rotation,
        'season_fit' => $seasonFit,
    ];
}

/**
 * Pilih kandidat per slot.
 *
 * Perbaikan temuan C1: pemotongan tidak lagi memakai kesegaran saja,
 * melainkan campuran kesegaran dan keluwesan warna, sehingga pakaian yang
 * paling cocok dipadukan tidak terbuang sebelum sempat dinilai.
 *
 * Masa istirahat dari Rotation Engine diterapkan di sini, sebagai penyaring
 * dan bukan penalti, supaya pakaian yang baru saja dipakai benar-benar tidak
 * muncul lagi besok.
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function outfit_candidates_by_slot(array $available, string $today, int $seed): array
{
    $bySlot = [];
    foreach ($available as $item) {
        $slot = outfit_slot_of((string) ($item['category_name'] ?? ''));
        if ($slot === null) {
            continue;
        }
        $bySlot[$slot][] = $item;
    }

    foreach ($bySlot as $slot => $list) {
        $choices = count($list);

        $kept = array_values(array_filter(
            $list,
            fn($item) => !rotation_is_resting($item, $today, $choices)
        ));

        // Kalau masa istirahat menyapu bersih satu slot, batalkan penyaringan
        // untuk slot itu. Lebih baik menawarkan pakaian kemarin daripada tidak
        // bisa menyusun outfit sama sekali.
        if (!$kept) {
            $kept = $list;
        }

        usort($kept, function ($a, $b) use ($today, $seed) {
            $rankA = outfit_candidate_rank($a, $today);
            $rankB = outfit_candidate_rank($b, $today);
            if (abs($rankA - $rankB) > 0.0001) {
                return $rankB <=> $rankA;
            }
            return (((int) ($a['id'] ?? 0) + $seed) % 7) <=> (((int) ($b['id'] ?? 0) + $seed) % 7);
        });

        $bySlot[$slot] = array_slice($kept, 0, OUTFIT_CANDIDATES_PER_SLOT);
    }

    return $bySlot;
}

/** Peringkat sebuah pakaian saat memilih kandidat. */
function outfit_candidate_rank(array $item, string $today): float
{
    return 0.6 * rotation_freshness($item['last_worn'] ?? null, $today)
         + 0.4 * outfit_versatility($item);
}

/**
 * Pilih tiga rekomendasi yang berbeda: Paling cocok, Alternatif, dan
 * Coba yang beda.
 *
 * Seed hanya boleh bekerja di dua tempat: menukar kandidat yang selisih
 * nilainya di bawah OUTFIT_TIE_EPSILON, dan memutar pilihan Explore di
 * dalam kelompok yang sudah lolos batas mutu. Seed tidak pernah bisa
 * mengangkat kombinasi yang jelas lebih buruk.
 */
function outfit_choose(array $candidates, int $limit, int $seed, string $today, string $season): array
{
    usort($candidates, function ($a, $b) use ($seed) {
        if (abs($a['score'] - $b['score']) <= OUTFIT_TIE_EPSILON) {
            $ka = crc32($seed . ':' . implode(',', $a['ids']));
            $kb = crc32($seed . ':' . implode(',', $b['ids']));
            if ($ka !== $kb) {
                return $ka <=> $kb;
            }
        }
        return $b['score'] <=> $a['score'];
    });

    $chosen = [];
    $used = [];

    // 1. Paling cocok: nilai gabungan tertinggi.
    $best = array_shift($candidates);
    $chosen[] = outfit_present($best, 'best', $today, $season);
    $used = $best['ids'];

    // 2. Alternatif: mutu masih tinggi, tapi cukup berbeda isinya.
    if (count($chosen) < $limit && $candidates) {
        $pick = outfit_pick_distinct($candidates, $used);
        if ($pick !== null) {
            [$index, $candidate] = $pick;
            unset($candidates[$index]);
            $candidates = array_values($candidates);
            $chosen[] = outfit_present($candidate, 'alternative', $today, $season);
            $used = array_merge($used, $candidate['ids']);
        }
    }

    // 3. Coba yang beda: dipilih karena variasinya, bukan karena nilai
    //    terendah dan bukan hasil acak. Semua yang masuk kelompok ini sudah
    //    lolos batas minimum kecocokan.
    if (count($chosen) < $limit && $candidates) {
        $pick = outfit_pick_explore($candidates, $used, $best, $seed);
        if ($pick !== null) {
            [$index, $candidate] = $pick;
            unset($candidates[$index]);
            $candidates = array_values($candidates);
            $chosen[] = outfit_present($candidate, 'explore', $today, $season);
            $used = array_merge($used, $candidate['ids']);
        }
    }

    // Kalau limit lebih dari tiga, sisanya diisi dengan cara yang sama
    // seperti Alternatif.
    while (count($chosen) < $limit && $candidates) {
        $pick = outfit_pick_distinct($candidates, $used);
        if ($pick === null) {
            break;
        }
        [$index, $candidate] = $pick;
        unset($candidates[$index]);
        $candidates = array_values($candidates);
        $chosen[] = outfit_present($candidate, 'alternative', $today, $season);
        $used = array_merge($used, $candidate['ids']);
    }

    return $chosen;
}

/**
 * Kandidat terbaik yang isinya tidak terlalu bertumpang tindih dengan
 * pilihan sebelumnya.
 *
 * @return array{0: int, 1: array}|null
 */
function outfit_pick_distinct(array $candidates, array $used): ?array
{
    $bestIndex = null;
    $bestValue = -INF;

    foreach ($candidates as $index => $candidate) {
        $overlap = count(array_intersect($candidate['ids'], $used));
        $value = $candidate['score'] - $overlap * OUTFIT_OVERLAP_PENALTY;
        if ($value > $bestValue) {
            $bestValue = $value;
            $bestIndex = $index;
        }
    }

    return $bestIndex === null ? null : [$bestIndex, $candidates[$bestIndex]];
}

/**
 * Pilihan Explore: kombinasi bermutu yang menawarkan variasi gaya atau
 * warna dibanding pilihan utama.
 *
 * Caranya: susun kelompok kandidat yang benar-benar berbeda isinya,
 * peringkatkan berdasarkan seberapa besar variasinya terhadap pilihan
 * utama, ambil sepertiga teratas, lalu putar di dalam kelompok itu memakai
 * seed. Dengan begitu tombol "Acak ulang" benar-benar menukar hasil tanpa
 * pernah menawarkan kombinasi yang mutunya di bawah standar.
 *
 * @return array{0: int, 1: array}|null
 */
function outfit_pick_explore(array $candidates, array $used, array $best, int $seed): ?array
{
    // Batas tumpang tindih dilonggarkan bertahap sampai ada isinya. Di lemari
    // yang bawahan atau sepatunya cuma dua potong, keduanya sudah habis
    // dipakai Best dan Alternatif, sehingga batas ketat selalu menghasilkan
    // kelompok kosong — dan Explore jatuh ke pilihan yang sama terus.
    $pool = [];
    foreach ([1, 2, PHP_INT_MAX] as $maxOverlap) {
        foreach ($candidates as $index => $candidate) {
            $overlap = count(array_intersect($candidate['ids'], $used));
            if ($overlap > $maxOverlap) {
                continue;
            }
            $pool[] = [
                'index' => $index,
                'variety' => outfit_variety($candidate, $best) - $overlap * 0.15,
                'score' => $candidate['score'],
            ];
        }
        if ($pool) {
            break;
        }
    }

    if (!$pool) {
        return outfit_pick_distinct($candidates, $used);
    }

    // Variasi yang tinggi didahulukan, tapi nilai tetap jadi pemecah seri
    // supaya kombinasi bagus tidak kalah oleh yang sekadar berbeda.
    usort($pool, function ($a, $b) {
        if (abs($a['variety'] - $b['variety']) > 0.0001) {
            return $b['variety'] <=> $a['variety'];
        }
        return $b['score'] <=> $a['score'];
    });

    // Kelompok yang diputar seed. Sepertiga teratas, tetapi paling sedikit
    // OUTFIT_EXPLORE_POOL kandidat kalau memang tersedia — kalau tidak,
    // kelompoknya menyusut jadi satu dan tombol "Acak ulang" tidak mengubah
    // apa pun. Semua isinya sudah lolos batas minimum kecocokan dan sudah
    // diperingkat berdasarkan variasi, jadi memutarnya tidak pernah
    // menurunkan mutu di bawah standar.
    $top = min(count($pool), max(OUTFIT_EXPLORE_POOL, (int) ceil(count($pool) / 3)));
    $slice = array_slice($pool, 0, $top);
    $choice = $slice[$seed % count($slice)];

    return [$choice['index'], $candidates[$choice['index']]];
}

/**
 * Seberapa berbeda sebuah kombinasi dari pilihan utama, 0 sampai 1.
 * Menghitung pakaian yang berbeda, warna yang berbeda, dan gaya yang berbeda.
 */
function outfit_variety(array $candidate, array $best): float
{
    $different = count(array_diff($candidate['ids'], $best['ids']));
    $itemVariety = count($candidate['ids']) > 0
        ? $different / count($candidate['ids'])
        : 0.0;

    $colorsA = outfit_value_set($candidate['items'], 'color');
    $colorsB = outfit_value_set($best['items'], 'color');
    $colorVariety = $colorsA ? count(array_diff($colorsA, $colorsB)) / count($colorsA) : 0.0;

    $stylesA = outfit_value_set($candidate['items'], 'style');
    $stylesB = outfit_value_set($best['items'], 'style');
    $styleVariety = $stylesA ? count(array_diff($stylesA, $stylesB)) / count($stylesA) : 0.0;

    return 0.5 * $itemVariety + 0.3 * $colorVariety + 0.2 * $styleVariety;
}

/** Himpunan nilai sebuah kolom di dalam satu kombinasi, tanpa yang kosong. */
function outfit_value_set(array $items, string $key): array
{
    $values = [];
    foreach ($items as $item) {
        $value = $item[$key] ?? null;
        if ($value !== null && $value !== '') {
            $values[] = (string) $value;
        }
    }
    return array_values(array_unique($values));
}

/**
 * Bentuk akhir satu rekomendasi, siap dipakai halaman.
 */
function outfit_present(array $candidate, string $kind, string $today, string $season): array
{
    return [
        'items' => $candidate['items'],
        'score' => round($candidate['score'], 3),
        'kind' => $kind,
        'kind_label' => OUTFIT_KINDS[$kind],
        'reasons' => outfit_reasons($candidate['items'], $candidate, $today, $season),
        'breakdown' => outfit_breakdown($candidate),
        'parts' => [
            'style' => round($candidate['style']['score'], 3),
            'style_confidence' => round($candidate['style']['confidence'], 3),
            'style_known' => $candidate['style']['known'],
            'rotation' => round($candidate['rotation']['score'], 3),
            'season' => round($candidate['season_fit'], 3),
        ],
    ];
}

/**
 * Rincian per aspek yang bisa langsung ditampilkan halaman.
 *
 * Teks dikembalikan apa adanya, tanpa escape. Pemberian escape adalah urusan
 * halaman yang menampilkannya, bukan urusan mesin ini.
 *
 * @return array<int, array{label: string, note: string, limited: bool, score: ?float}>
 */
function outfit_breakdown(array $candidate): array
{
    $rows = style_breakdown($candidate['items']);

    $rotation = $candidate['rotation'];
    $rows[] = [
        'label' => 'Rotasi',
        'note' => $rotation['notes'][0] ?? 'Pemakaian cukup merata',
        'limited' => $rotation['confidence'] < 1.0,
        'score' => $rotation['score'],
    ];

    return $rows;
}

/**
 * Alasan singkat dalam bahasa Indonesia, supaya pengguna paham kenapa
 * kombinasi ini yang muncul.
 *
 * @return array<int, string>
 */
function outfit_reasons(array $items, array $candidate, string $today, string $season): array
{
    $reasons = [];

    foreach ($candidate['rotation']['notes'] as $note) {
        $reasons[] = $note;
    }

    // Hanya sorotannya yang masuk ke sini. Kerapian, motif, dan potongan
    // sengaja dilewati supaya daftar ini tidak mengulang isi panel rincian
    // yang ada tepat di bawahnya.
    foreach (['color', 'style'] as $aspectName) {
        $aspect = $candidate['style']['aspects'][$aspectName] ?? null;
        if ($aspect !== null && $aspect['score'] !== null) {
            $reasons[] = $aspect['note'];
        }
    }

    $matching = array_filter($items, fn($i) => ($i['season'] ?? '') === $season);
    if ($matching) {
        $reasons[] = 'Ada pakaian khusus musim ' . strtolower($season);
    }

    return $reasons;
}
