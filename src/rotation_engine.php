<?php
declare(strict_types=1);

/**
 * Rotation Engine — menilai pemerataan pemakaian lemari (Phase 2).
 *
 * Menjawab pertanyaan yang berbeda dari Style Engine: dari sisi pemakaian,
 * sebaiknya pakai yang mana hari ini? Sama sekali tidak peduli apakah
 * warnanya cocok; itu urusan Style Engine.
 *
 * Seluruh fungsi murni: tidak menyentuh basis data, sesi, maupun $_POST.
 * Riwayat pemakaian masuk sebagai argumen biasa.
 *
 * KETERBATASAN DATA YANG PERLU DIAKUI TERUS TERANG.
 * Aplikasi ini tidak menyimpan kombinasi outfit. Yang tersimpan di wear_logs
 * adalah pasangan item_id dan tanggal, satu baris per pakaian. Jadi "dipakai
 * bersamaan" di sini sebenarnya berarti "dicatat pada tanggal yang sama" —
 * sebuah pendekatan, bukan fakta. Kalau pemakaian dicatat tidak lengkap atau
 * baju diganti di tengah hari, perkiraannya meleset. Tidak ada riwayat outfit
 * yang dikarang dari data ini; yang dipakai hanya apa yang benar-benar
 * tercatat, dan batasnya disebutkan supaya tidak disalahartikan.
 */

require_once __DIR__ . '/attributes.php';

/** Batas atas kesegaran. Menganggur dua tahun tidak boleh mengalahkan segalanya. */
const ROTATION_FRESH_CAP_DAYS = 90;

/** Jendela hari untuk menghitung seberapa sering sebuah pakaian dipakai. */
const ROTATION_USAGE_WINDOW_DAYS = 60;

/** Hari istirahat sebelum sebuah pakaian ditawarkan lagi. */
const ROTATION_REST_DAYS = 2;

/**
 * Slot yang dikecualikan dari masa istirahat. Orang memang memakai sepatu
 * yang sama berhari-hari, dan memaksanya berotasi justru terasa aneh.
 */
const ROTATION_REST_EXEMPT_SLOTS = ['shoes', 'accessory'];

/**
 * Jumlah minimum pakaian tersedia dalam satu slot sebelum masa istirahat
 * diberlakukan. Di lemari kecil, menyaring yang dipakai kemarin memotong
 * terlalu banyak pilihan.
 */
const ROTATION_REST_MIN_CHOICES = 4;

/**
 * Jumlah minimum catatan pemakaian sebelum statistik frekuensi dipercaya.
 * Rata-rata dari tiga catatan bukan rata-rata yang berarti.
 */
const ROTATION_MIN_HISTORY = 8;

/** Bobot antar-aspek di dalam Rotation Score, terkumpul di satu tempat. */
const ROTATION_WEIGHTS = [
    'freshness'   => 0.45,
    'utilization' => 0.35,
    'repetition'  => 0.20,
];

/**
 * Kesegaran satu pakaian, 0 sampai 1. Makin lama tidak dipakai makin tinggi.
 *
 * Belum pernah dipakai bernilai penuh. Itu pilihan yang disengaja: pakaian
 * yang dibeli lalu tidak pernah disentuh justru yang paling perlu didorong.
 */
function rotation_freshness(?string $lastWorn, string $today): float
{
    if ($lastWorn === null || $lastWorn === '') {
        return 1.0;
    }
    $days = (int) floor((strtotime($today) - strtotime($lastWorn)) / 86400);
    if ($days <= 0) {
        return 0.0;
    }
    return min(1.0, $days / ROTATION_FRESH_CAP_DAYS);
}

/**
 * Berapa hari sejak sebuah pakaian terakhir dipakai.
 * null berarti belum pernah dipakai sama sekali.
 */
function rotation_days_since(?string $lastWorn, string $today): ?int
{
    if ($lastWorn === null || $lastWorn === '') {
        return null;
    }

    // Hanya tanggal berbentuk YYYY-MM-DD yang diterima. Tanpa pemeriksaan
    // ini, string seperti "0" tetap diterima strtotime() dan menghasilkan
    // tanggal tahun 1970 yang terlihat masuk akal, sehingga kesalahan data
    // berubah jadi perhitungan yang salah diam-diam.
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastWorn)) {
        return null;
    }

    $worn = strtotime($lastWorn);
    $now = strtotime($today);
    if ($worn === false || $now === false) {
        return null;
    }

    return (int) floor(($now - $worn) / 86400);
}

/**
 * Apakah sebuah pakaian sedang istirahat dan tidak ditawarkan hari ini.
 *
 * Ini penyaring, bukan penalti skor. Penalti bisa dikalahkan komponen lain,
 * dan hasilnya kaos yang sama muncul tiga hari berturut-turut.
 *
 * @param int $choicesInSlot banyaknya pakaian tersedia di slot yang sama
 */
function rotation_is_resting(array $item, string $today, int $choicesInSlot): bool
{
    $slot = item_slot_of((string) ($item['category_name'] ?? ''));

    if ($slot !== null && in_array($slot, ROTATION_REST_EXEMPT_SLOTS, true)) {
        return false;
    }
    if ($choicesInSlot < ROTATION_REST_MIN_CHOICES) {
        return false;
    }

    $days = rotation_days_since($item['last_worn'] ?? null, $today);
    return $days !== null && $days < ROTATION_REST_DAYS;
}

/**
 * Pemerataan pemakaian satu pakaian, 0 sampai 1.
 *
 * Membandingkan frekuensi pemakaian pakaian ini dengan rata-rata lemari.
 * Yang terpakai jauh di atas rata-rata ditekan, yang jarang didorong naik.
 * Jadi kaos yang dipakai 12 kali bulan ini tidak terus menang hanya karena
 * kebetulan dua hari belum dipakai.
 *
 * Mengembalikan null kalau riwayatnya masih terlalu sedikit untuk dipercaya.
 */
function rotation_utilization(int $wearCount, float $averageWearCount, int $historySize): ?float
{
    if ($historySize < ROTATION_MIN_HISTORY) {
        return null;
    }
    if ($averageWearCount <= 0.0) {
        return 1.0;
    }

    $ratio = $wearCount / $averageWearCount;

    // Rasio 0 berarti belum pernah dipakai sama sekali, nilainya penuh.
    // Rasio 1 berarti persis rata-rata. Di atas 2 kali rata-rata ditekan
    // mendekati nol, tapi tidak pernah negatif.
    if ($ratio <= 0.0) {
        return 1.0;
    }
    return max(0.0, min(1.0, 1.0 - ($ratio - 1.0) / 2.0));
}

/**
 * Rata-rata jumlah pemakaian seluruh lemari yang tersedia.
 */
function rotation_average_wear(array $items): float
{
    if (!$items) {
        return 0.0;
    }
    $total = 0;
    foreach ($items as $item) {
        $total += (int) ($item['wear_count'] ?? 0);
    }
    return $total / count($items);
}

/**
 * Seberapa mirip sebuah kombinasi dengan yang sudah tercatat belakangan.
 * 0 berarti belum pernah, 1 berarti persis sama dan baru saja.
 *
 * Berbanding lurus dengan berapa potong yang berulang, tidak lagi kasar
 * seperti sebelumnya yang hanya mengenal dua tingkat.
 *
 * @param array<int, array{items: array<int, int>, date: string}> $history
 */
function rotation_repetition(array $itemIds, array $history, string $today): float
{
    if (!$itemIds || !$history) {
        return 0.0;
    }

    $worst = 0.0;
    foreach ($history as $entry) {
        $past = $entry['items'] ?? [];
        if (!$past) {
            continue;
        }

        $overlap = count(array_intersect($itemIds, $past));
        if ($overlap === 0) {
            continue;
        }

        // Bagian kombinasi yang berulang, dihitung terhadap set yang lebih besar
        // supaya outfit tiga potong yang berbagi dua potong tidak dianggap sama
        // persis dengan outfit dua potong yang berbagi dua potong.
        $share = $overlap / max(count($itemIds), count($past));

        // Pengulangan yang baru terjadi lebih mengganggu daripada yang lama.
        // Tanggal yang tidak terbaca diperlakukan sebagai sangat lama, yaitu
        // tidak menghukum: lebih baik melewatkan satu penalti daripada
        // menghukum kombinasi karena data yang tidak bisa dipercaya.
        $days = rotation_days_since($entry['date'] ?? null, $today) ?? 999;
        $recency = max(0.0, 1.0 - $days / 14);

        $worst = max($worst, $share * $recency);
    }

    return min(1.0, $worst);
}

/**
 * Skor rotasi untuk satu kombinasi, 0 sampai 1. Makin tinggi makin layak
 * dipakai hari ini dari sisi pemerataan.
 *
 * @param array<int, array<string, mixed>> $items pakaian dalam kombinasi ini
 * @param array<string, mixed> $context today, history, average_wear, history_size
 * @return array{score: float, confidence: float, parts: array, notes: array<int, string>}
 */
function rotation_score(array $items, array $context = []): array
{
    $today = (string) ($context['today'] ?? date('Y-m-d'));
    $history = (array) ($context['history'] ?? []);
    $average = (float) ($context['average_wear'] ?? 0.0);
    $historySize = (int) ($context['history_size'] ?? 0);

    if (!$items) {
        return ['score' => 0.0, 'confidence' => 0.0, 'parts' => [], 'notes' => []];
    }

    // Kesegaran: rata-rata seluruh pakaian dalam kombinasi.
    $freshness = 0.0;
    foreach ($items as $item) {
        $freshness += rotation_freshness($item['last_worn'] ?? null, $today);
    }
    $freshness /= count($items);

    // Pemerataan: rata-rata dari pakaian yang riwayatnya cukup untuk dinilai.
    $utilSum = 0.0;
    $utilCount = 0;
    foreach ($items as $item) {
        $value = rotation_utilization(
            (int) ($item['wear_count'] ?? 0),
            $average,
            $historySize
        );
        if ($value !== null) {
            $utilSum += $value;
            $utilCount++;
        }
    }
    $utilization = $utilCount > 0 ? $utilSum / $utilCount : null;

    $ids = array_map(fn($i) => (int) ($i['id'] ?? 0), $items);
    $repetition = rotation_repetition($ids, $history, $today);

    // Aspek yang tidak bisa dinilai dikeluarkan, bobotnya dibagikan ke sisanya.
    $weighted = ROTATION_WEIGHTS['freshness'] * $freshness
              + ROTATION_WEIGHTS['repetition'] * (1.0 - $repetition);
    $weightUsed = ROTATION_WEIGHTS['freshness'] + ROTATION_WEIGHTS['repetition'];

    if ($utilization !== null) {
        $weighted += ROTATION_WEIGHTS['utilization'] * $utilization;
        $weightUsed += ROTATION_WEIGHTS['utilization'];
    }

    $score = $weighted / $weightUsed;

    $notes = [];
    $oldest = rotation_oldest($items, $today);
    if ($oldest !== null) {
        $notes[] = $oldest['days'] === null
            ? $oldest['name'] . ' belum pernah dipakai'
            : $oldest['name'] . ' sudah ' . $oldest['days'] . ' hari tidak dipakai';
    }
    if ($repetition >= 0.5) {
        $notes[] = 'Mirip dengan kombinasi yang baru saja dipakai';
    }
    if ($utilization === null) {
        $notes[] = 'Riwayat pemakaian belum cukup untuk menilai pemerataan';
    } elseif ($utilization >= 0.75) {
        $notes[] = 'Pakaian di sini termasuk jarang terpakai';
    }

    return [
        'score' => $score,
        'confidence' => $utilization === null ? 0.6 : 1.0,
        'parts' => [
            'freshness' => $freshness,
            'utilization' => $utilization,
            'repetition' => $repetition,
        ],
        'notes' => $notes,
    ];
}

/**
 * Pakaian yang paling lama menganggur di dalam satu kombinasi.
 *
 * @return array{name: string, days: ?int}|null
 */
function rotation_oldest(array $items, string $today): ?array
{
    $best = null;
    $bestDays = -1;

    foreach ($items as $item) {
        $days = rotation_days_since($item['last_worn'] ?? null, $today);
        if ($days === null) {
            return ['name' => (string) ($item['name'] ?? ''), 'days' => null];
        }
        if ($days > $bestDays) {
            $bestDays = $days;
            $best = $item;
        }
    }

    return $best === null
        ? null
        : ['name' => (string) ($best['name'] ?? ''), 'days' => $bestDays];
}

/**
 * Ubah riwayat mentah per tanggal menjadi bentuk yang dipakai mesin ini.
 *
 * Masukan berasal dari wardrobe_recent_combos(), yang mengelompokkan
 * wear_logs berdasarkan tanggal. Lihat catatan keterbatasan di kepala
 * berkas: tanggal yang sama adalah pendekatan untuk "dipakai bersamaan",
 * bukan catatan outfit yang sesungguhnya.
 *
 * @param array<string, array<int, int>> $byDate tanggal => daftar item_id
 * @return array<int, array{items: array<int, int>, date: string}>
 */
function rotation_history_from_wear_logs(array $byDate): array
{
    $history = [];
    foreach ($byDate as $date => $ids) {
        $history[] = ['items' => array_map('intval', $ids), 'date' => (string) $date];
    }
    return $history;
}
