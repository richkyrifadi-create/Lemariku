<?php
declare(strict_types=1);

/**
 * Satu-satunya tempat kueri pakaian ditulis.
 *
 * Sebelumnya kueri yang hampir sama tersebar di index.php dan outfit.php,
 * sehingga menambah satu kolom berarti menyunting beberapa berkas. Keduanya
 * kini memanggil wardrobe_list().
 *
 * Setiap fungsi menerima PDO lewat argumen, bukan memanggil db() sendiri.
 * Dengan begitu pengujian bisa menjalankannya memakai SQLite sementara,
 * tanpa perlu MySQL yang berjalan.
 *
 * Seluruh kueri memakai prepared statement dan selalu menyaring user_id.
 */

require_once __DIR__ . '/attributes.php';

/**
 * Daftar kolom yang dibaca untuk satu pakaian, dipakai bersama oleh
 * halaman lemari dan halaman rekomendasi.
 */
function wardrobe_select_columns(): string
{
    return 'i.id, i.name, i.brand, i.color, i.color_accent, i.season,
            i.formality, i.style, i.fit, i.`pattern`,
            i.price, i.image, i.is_laundry,
            DATE(i.created_at) AS created_on,
            c.name AS category_name,
            COUNT(w.id) AS wear_count,
            MAX(w.worn_on) AS last_worn';
}

/**
 * Pakaian milik satu pengguna, lengkap dengan kategori dan ringkasan
 * riwayat pemakaiannya.
 *
 * @param array{q?: string, category_id?: int} $filters
 * @return array<int, array<string, mixed>>
 */
function wardrobe_list(PDO $pdo, int $userId, array $filters = []): array
{
    $sql = 'SELECT ' . wardrobe_select_columns() . '
            FROM items i
            JOIN categories c ON c.id = i.category_id
            LEFT JOIN wear_logs w ON w.item_id = i.id
            WHERE i.user_id = ?';
    $params = [$userId];

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        // % dan _ di-escape supaya pencarian "%" tidak mencocokkan seisi lemari.
        // Karakter pelolos sengaja "!", bukan backslash: MySQL dan SQLite
        // memperlakukan backslash di dalam string secara berbeda, sedangkan
        // "!" berarti sama persis di keduanya.
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $sql .= " AND (i.name LIKE ? ESCAPE '!'
                    OR i.brand LIKE ? ESCAPE '!'
                    OR i.color LIKE ? ESCAPE '!')";
        array_push($params, $like, $like, $like);
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $sql .= ' AND i.category_id = ?';
        $params[] = $categoryId;
    }

    $sql .= ' GROUP BY i.id ORDER BY i.name';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Satu pakaian milik pengguna ini. null bila tidak ada atau bukan miliknya.
 *
 * @return array<string, mixed>|null
 */
function wardrobe_find(PDO $pdo, int $userId, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Kombinasi pakaian yang dipakai bersamaan sejak tanggal tertentu,
 * dikelompokkan per tanggal.
 *
 * @return array<int, array<int, int>>
 */
function wardrobe_recent_combos(PDO $pdo, int $userId, string $since): array
{
    $stmt = $pdo->prepare(
        'SELECT w.worn_on, w.item_id
         FROM wear_logs w
         JOIN items i ON i.id = w.item_id
         WHERE i.user_id = ? AND w.worn_on >= ?'
    );
    $stmt->execute([$userId, $since]);

    $byDate = [];
    foreach ($stmt->fetchAll() as $row) {
        $byDate[$row['worn_on']][] = (int) $row['item_id'];
    }
    return array_values($byDate);
}

/**
 * Daftar kategori, dipakai bersama semua pengguna.
 *
 * @return array<int, array<string, mixed>>
 */
function wardrobe_categories(PDO $pdo): array
{
    return $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
}

/**
 * Kolom yang boleh ditulis, beserta urutannya. Dipakai oleh simpan dan ubah
 * supaya keduanya tidak bisa menyimpang satu sama lain.
 *
 * @return array<int, string>
 */
function wardrobe_writable_fields(): array
{
    return ['name', 'brand', 'color', 'color_accent', 'season',
            'formality', 'style', 'fit', 'pattern', 'category_id', 'image'];
}

/**
 * Ambil nilai kolom yang boleh ditulis dari data yang sudah divalidasi.
 * Nilai yang tidak dikirim bernilai null, artinya belum ditentukan.
 *
 * @param array<string, mixed> $data
 * @return array<int, mixed>
 */
function wardrobe_values(array $data): array
{
    $values = [];
    foreach (wardrobe_writable_fields() as $field) {
        $value = $data[$field] ?? null;
        if (is_string($value) && trim($value) === '') {
            $value = null;
        }
        $values[] = $value;
    }
    return $values;
}

/**
 * Simpan pakaian baru. Mengembalikan id barunya.
 *
 * @param array<string, mixed> $data sudah divalidasi pemanggil
 */
function wardrobe_create(PDO $pdo, int $userId, array $data): int
{
    $fields = wardrobe_writable_fields();
    $columns = implode(', ', array_map(fn($f) => $f === 'pattern' ? '`pattern`' : $f, $fields));
    $holders = implode(', ', array_fill(0, count($fields), '?'));

    $stmt = $pdo->prepare("INSERT INTO items (user_id, $columns) VALUES (?, $holders)");
    $stmt->execute(array_merge([$userId], wardrobe_values($data)));
    return (int) $pdo->lastInsertId();
}

/**
 * Ubah pakaian milik pengguna ini. Mengembalikan true bila ada baris berubah.
 *
 * price dan purchased_at sengaja tidak disentuh, supaya nilai lama yang
 * pernah diisi sebelum field harga dihapus dari form tetap utuh.
 *
 * @param array<string, mixed> $data sudah divalidasi pemanggil
 */
function wardrobe_update(PDO $pdo, int $userId, int $id, array $data): bool
{
    $assignments = implode(', ', array_map(
        fn($f) => ($f === 'pattern' ? '`pattern`' : $f) . ' = ?',
        wardrobe_writable_fields()
    ));

    $stmt = $pdo->prepare("UPDATE items SET $assignments WHERE id = ? AND user_id = ?");
    $stmt->execute(array_merge(wardrobe_values($data), [$id, $userId]));
    return $stmt->rowCount() > 0;
}
