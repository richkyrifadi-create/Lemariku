<?php
declare(strict_types=1);

/**
 * Atribut karakteristik pakaian (Wardrobe Intelligence, Phase 1).
 *
 * Warna sengaja TIDAK diletakkan di sini. Warna utama dan warna pendukung
 * tetap diurus src/colors.php dengan palet yang sudah ada, dan berkas ini
 * tidak mengubah apa pun di sana.
 *
 * Aturan pokok: NULL berarti "belum ditentukan", bukan "biasa saja".
 * Pakaian lama tidak boleh otomatis dianggap punya karakteristik tertentu,
 * jadi nilai bawaan hanya dipakai saat MEMBACA, tidak pernah saat menyimpan.
 */

/** Tingkat kerapian. Kunci angka ini yang tersimpan di basis data. */
const ITEM_FORMALITY = [
    1 => 'Relaxed',
    2 => 'Medium',
    3 => 'Neat',
];

const ITEM_STYLES = [
    'Casual', 'Vintage', 'Streetwear', 'Smart Casual',
    'Minimalist', 'Formal', 'Sporty', 'Other',
];

const ITEM_FITS = ['Slim', 'Regular', 'Relaxed', 'Oversized'];

const ITEM_PATTERNS = ['Plain', 'Striped', 'Checked', 'Graphic', 'Printed', 'Other'];

/**
 * Nilai anggapan saat atribut belum ditentukan. Dipakai hanya oleh pembaca
 * seperti mesin rekomendasi, supaya pakaian lama tetap bisa dinilai tanpa
 * memaksa pengguna mengisi ulang seluruh lemari.
 */
const ITEM_FORMALITY_FALLBACK = 2;
const ITEM_FIT_FALLBACK = 'Regular';
const ITEM_PATTERN_FALLBACK = 'Plain';

/** Teks yang ditampilkan saat sebuah atribut belum diisi. */
const ATTR_UNSET_LABEL = 'Belum ditentukan';

/**
 * Peta kategori ke slot outfit.
 *
 * Diletakkan di sini, bukan di mesin rekomendasi, karena Style Engine dan
 * Rotation Engine sama-sama membutuhkannya sementara keduanya tidak boleh
 * saling memanggil. outfit_slot_of() di outfit_engine.php meneruskan ke
 * fungsi ini, jadi pemanggil lama tidak perlu diubah.
 *
 * Kategori di luar daftar ini mengembalikan null dan diabaikan mesin.
 */
function item_slot_of(string $categoryName): ?string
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
 * Validasi tingkat kerapian dari kiriman form.
 * Mengembalikan 1, 2, 3, atau null bila kosong.
 *
 * @throws InvalidArgumentException bila nilainya di luar daftar
 */
function attr_formality(mixed $raw): ?int
{
    $text = trim((string) ($raw ?? ''));
    if ($text === '') {
        return null;
    }
    if (!ctype_digit($text)) {
        throw new InvalidArgumentException('Tingkat kerapian tidak dikenal.');
    }
    $value = (int) $text;
    if (!array_key_exists($value, ITEM_FORMALITY)) {
        throw new InvalidArgumentException('Tingkat kerapian tidak dikenal.');
    }
    return $value;
}

/**
 * Validasi nilai atribut teks terhadap daftar yang diizinkan (whitelist).
 * Pencocokan mengabaikan besar kecil huruf, lalu dikembalikan dalam ejaan resmi.
 *
 * @param array<int, string> $allowed
 * @throws InvalidArgumentException bila nilainya di luar daftar
 */
function attr_pick(mixed $raw, array $allowed, string $label): ?string
{
    $text = trim((string) ($raw ?? ''));
    if ($text === '') {
        return null;
    }
    foreach ($allowed as $option) {
        if (strcasecmp($option, $text) === 0) {
            return $option;
        }
    }
    throw new InvalidArgumentException("Pilih $label dari daftar yang tersedia.");
}

/**
 * Tingkat kerapian untuk keperluan membaca: nilai asli bila ada,
 * selain itu nilai anggapan. Tidak pernah dipakai saat menyimpan.
 */
function item_formality_value(?int $stored): int
{
    return $stored ?? ITEM_FORMALITY_FALLBACK;
}

/**
 * Benarkah atribut ini sudah ditentukan pengguna, bukan hasil anggapan.
 */
function attr_is_set(mixed $stored): bool
{
    return $stored !== null && trim((string) $stored) !== '';
}

/**
 * Label siap tampil untuk tingkat kerapian.
 */
function attr_formality_label(?int $stored): string
{
    if ($stored === null || !array_key_exists($stored, ITEM_FORMALITY)) {
        return ATTR_UNSET_LABEL;
    }
    return $stored . ' · ' . ITEM_FORMALITY[$stored];
}

/**
 * Label siap tampil untuk atribut teks.
 */
function attr_label(mixed $stored): string
{
    return attr_is_set($stored) ? (string) $stored : ATTR_UNSET_LABEL;
}
