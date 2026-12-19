<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT p.*, c.name_ar AS cat_name, c.slug AS cat_slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.is_active=1');
$st->execute([$id]); $p = $st->fetch();
$pageTitle = $p ? $p['name_ar'] : 'المنتج غير موجود';
require __DIR__ . '/includes/header.php';
if (!$p) { http_response_code(404); echo '<p class="muted">المنتج ده مش متاح.</p>'; require __DIR__ . '/includes/footer.php'; exit; }
?>
<a class="crumb" href="category.php?slug=<?= esc($p['cat_slug']) ?>">← <?= esc($p['cat_name']) ?></a>
<div class="product-page">
  <div class="p-img"><img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc($p['name_ar']) ?>"></div>
  <div class="p-info">
    <h1><?= esc($p['name_ar']) ?></h1>
    <p class="price big"><?= money($p['price']) ?></p>
    <p><?= nl2br(esc($p['desc_ar'])) ?></p>
    <form method="post" action="cart.php" class="add-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <label>الكمية <input type="number" name="qty" value="1" min="1" max="20"></label>
      <button class="btn primary">أضف للسلة</button>
    </form>
    <a class="btn ghost" target="_blank" rel="noopener" href="<?= esc(wa_link('مرحبًا، عايز أستفسر عن: ' . $p['name_ar'])) ?>">اسأل على واتساب</a>
    <p class="muted small">الدفع كاش عند الاستلام أو فودافون كاش على <?= esc(setting('vodafone')) ?>.</p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
