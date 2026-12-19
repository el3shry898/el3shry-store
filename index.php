<?php
require_once __DIR__ . '/includes/header.php';
$new = db()->query("SELECT p.*, c.name_ar AS cat_name FROM products p JOIN categories c ON c.id=p.category_id WHERE p.is_active=1 ORDER BY p.id DESC LIMIT 8")->fetchAll();
$cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id AND p.is_active=1) AS n FROM categories c WHERE c.is_active=1 ORDER BY c.sort, c.id')->fetchAll();
?>
<section class="panel">
  <h2>أحدث المنتجات</h2>
  <p class="muted small">إكسسوارات، ساعات، محافظ، ذهب وبرفانات — الدفع كاش عند الاستلام أو فودافون كاش.</p>
  <?php if (!$new): ?>
    <p class="muted">لسه مفيش منتجات مضافة. تابعنا قريب.</p>
  <?php else: ?>
  <div class="grid">
    <?php foreach ($new as $p): ?>
      <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
        <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc($p['name_ar']) ?>">
        <div class="p-body">
          <span class="tag"><?= esc($p['cat_name']) ?></span>
          <b><?= esc($p['name_ar']) ?></b>
          <span class="price"><?= money($p['price']) ?></span><?php if ((int)($p['stock'] ?? 1) <= 0): ?> <span class="badge" style="background:#f4f4f4;color:#6b6b6b">خلص</span><?php endif; ?>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<section id="cats" class="cats">
  <?php foreach ($cats as $c): ?>
    <a class="cat-card" href="category.php?slug=<?= esc($c['slug']) ?>">
      <b><?= esc($c['name_ar']) ?></b>
      <span class="muted"><?= (int)$c['n'] ?> منتج</span>
    </a>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
