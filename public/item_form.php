<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/wardrobe_repository.php';
require __DIR__ . '/../src/layout.php';

$userId = require_login();
$pdo = db();

$categories = wardrobe_categories($pdo);
$categoryIds = array_map(fn($c) => (int) $c['id'], $categories);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$item = [
    'id' => 0, 'name' => '', 'brand' => '', 'color' => '', 'color_accent' => '',
    'season' => SEASONS[0], 'category_id' => 0, 'image' => null,
    // null, bukan nilai bawaan: atribut yang belum diisi harus tetap terbaca
    // sebagai belum ditentukan, bukan sebagai "biasa saja".
    'formality' => null, 'style' => null, 'fit' => null, 'pattern' => null,
];

if ($id > 0) {
    $found = wardrobe_find($pdo, $userId, $id);
    if ($found === null) {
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

    // Atribut karakteristik: semuanya opsional, dan dicocokkan ulang di server
    // terhadap daftar tetap di src/attributes.php. Kosong berarti NULL.
    foreach ([
        ['formality', fn($v) => attr_formality($v)],
        ['style',     fn($v) => attr_pick($v, ITEM_STYLES, 'gaya')],
        ['fit',       fn($v) => attr_pick($v, ITEM_FITS, 'potongan')],
        ['pattern',   fn($v) => attr_pick($v, ITEM_PATTERNS, 'motif')],
    ] as [$field, $validate]) {
        try {
            $item[$field] = $validate($_POST[$field] ?? null);
        } catch (InvalidArgumentException $exception) {
            $item[$field] = null;
            $errors[] = $exception->getMessage();
        }
    }

    $name = $item['name'];
    if ($name === '' || mb_strlen($name) > 120) {
        $errors[] = 'Nama pakaian wajib diisi (maks 120 karakter).';
    }
    if (mb_strlen($item['brand']) > 80) {
        $errors[] = 'Merek maksimal 80 karakter.';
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

    // Foto baru ditulis ke disk hanya kalau isian lain sudah lolos, supaya
    // form yang gagal tidak meninggalkan foto tanpa pemilik.
    $newImage = null;
    if (!$errors && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        [$newImage, $uploadError] = save_upload($_FILES['image']);
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        }
    }

    if (!$errors) {
        $data = [
            'name' => $name,
            'brand' => $item['brand'],
            'color' => $item['color'],
            'color_accent' => $item['color_accent'],
            'season' => $item['season'],
            'formality' => $item['formality'],
            'style' => $item['style'],
            'fit' => $item['fit'],
            'pattern' => $item['pattern'],
            'category_id' => $item['category_id'],
        ];

        $data['image'] = $newImage ?? $item['image'];
        try {
            if ($id > 0) {
                wardrobe_update($pdo, $userId, $id, $data);
            } else {
                wardrobe_create($pdo, $userId, $data);
            }
        } catch (Throwable $exception) {
            delete_image($newImage);
            throw $exception;
        }

        // Foto lama dibuang setelah data baru benar-benar tersimpan.
        if ($id > 0 && $newImage !== null) {
            delete_image($item['image']);
        }
        flash_set($id > 0 ? 'Pakaian diperbarui.' : 'Pakaian ditambahkan.');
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

  <?php
  // Atribut karakteristik ditaruh dalam <details> yang tertutup secara bawaan,
  // supaya form utama tetap pendek. Dibuka otomatis bila salah satunya sudah
  // terisi, atau bila ada isian yang perlu dibetulkan.
  $adaAtribut = attr_is_set($item['formality'] ?? null) || attr_is_set($item['style'] ?? null)
      || attr_is_set($item['fit'] ?? null) || attr_is_set($item['pattern'] ?? null);
  ?>
  <details class="advanced" <?= $adaAtribut || $errors ? 'open' : '' ?>>
    <summary>Karakteristik pakaian <span>opsional</span></summary>
    <p class="muted">
      Boleh dikosongkan. Yang belum diisi dicatat sebagai belum ditentukan,
      bukan dianggap biasa saja. Mulai fase berikutnya, data ini dipakai mesin
      rekomendasi untuk menilai kecocokan gaya dan kerapian.
    </p>

    <div class="row">
      <label for="formality">Tingkat kerapian
        <select id="formality" name="formality">
          <option value=""><?= e(ATTR_UNSET_LABEL) ?></option>
          <?php foreach (ITEM_FORMALITY as $level => $labelKerapian): ?>
            <option value="<?= $level ?>" <?= (int) ($item['formality'] ?? 0) === $level ? 'selected' : '' ?>>
              <?= $level ?> &middot; <?= e($labelKerapian) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label for="style">Gaya
        <select id="style" name="style">
          <option value=""><?= e(ATTR_UNSET_LABEL) ?></option>
          <?php foreach (ITEM_STYLES as $option): ?>
            <option <?= ($item['style'] ?? null) === $option ? 'selected' : '' ?>><?= e($option) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="row">
      <label for="fit">Potongan
        <select id="fit" name="fit">
          <option value=""><?= e(ATTR_UNSET_LABEL) ?></option>
          <?php foreach (ITEM_FITS as $option): ?>
            <option <?= ($item['fit'] ?? null) === $option ? 'selected' : '' ?>><?= e($option) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label for="pattern">Motif kain
        <select id="pattern" name="pattern">
          <option value=""><?= e(ATTR_UNSET_LABEL) ?></option>
          <?php foreach (ITEM_PATTERNS as $option): ?>
            <option <?= ($item['pattern'] ?? null) === $option ? 'selected' : '' ?>><?= e($option) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
  </details>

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
