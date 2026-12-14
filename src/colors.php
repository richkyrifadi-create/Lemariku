<?php
declare(strict_types=1);

/**
 * Palet warna tetap.
 *
 * Sebelumnya warna diketik bebas, sehingga "begie", "coklat dan krem", dan
 * "Hitam" harus ditebak oleh mesin rekomendasi. Sekarang pengguna memilih
 * dari daftar ini, jadi keluarga warnanya pasti, bukan hasil tebakan.
 *
 * family dipakai mesin rekomendasi:
 *   netral  - cocok dengan apa saja
 *   hangat  - merah, oranye, kuning, dan sekitarnya
 *   dingin  - biru, hijau, ungu, dan sekitarnya
 *   motif   - bermotif atau banyak warna, diperlakukan seperti warna mencolok
 *
 * hex hanya untuk contoh warna di form. null berarti digambar lewat CSS.
 */
const COLOR_PALETTE = [
    'Hitam'    => ['family' => 'netral', 'hex' => '#1A1A1A'],
    'Putih'    => ['family' => 'netral', 'hex' => '#F7F5F1'],
    'Abu-abu'  => ['family' => 'netral', 'hex' => '#8C8C8C'],
    'Krem'     => ['family' => 'netral', 'hex' => '#E6DCC6'],
    'Beige'    => ['family' => 'netral', 'hex' => '#D4C1A3'],
    'Coklat'   => ['family' => 'netral', 'hex' => '#6B4A2F'],
    'Khaki'    => ['family' => 'netral', 'hex' => '#9C8B5E'],
    'Navy'     => ['family' => 'netral', 'hex' => '#22304A'],
    'Denim'    => ['family' => 'netral', 'hex' => '#4A6B8A'],

    'Merah'    => ['family' => 'hangat', 'hex' => '#B3342B'],
    'Maroon'   => ['family' => 'hangat', 'hex' => '#6E1F28'],
    'Oranye'   => ['family' => 'hangat', 'hex' => '#D2742B'],
    'Kuning'   => ['family' => 'hangat', 'hex' => '#E0B93E'],
    'Pink'     => ['family' => 'hangat', 'hex' => '#D98FA3'],

    'Biru'     => ['family' => 'dingin', 'hex' => '#2F5FA8'],
    'Hijau'    => ['family' => 'dingin', 'hex' => '#3F6B4A'],
    'Tosca'    => ['family' => 'dingin', 'hex' => '#3E9C96'],
    'Ungu'     => ['family' => 'dingin', 'hex' => '#6B4A8A'],

    'Motif'    => ['family' => 'motif',  'hex' => null],
];

/**
 * Nama warna resmi kalau teksnya ada di palet, selain itu null.
 * Perbandingan mengabaikan besar kecil huruf, jadi "hitam" tetap ketemu.
 */
function color_canonical(?string $raw): ?string
{
    $text = trim((string) $raw);
    if ($text === '') {
        return null;
    }
    foreach (array_keys(COLOR_PALETTE) as $name) {
        if (strcasecmp($name, $text) === 0) {
            return $name;
        }
    }
    return null;
}
