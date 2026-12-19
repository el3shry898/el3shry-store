<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'العروض';
require __DIR__ . '/includes/header.php';
$products = db()->query('SELECT * FROM products WHERE is_offer=1 AND is_active=1 ORDER BY id DESC')->fetchAll();
?>
<h1 class="page-title">العروض</h1>
<p class="muted">أي منتج هنا عليه عرض — والشحن مجاني لأي طلب إجمالي منتجاته فوق <?= money(free_ship_threshold()) ?>.</p>
<?php if (!$products): ?>
  <p class="muted">مفيش عروض حاليًا. خليك متابع.</p>
<?php else: ?>
<div class="grid">
  <?php foreach ($products as $p): ?>
    <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
      <span class="offer-badge">عرض</span>
      <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc($p['name_ar']) ?>">
      <div class="p-body"><b><?= esc($p['name_ar']) ?></b><span class="price"><?= money($p['price']) ?></span><?php $op = old_price_of($p); if ($op): ?><span class="old-price"><?= money($op) ?></span><?php endif; ?></div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
