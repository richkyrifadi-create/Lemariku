<?php
declare(strict_types=1);

/**
 * Mesin rekomendasi outfit berbasis aturan.
 *
 * Seluruh fungsi di berkas ini sengaja dibuat murni: tidak menyentuh
 * database, sesi, maupun $_POST. Data masuk lewat argumen, hasil keluar
 * lewat nilai kembalian. Dengan begitu mesin ini bisa diuji otomatis,
 * dan nanti penilainya bisa ditukar dengan AI tanpa mengubah halaman.
 */

require_once __DIR__ . '/colors.php';

/** Berapa hari ke belakang dihitung sebagai "baru saja dipakai". */
const OUTFIT_RECENT_DAYS = 14;

/** Batas atas skor kesegaran, supaya pakaian yang 2 tahun menganggur
 *  tidak mengalahkan segalanya. */
const OUTFIT_FRESH_CAP_DAYS = 90;

/** Banyaknya kandidat per slot yang ikut dikombinasikan. Menahan jumlah
 *  kombinasi tetap kecil walau lemarinya besar. */
const OUTFIT_CANDIDATES_PER_SLOT = 6;

/**
 * Peta kategori ke slot outfit. Kategori di luar daftar ini diabaikan.
 */
function outfit_slot_of(string $categoryName): ?string
{
    return [
        'Atasan' => 'top',
        'Bawahan' => 'bottom',
        'Dress' => 'dress',
        'Outerwear' => 'outer',
        'Sepatu' => 'shoes',
        'Aksesoris' => 'accessory',
    ][$categoryName] ?? null;
}

/**
 * Keluarga warna sebuah pakaian.
 *
 * Warna yang dipilih dari palet langsung dibaca dari sana, jadi tidak ada
 * tebak-tebakan. Penebakan dari teks bebas tetap dipertahankan sebagai
 * cadangan untuk data lama yang warnanya masih diketik manual.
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

/**
 * Skor 0..1 untuk seberapa "segar" sebuah pakaian: makin lama tidak
 * dipakai, makin tinggi. Belum pernah dipakai bernilai penuh.
 */
function outfit_freshness(?string $lastWorn, string $today): float
{
    if ($lastWorn === null || $lastWorn === '') {
        return 1.0;
    }
    $days = (int) floor((strtotime($today) - strtotime($lastWorn)) / 86400);
    if ($days <= 0) {
        return 0.0;
    }
    return min(1.0, $days / OUTFIT_FRESH_CAP_DAYS);
}

/**
 * Skor 0..1 untuk keserasian warna satu set pakaian.
 * Serba netral paling aman; satu warna mencolok di antara netral masih
 * bagus; dua keluarga mencolok sekaligus diturunkan.
 *
 * Warna pendukung ikut dihitung, karena warna kedua pada sebuah pakaian
 * tetap terlihat mata dan tetap bisa bertabrakan dengan pakaian lain.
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
 * Cari warna yang mengikat outfit: warna pendukung sebuah pakaian yang
 * sama dengan warna utama pakaian lain di set yang sama. Celana coklat
 * beraksen krem jadi lebih cocok dipasangkan dengan atasan krem.
 *
 * @return string|null nama warna yang senada, null kalau tidak ada
 */
function outfit_harmony_match(array $items): ?string
{
    foreach ($items as $a) {
        $accent = color_canonical($a['color_accent'] ?? null);
        if ($accent === null) {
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

/**
 * Skor 0..1 untuk kecocokan musim.
 */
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
 *
 * @param array<int, array<int, int>> $recentCombos daftar set item_id per tanggal
 */
function outfit_repeat_penalty(array $itemIds, array $recentCombos): float
{
    sort($itemIds);
    foreach ($recentCombos as $combo) {
        $overlap = count(array_intersect($itemIds, $combo));
        if ($overlap === count($itemIds)) {
            return 1.0;  // persis sama, pernah dipakai bareng
        }
        if ($overlap >= 2) {
            return 0.4;  // sebagian besar sama
        }
    }
    return 0.0;
}

/**
 * Susun rekomendasi outfit.
 *
 * @param array<int, array<string, mixed>> $items pakaian milik satu pengguna;
 *        tiap baris butuh id, name, category_name, color, season, is_laundry,
 *        last_worn, image
 * @param array<string, mixed> $context today, season, recent_combos, seed
 * @return array<int, array{items: array, score: float, reasons: array<int, string>}>
 */
function suggest_outfits(array $items, array $context = [], int $limit = 3): array
{
    $today = (string) ($context['today'] ?? date('Y-m-d'));
    $season = (string) ($context['season'] ?? outfit_current_season($today));
    $recentCombos = (array) ($context['recent_combos'] ?? []);
    $seed = (int) ($context['seed'] ?? 0);

    // Pakaian yang perlu dicuci tidak ikut direkomendasikan.
    $available = array_values(array_filter($items, fn($i) => empty($i['is_laundry'])));

    // Kelompokkan per slot, lalu urutkan tiap slot dari yang paling lama
    // tidak dipakai. Seed dipakai sebagai pemecah seri supaya tombol
    // "Acak ulang" memberi hasil berbeda tanpa mengacak skor.
    $bySlot = [];
    foreach ($available as $item) {
        $slot = outfit_slot_of((string) ($item['category_name'] ?? ''));
        if ($slot === null) {
            continue;
        }
        $item['_fresh'] = outfit_freshness($item['last_worn'] ?? null, $today);
        $bySlot[$slot][] = $item;
    }
    foreach ($bySlot as $slot => $list) {
        usort($list, function ($a, $b) use ($seed) {
            if ($a['_fresh'] === $b['_fresh']) {
                return (((int) $a['id'] + $seed) % 7) <=> (((int) $b['id'] + $seed) % 7);
            }
            return $b['_fresh'] <=> $a['_fresh'];
        });
        $bySlot[$slot] = array_slice($list, 0, OUTFIT_CANDIDATES_PER_SLOT);
    }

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
                $ids = array_map(fn($i) => (int) $i['id'], $variant);

                $fresh = array_sum(array_column($variant, '_fresh')) / count($variant);
                $color = outfit_color_score($variant);
                $seasonFit = outfit_season_score($variant, $season);
                $penalty = outfit_repeat_penalty($ids, $recentCombos);
                $harmonyColor = outfit_harmony_match($variant);
                $harmony = $harmonyColor === null ? 0.0 : 1.0;

                $score = $fresh * 3.0 + $color * 2.0 + $seasonFit * 1.5
                       + $harmony * 0.8 - $penalty * 2.0;

                // Goyangan kecil yang ditentukan seed, supaya tombol "Acak ulang"
                // benar-benar menukar urutan kandidat yang skornya berdekatan.
                // Seed 0 berarti tanpa goyangan, jadi hasilnya tetap bisa diuji.
                if ($seed !== 0) {
                    $score += (crc32($seed . ':' . implode(',', $ids)) % 1000) / 1000 * 0.9;
                }

                $candidates[] = [
                    'items' => $variant,
                    'ids' => $ids,
                    'score' => $score,
                    'parts' => compact('fresh', 'color', 'seasonFit', 'penalty', 'harmonyColor'),
                ];
            }
        }
    }

    usort($candidates, fn($a, $b) => $b['score'] <=> $a['score']);

    // Pilih secara serakah, sambil menghukum pemakaian ulang pakaian yang
    // sudah muncul di rekomendasi sebelumnya, supaya ketiganya tidak mirip.
    $chosen = [];
    $used = [];
    while (count($chosen) < $limit && $candidates) {
        $bestIndex = null;
        $bestValue = -INF;
        foreach ($candidates as $index => $candidate) {
            $overlap = count(array_intersect($candidate['ids'], $used));
            $value = $candidate['score'] - $overlap * 1.2;
            if ($value > $bestValue) {
                $bestValue = $value;
                $bestIndex = $index;
            }
        }
        if ($bestIndex === null) {
            break;
        }
        $pick = $candidates[$bestIndex];
        unset($candidates[$bestIndex]);
        $candidates = array_values($candidates);

        $used = array_merge($used, $pick['ids']);
        $chosen[] = [
            'items' => $pick['items'],
            'score' => round($pick['score'], 3),
            'reasons' => outfit_reasons($pick['items'], $pick['parts'], $today, $season),
        ];
    }

    return $chosen;
}

/**
 * Alasan singkat dalam bahasa Indonesia, supaya pengguna paham kenapa
 * kombinasi ini yang muncul.
 *
 * @return array<int, string>
 */
function outfit_reasons(array $items, array $parts, string $today, string $season): array
{
    $reasons = [];

    // Pakaian yang paling lama menganggur di set ini.
    $oldest = null;
    $oldestDays = -1;
    foreach ($items as $item) {
        $lastWorn = $item['last_worn'] ?? null;
        if ($lastWorn === null || $lastWorn === '') {
            $oldest = $item;
            $oldestDays = PHP_INT_MAX;
            break;
        }
        $days = (int) floor((strtotime($today) - strtotime($lastWorn)) / 86400);
        if ($days > $oldestDays) {
            $oldestDays = $days;
            $oldest = $item;
        }
    }
    // Teks dikembalikan apa adanya, tanpa escape. Pemberian escape adalah
    // urusan halaman yang menampilkannya, bukan urusan mesin ini.
    if ($oldest !== null) {
        $reasons[] = $oldestDays === PHP_INT_MAX
            ? $oldest['name'] . ' belum pernah dipakai'
            : $oldest['name'] . ' sudah ' . $oldestDays . ' hari tidak dipakai';
    }

    if (!empty($parts['harmonyColor'])) {
        $reasons[] = 'Warna ' . strtolower((string) $parts['harmonyColor'])
            . ' muncul di dua pakaian, jadi tampilannya terikat';
    }

    if ($parts['color'] >= 1.0) {
        $reasons[] = 'Semua warnanya netral, aman dipadukan';
    } elseif ($parts['color'] >= 0.8) {
        $reasons[] = 'Satu warna menonjol di antara warna netral';
    } else {
        $reasons[] = 'Dua warna mencolok sekaligus, berani';
    }

    $matching = array_filter($items, fn($i) => ($i['season'] ?? '') === $season);
    if ($matching) {
        $reasons[] = 'Ada pakaian khusus musim ' . strtolower($season);
    }

    return $reasons;
}
