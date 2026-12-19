<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$id = (int)($_GET['id'] ?? 0);
$isAdmin = !empty($_SESSION['admin']);
$st = db()->prepare('SELECT p.*, c.name_ar AS cat_name, c.slug AS cat_slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=?');
$st->execute([$id]); $p = $st->fetch();
// المنتج المخفي بيتشاف للإدارة بس (معاينة قبل النشر)
if ($p && !$p['is_active'] && !$isAdmin) { $p = null; }
$gallery = [];
if ($p) {
  if (!empty($p['image'])) $gallery[] = $p['image'];
  $g = db()->prepare('SELECT image FROM product_images WHERE product_id=? ORDER BY sort, id');
  $g->execute([$p['id']]);
  foreach ($g->fetchAll() as $row) {
    if ($row['image'] && !in_array($row['image'], $gallery, true)) $gallery[] = $row['image'];
  }
}
$pageTitle = $p ? $p['name_ar'] : 'المنتج غير موجود';
require __DIR__ . '/includes/header.php';
if (!$p) { http_response_code(404); echo '<p class="muted">المنتج ده مش متاح.</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$mainImg = $gallery ? $gallery[0] : null;
?>
<a class="crumb" href="category.php?slug=<?= esc($p['cat_slug']) ?>">← <?= esc($p['cat_name']) ?></a>
<?php if (!$p['is_active']): ?><div class="preview-note">معاينة إدارية: المنتج ده مخفي عن المتجر لحد ما تحبه.</div><?php endif; ?>
<div class="product-page">
  <div class="p-img">
    <img id="pimg" src="<?= esc(product_image($mainImg)) ?>" alt="<?= esc($p['name_ar']) ?>">
    <?php if (count($gallery) > 1): ?>
    <div class="thumbs">
      <?php foreach ($gallery as $i => $gi): $u = product_image($gi); ?>
        <button type="button" class="thumb<?= $i === 0 ? ' on' : '' ?>" data-src="<?= esc($u) ?>" aria-label="صورة <?= $i + 1 ?>"><img src="<?= esc($u) ?>" alt=""></button>
      <?php endforeach; ?>
    </div>
    <script>
    (function () {
      var thumbs = document.querySelectorAll('.thumb');
      for (var i = 0; i < thumbs.length; i++) {
        thumbs[i].addEventListener('click', function () {
          document.getElementById('pimg').src = this.getAttribute('data-src');
          for (var j = 0; j < thumbs.length; j++) { thumbs[j].className = 'thumb'; }
          this.className = 'thumb on';
        });
      }
    })();
    </script>
    <?php endif; ?>
  </div>
  <div class="p-info">
    <h1><?= esc($p['name_ar']) ?></h1>
    <?php if (!empty($p['sku'])): ?><p class="sku">كود المنتج: <?= esc($p['sku']) ?></p><?php endif; ?>
    <?php $op = offer_price_of($p); $showOffer = $op !== null && (($_GET['o'] ?? '') === '1');
          $unit = $showOffer ? $op : (float)$p['price']; $struck = old_price_of($p); ?>
    <?php if (!empty($p['is_offer'])): ?><p class="offer-line"><?= $showOffer ? 'سعر العرض' : 'عرض' ?></p><?php endif; ?>
    <p class="price big"><?= money($unit) ?><?php if ($struck && ($showOffer || $op === null)): ?> <span class="old-price"><?= money($struck) ?></span><?php endif; ?></p>
    <p><?= nl2br(esc($p['desc_ar'])) ?></p>
    <form method="post" action="cart.php" class="add-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <input type="hidden" name="price" value="<?= number_format((float)$unit, 2, '.', '') ?>">
      <label>الكمية <input type="number" name="qty" value="1" min="1" max="20"></label>
      <button class="btn primary">أضف للسلة</button>
    </form>
    <a class="btn ghost" target="_blank" rel="noopener" href="<?= esc(wa_link('مرحبًا، عايز أستفسر عن: ' . $p['name_ar'])) ?>">اسأل على واتساب</a>
    <p class="muted small">الدفع كاش عند الاستلام أو فودافون كاش على <?= esc(setting('vodafone')) ?>.</p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
