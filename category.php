<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
$slug = trim($_GET['slug'] ?? '');
$st = db()->prepare('SELECT * FROM categories WHERE slug=? AND is_active=1'); $st->execute([$slug]);
$cat = $st->fetch();
$pageTitle = $cat ? cname($cat) : t('cat_missing');
require __DIR__ . '/includes/header.php';
if (!$cat) { http_response_code(404); echo '<p class="muted">' . esc(L('القسم ده مش موجود.', 'This category was not found.')) . '</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$per = 1000; // كل المنتجات في صفحة واحدة — مفيش تقسيم على صفحات
$page = max(1, (int)($_GET['page'] ?? 1));
$cnt = db()->prepare('SELECT COUNT(*) FROM products WHERE is_active=1 AND (category_id=? OR id IN (SELECT product_id FROM product_categories WHERE category_id=?))'); $cnt->execute([$cat['id'], $cat['id']]);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
if ($page > $pages) $page = $pages;
$off = ($page - 1) * $per;
$ps = db()->prepare("SELECT * FROM products WHERE is_active=1 AND (category_id=? OR id IN (SELECT product_id FROM product_categories WHERE category_id=?)) ORDER BY id DESC LIMIT $per OFFSET $off"); $ps->execute([$cat['id'], $cat['id']]);
$products = $ps->fetchAll();
$qbase = 'category.php?slug=' . rawurlencode($cat['slug']);
?>
<h1 class="page-title"><?= esc(cname($cat)) ?></h1>
<?php if ($total > 0): ?><p class="muted small"><?= (int)$total ?> <?= esc(t('product_count')) ?><?php if ($pages > 1): ?> · <?= esc(L('صفحة', 'Page')) ?> <?= (int)$page ?> / <?= (int)$pages ?><?php endif; ?></p><?php endif; ?>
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
<?php if ($pages > 1): ?>
<nav class="pager" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:center;margin:18px 0 4px">
  <?php if ($page > 1): ?><a class="btn sm" href="<?= esc($qbase) ?>&page=<?= (int)($page - 1) ?>"><?= esc(L('السابق', 'Previous')) ?></a><?php endif; ?>
  <?php
    $from = max(1, $page - 2); $to = min($pages, $page + 2);
    if ($from > 1) { echo '<a class="btn sm" href="' . esc($qbase) . '&page=1">1</a>'; if ($from > 2) echo '<span class="muted">…</span>'; }
    for ($i = $from; $i <= $to; $i++) {
      echo '<a class="btn sm' . ($i === $page ? ' primary' : '') . '" href="' . esc($qbase) . '&page=' . $i . '">' . $i . '</a>';
    }
    if ($to < $pages) { if ($to < $pages - 1) echo '<span class="muted">…</span>'; echo '<a class="btn sm" href="' . esc($qbase) . '&page=' . $pages . '">' . $pages . '</a>'; }
  ?>
  <?php if ($page < $pages): ?><a class="btn sm" href="<?= esc($qbase) ?>&page=<?= (int)($page + 1) ?>"><?= esc(L('التالي', 'Next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
