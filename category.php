<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
$slug = trim($_GET['slug'] ?? '');
$st = db()->prepare('SELECT * FROM categories WHERE slug=? AND is_active=1'); $st->execute([$slug]);
$cat = $st->fetch();
$pageTitle = $cat ? cname($cat) : t('cat_missing');
require __DIR__ . '/includes/header.php';
if (!$cat) { http_response_code(404); echo '<p class="muted">القسم ده مش موجود.</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$ps = db()->prepare('SELECT * FROM products WHERE category_id=? AND is_active=1 ORDER BY id DESC'); $ps->execute([$cat['id']]);
$products = $ps->fetchAll();
?>
<h1 class="page-title"><?= esc(cname($cat)) ?></h1>
<?php if (!$products): ?>
  <p class="muted"><?= esc(t('cat_empty')) ?></p>
<?php else: ?>
<div class="grid">
  <?php foreach ($products as $p): ?>
    <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
      <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc(pname($p)) ?>">
      <div class="p-body"><b><?= esc(pname($p)) ?></b><span class="price"><?= money($p['price']) ?></span><?php if ((int)($p['stock'] ?? 1) <= 0): ?> <span class="badge" style="background:#f4f4f4;color:#6b6b6b"><?= esc(t('out_of_stock')) ?></span><?php endif; ?></div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
