<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
$per = 1000; // كل المنتجات في صفحة واحدة — مفيش تقسيم على صفحات
$page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)db()->query('SELECT COUNT(*) FROM products WHERE is_active=1')->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
if ($page > $pages) $page = $pages;
$off = ($page - 1) * $per;
$new = db()->query("SELECT p.*, c.name_ar AS cat_name, c.name_en AS cat_name_en FROM products p JOIN categories c ON c.id=p.category_id WHERE p.is_active=1 ORDER BY p.id DESC LIMIT $per OFFSET $off")->fetchAll();
$cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.is_active=1 AND (p.category_id=c.id OR p.id IN (SELECT product_id FROM product_categories WHERE category_id=c.id))) AS n FROM categories c WHERE c.is_active=1 ORDER BY c.sort, c.id')->fetchAll();
$pageTitle = setting('store_name', 'El3shry Store');
require __DIR__ . '/includes/header.php';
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
  <?php if ($pages > 1): ?>
  <div class="pager-wrap">
  <p class="muted small" style="text-align:center;margin:16px 0 0"><?= esc(L('صفحة', 'Page')) ?> <?= (int)$page ?> / <?= (int)$pages ?> · <?= (int)$total ?> <?= esc(t('product_count')) ?></p>
  <nav class="pager" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:center;margin:8px 0 4px">
    <?php if ($page > 1): ?><a class="btn sm" href="index.php?page=<?= (int)($page - 1) ?>"><?= esc(L('السابق', 'Previous')) ?></a><?php endif; ?>
    <?php
      $from = max(1, $page - 2); $to = min($pages, $page + 2);
      if ($from > 1) { echo '<a class="btn sm" href="index.php?page=1">1</a>'; if ($from > 2) echo '<span class="muted">…</span>'; }
      for ($i = $from; $i <= $to; $i++) { echo '<a class="btn sm' . ($i === $page ? ' primary' : '') . '" href="index.php?page=' . $i . '">' . $i . '</a>'; }
      if ($to < $pages) { if ($to < $pages - 1) echo '<span class="muted">…</span>'; echo '<a class="btn sm" href="index.php?page=' . $pages . '">' . $pages . '</a>'; }
    ?>
    <?php if ($page < $pages): ?><a class="btn sm" href="index.php?page=<?= (int)($page + 1) ?>"><?= esc(L('التالي', 'Next')) ?></a><?php endif; ?>
  </nav>
  </div>
  <?php endif; ?>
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
