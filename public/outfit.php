<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/wardrobe_repository.php';
require __DIR__ . '/../src/outfit_engine.php';
require __DIR__ . '/../src/layout.php';

$userId = require_login();
$pdo = db();

// Tombol "Acak ulang" cuma menggeser pemecah seri, tidak mengubah skor.
$seed = max(0, min(999, (int) ($_GET['v'] ?? 0)));

$today = date('Y-m-d');

// 'today' menentukan jendela 60 hari untuk menghitung frekuensi pemakaian.
// Diteruskan secara eksplisit supaya halaman dan mesin memakai tanggal yang
// sama persis, termasuk saat dijalankan lewat pengujian.
$items = wardrobe_list($pdo, $userId, ['today' => $today]);

// Kombinasi yang dipakai bersamaan belakangan, dipakai untuk menghindari
// menyarankan padanan yang itu-itu saja. Kuncinya tanggal, dan tanggal itu
// harus sampai utuh ke Rotation Engine.
$since = date('Y-m-d', strtotime($today . ' -' . OUTFIT_RECENT_DAYS . ' days'));
$recentCombos = wardrobe_recent_combos($pdo, $userId, $since);

$season = outfit_current_season();
$outfits = suggest_outfits($items, [
    'today' => $today,
    'season' => $season,
    'recent_combos' => $recentCombos,
    'seed' => $seed,
], 3);

// Untuk pesan kosong yang menjelaskan apa yang sebenarnya kurang.
$clean = array_filter($items, fn($i) => empty($i['is_laundry']));
$slots = array_count_values(array_filter(
    array_map(fn($i) => outfit_slot_of((string) $i['category_name']), $clean)
));

// Berapa pakaian yang karakteristiknya sudah diisi. Ditampilkan supaya
// hubungan sebab-akibatnya kelihatan: makin lengkap atributnya, makin
// tajam penilaian gayanya.
$withAttributes = 0;
foreach ($items as $item) {
    if (attr_is_set($item['formality'] ?? null) || attr_is_set($item['style'] ?? null)
        || attr_is_set($item['fit'] ?? null) || attr_is_set($item['pattern'] ?? null)) {
        $withAttributes++;
    }
}

render_header('Outfit');
?>
<p class="eyebrow rv">Rekomendasi</p>
<h1 class="page-title rv">Pakai apa hari ini?</h1>
<p class="muted center rv">
  Disusun dari isi lemarimu, musim <?= e(strtolower($season)) ?>, dan pakaian yang sudah lama menganggur.
  Yang sedang dicuci tidak ikut.
</p>

<?php if ($outfits): ?>
  <div class="filters rv">
    <a class="btn-link" href="outfit.php?v=<?= ($seed + 1) % 1000 ?>">Acak ulang</a>
  </div>

  <?php if ($withAttributes < count($items)): ?>
    <p class="muted center rv note-attr">
      <?= (int) $withAttributes ?> dari <?= count($items) ?> pakaian sudah punya karakteristik.
      Makin banyak yang diisi, makin tajam penilaian gayanya.
    </p>
  <?php endif; ?>

  <?php foreach ($outfits as $outfit): ?>
    <section class="outfit rv">
      <div class="section-head">
        <h2><?= e($outfit['kind_label']) ?></h2>
        <span class="count"><?= count($outfit['items']) ?> item</span>
      </div>

      <div class="outfit-items">
        <?php foreach ($outfit['items'] as $item): ?>
          <figure>
            <!-- details/summary: bisa dibuka dengan klik maupun keyboard,
                 dan tetap berfungsi walau JavaScript mati. -->
            <details class="spec">
              <summary>
                <?php if ($item['image']): ?>
                  <img src="uploads/<?= e($item['image']) ?>" alt="" loading="lazy">
                <?php else: ?>
                  <div class="noimg">Tanpa foto</div>
                <?php endif; ?>
                <strong><?= e($item['name']) ?></strong>
                <span class="spec-cat"><?= e($item['category_name']) ?></span>
                <span class="spec-hint">Lihat detail</span>
              </summary>

              <dl class="spec-list">
                <div>
                  <dt>Merek</dt>
                  <dd><?= $item['brand'] ? e($item['brand']) : '—' ?></dd>
                </div>
                <div>
                  <dt>Warna</dt>
                  <dd><?php
                    $warna = array_filter([$item['color'] ?? null, $item['color_accent'] ?? null]);
                    echo $warna ? e(implode(' + ', $warna)) : '—';
                  ?></dd>
                </div>
                <div>
                  <dt>Musim</dt>
                  <dd><?= e($item['season'] ?? 'Semua musim') ?></dd>
                </div>
                <div>
                  <dt>Kerapian</dt>
                  <dd><?= e(attr_formality_label(
                      isset($item['formality']) ? (int) $item['formality'] : null
                  )) ?></dd>
                </div>
                <div>
                  <dt>Gaya</dt>
                  <dd><?= e(attr_label($item['style'] ?? null)) ?></dd>
                </div>
                <div>
                  <dt>Potongan</dt>
                  <dd><?= e(attr_label($item['fit'] ?? null)) ?></dd>
                </div>
                <div>
                  <dt>Motif</dt>
                  <dd><?= e(attr_label($item['pattern'] ?? null)) ?></dd>
                </div>
                <div>
                  <dt>Dipakai</dt>
                  <dd>
                    <?= (int) ($item['wear_count'] ?? 0) ?>x<?php
                    if (!empty($item['last_worn'])) {
                        echo ' · terakhir ' . e(format_date_id((string) $item['last_worn']));
                    } ?>
                  </dd>
                </div>
              </dl>

              <a class="spec-edit" href="item_form.php?id=<?= (int) $item['id'] ?>">Ubah detail</a>
            </details>
          </figure>
        <?php endforeach; ?>
      </div>

      <ul class="outfit-why">
        <?php foreach ($outfit['reasons'] as $reason): ?>
          <li><?= e($reason) ?></li>
        <?php endforeach; ?>
      </ul>

      <details class="judge">
        <summary>Rincian penilaian</summary>
        <dl class="judge-list">
          <?php foreach ($outfit['breakdown'] as $row): ?>
            <div<?= $row['limited'] ? ' class="limited"' : '' ?>>
              <dt><?= e($row['label']) ?></dt>
              <dd>
                <?= e($row['note']) ?>
                <?php if ($row['limited']): ?>
                  <span class="tag">informasi terbatas</span>
                <?php endif; ?>
              </dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </details>
    </section>
  <?php endforeach; ?>

<?php else: ?>
  <div class="panel rv">
    <p class="center">Belum bisa menyusun outfit.</p>
    <p class="muted center">
      <?php if (!$items): ?>
        Lemarimu masih kosong. <a href="item_form.php">Tambah pakaian dulu</a>.
      <?php elseif (empty($slots['top']) && empty($slots['dress'])): ?>
        Tidak ada atasan yang siap pakai. Tambahkan atasan, atau tandai yang sudah dicuci
        di <a href="index.php">halaman Lemari</a>.
      <?php elseif (empty($slots['bottom']) && empty($slots['dress'])): ?>
        Tidak ada bawahan yang siap pakai. Tambahkan bawahan, atau tandai yang sudah dicuci
        di <a href="index.php">halaman Lemari</a>.
      <?php else: ?>
        Kombinasinya belum cukup. Coba tambah pakaian, atau tandai yang sudah dicuci
        di <a href="index.php">halaman Lemari</a>.
      <?php endif; ?>
    </p>
  </div>
<?php endif; ?>
<?php render_footer();
