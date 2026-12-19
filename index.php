<?php
require_once __DIR__ . '/includes/header.php';
$new = db()->query("SELECT p.*, c.name_ar AS cat_name, c.name_en AS cat_name_en FROM products p JOIN categories c ON c.id=p.category_id WHERE p.is_active=1 ORDER BY p.id DESC LIMIT 12")->fetchAll();
$cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id AND p.is_active=1) AS n FROM categories c WHERE c.is_active=1 ORDER BY c.sort, c.id')->fetchAll();
?>
<section class="panel">
  <h2><?= esc(t('new_products')) ?></h2>
  <p class="muted small"><?= esc(t('new_sub')) ?></p>
  <?php if (!$new): ?>
    <p class="muted"><?= esc(t('no_products')) ?></p>
  <?php else: ?>
  <div class="grid">
    <?php foreach ($new as $p): ?>
      <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
        <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc(pname($p)) ?>">
        <div class="p-body">
          <span class="tag"><?= esc(is_en() && !empty($p['cat_name_en']) ? $p['cat_name_en'] : $p['cat_name']) ?></span>
          <b><?= esc(pname($p)) ?></b>
          <span class="price"><?= money($p['price']) ?></span><?php if ((int)($p['stock'] ?? 1) <= 0): ?> <span class="badge" style="background:#f4f4f4;color:#6b6b6b"><?= esc(t('out_of_stock')) ?></span><?php endif; ?>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p style="margin:14px 0 0"><a class="btn" href="shop.php"><?= esc(L('كل المنتجات', 'All products')) ?></a></p>
</section>

<section id="cats" class="cats">
  <?php foreach ($cats as $c): ?>
    <a class="cat-card" href="category.php?slug=<?= esc($c['slug']) ?>">
      <b><?= esc(cname($c)) ?></b>
      <span class="muted"><?= (int)$c['n'] ?> <?= esc(t('product_count')) ?></span>
    </a>
  <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
