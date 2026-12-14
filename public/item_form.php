<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$userId = require_login();
$pdo = db();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$categoryIds = array_map(fn($c) => (int) $c['id'], $categories);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$item = [
    'id' => 0, 'name' => '', 'brand' => '', 'color' => '', 'color_accent' => '',
    'season' => SEASONS[0], 'category_id' => 0, 'image' => null,
];

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    $found = $stmt->fetch();
    if (!$found) {
        http_response_code(404);
        exit('Pakaian tidak ditemukan.');
    }
    $item = $found;
}

// Warna yang tersimpan sebelum form diproses. Dipakai agar pakaian lama
// yang warnanya belum ada di palet tidak terhapus diam-diam saat disimpan.
$originalColor = trim((string) ($item['color'] ?? ''));

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $item['name'] = trim((string) ($_POST['name'] ?? ''));
    $item['brand'] = trim((string) ($_POST['brand'] ?? ''));
    $item['color'] = trim((string) ($_POST['color'] ?? ''));
    $item['color_accent'] = trim((string) ($_POST['color_accent'] ?? ''));
    $item['season'] = (string) ($_POST['season'] ?? '');
    $item['category_id'] = (int) ($_POST['category_id'] ?? 0);

    $name = $item['name'];
    if ($name === '' || mb_strlen($name) > 120) {
        $errors[] = 'Nama pakaian wajib diisi (maks 120 karakter).';
    }
    if (!in_array($item['category_id'], $categoryIds, true)) {
        $errors[] = 'Pilih kategori yang valid.';
    }
    // Warna hanya boleh kosong atau salah satu nama di palet. Nilai kiriman
    // dicocokkan ulang di sini, jadi tidak percaya begitu saja pada form.
    if ($item['color'] !== '') {
        $canonical = color_canonical($item['color']);
        if ($canonical !== null) {
            $item['color'] = $canonical;
        } elseif ($item['color'] !== $originalColor) {
            // Hanya nilai lama milik pakaian ini sendiri yang boleh lolos
            // di luar palet; kiriman lain ditolak.
            $errors[] = 'Pilih warna dari daftar yang tersedia.';
        }
    }

    // Warna pendukung wajib dari palet. Kalau sama dengan warna utama,
    // dikosongkan saja karena tidak menambah informasi apa pun.
    if ($item['color_accent'] !== '') {
        $accent = color_canonical($item['color_accent']);
        if ($accent === null) {
            $errors[] = 'Pilih warna pendukung dari daftar yang tersedia.';
        } elseif ($accent === color_canonical($item['color'])) {
            $item['color_accent'] = '';
        } else {
            $item['color_accent'] = $accent;
        }
    }
    if (!in_array($item['season'], SEASONS, true)) {
        $errors[] = 'Pilih musim yang valid.';
    }

    $newImage = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        [$newImage, $uploadError] = save_upload($_FILES['image']);
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        }
    }

    if (!$errors) {
        if ($id > 0) {
            $image = $newImage ?? $item['image'];
            // price dan purchased_at sengaja tidak disentuh, supaya data lama tetap utuh.
            $pdo->prepare(
                'UPDATE items SET name = ?, brand = ?, color = ?, color_accent = ?,
                                  season = ?, category_id = ?, image = ?
                 WHERE id = ? AND user_id = ?'
            )->execute([
                $name, $item['brand'] ?: null, $item['color'] ?: null,
                $item['color_accent'] ?: null, $item['season'],
                $item['category_id'], $image, $id, $userId,
            ]);
            if ($newImage !== null && $item['image'] !== null) {
                delete_image($item['image']);
            }
            flash_set('Pakaian diperbarui.');
        } else {
            $pdo->prepare(
                'INSERT INTO items (user_id, name, brand, color, color_accent, season, category_id, image)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $userId, $name, $item['brand'] ?: null, $item['color'] ?: null,
                $item['color_accent'] ?: null, $item['season'], $item['category_id'], $newImage,
            ]);
            flash_set('Pakaian ditambahkan.');
        }
        redirect('index.php');
    }
}

render_header($id > 0 ? 'Edit pakaian' : 'Tambah pakaian');
?>
<form class="panel rv" method="post" enctype="multipart/form-data">
  <h1><?= $id > 0 ? 'Edit pakaian' : 'Tambah pakaian' ?></h1>
  <?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>

  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">

  <label>Nama pakaian
    <input type="text" name="name" value="<?= e($item['name']) ?>" required maxlength="120">
  </label>

  <div class="row">
    <label>Kategori
      <select name="category_id" required>
        <option value="">Pilih...</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (int) $item['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Musim
      <select name="season">
        <?php foreach (SEASONS as $s): ?>
          <option <?= $item['season'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <label>Merek <input type="text" name="brand" value="<?= e($item['brand']) ?>" maxlength="80"></label>

  <?php
  // Warna lama yang diketik bebas tidak ada di palet; tawarkan penggantinya,
  // tapi tetap sediakan pilihan untuk membiarkannya supaya tidak hilang
  // hanya karena pakaian ini diubah bagian lain.
  $picked = color_canonical($item['color']);
  $legacy = ($item['color'] !== '' && $picked === null) ? $item['color'] : null;
  ?>
  <fieldset class="palette">
    <legend>Warna utama</legend>

    <?php if ($legacy !== null): ?>
      <p class="palette-note">
        Warna lama <strong><?= e($legacy) ?></strong> belum ada di daftar.
        Pilih penggantinya agar terbaca mesin rekomendasi.
      </p>
    <?php endif; ?>

    <?php render_color_palette('color', $picked, $legacy, 'Tidak diisi'); ?>
  </fieldset>

  <fieldset class="palette">
    <legend>Warna pendukung</legend>
    <p class="palette-note">
      Isi hanya kalau pakaiannya punya warna kedua yang jelas, misalnya celana
      coklat beraksen krem. Pakaian yang warnanya benar-benar ramai seperti
      batik atau floral cukup pilih <strong>Motif</strong> sebagai warna utama.
    </p>
    <?php render_color_palette('color_accent', color_canonical($item['color_accent'] ?? ''), null, 'Tidak ada'); ?>
  </fieldset>

  <label>Foto (JPG, PNG, atau WEBP)
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
  </label>
  <?php if ($item['image']): ?>
    <p class="muted">Foto saat ini:</p>
    <img class="preview" src="uploads/<?= e($item['image']) ?>" alt="">
  <?php endif; ?>

  <div class="form-actions">
    <button type="submit">Simpan</button>
    <a class="ghost-link" href="index.php">Batal</a>
  </div>
</form>
<?php render_footer();
