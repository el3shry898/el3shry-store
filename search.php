<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';

// البحث: بالاسم أو الوصف أو الكود، عربي وإنجليزي، وجوه قسم لو البحث جاي من قسم
$q = trim((string)($_GET['q'] ?? ''));
$q = function_exists('mb_substr') ? mb_substr($q, 0, 80) : substr($q, 0, 80);

$slug = trim((string)($_GET['cat'] ?? ''));
$cat = null;
if ($slug !== '') {
  $st = db()->prepare('SELECT * FROM categories WHERE slug=? AND is_active=1');
  $st->execute([$slug]);
  $cat = $st->fetch() ?: null;
}

$per = 1000; // كل المنتجات في صفحة واحدة — مفيش تقسيم على صفحات
$page = max(1, (int)($_GET['page'] ?? 1));

// الأعمدة الإنجليزية بتتضاف لو موجودة في الجدول
$cols = [];
foreach (db()->query('SHOW COLUMNS FROM products')->fetchAll() as $c) $cols[$c['Field']] = true;
$fields = ['p.name_ar'];
if (isset($cols['name_en'])) $fields[] = 'p.name_en';
if (isset($cols['desc_ar'])) $fields[] = 'p.desc_ar';
if (isset($cols['desc_en'])) $fields[] = 'p.desc_en';
if (isset($cols['sku'])) $fields[] = 'p.sku';

$where = ['p.is_active=1'];
$args = [];
$like = null;
if ($q !== '') {
  // تهريب رموز LIKE (% و _ و !) عشان الكلمة تتدور زي ما هي
  $esc = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
  $like = '%' . $esc . '%';
  $parts = [];
  foreach ($fields as $f) { $parts[] = $f . " LIKE ? ESCAPE '!'"; $args[] = $like; }
  $where[] = '(' . implode(' OR ', $parts) . ')';
}
if ($cat) { $where[] = 'p.category_id=?'; $args[] = (int)$cat['id']; }
$w = implode(' AND ', $where);

$cnt = db()->prepare("SELECT COUNT(*) FROM products p WHERE $w");
$cnt->execute($args);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
if ($page > $pages) $page = $pages;
$off = ($page - 1) * $per;

$order = ' ORDER BY p.id DESC';
$oargs = [];
if ($like !== null) {
  // اللي اسمه فيه الكلمة يطلع الأول، وبعده اللي الوصف فيه
  $nameParts = ['p.name_ar LIKE ? ESCAPE \'!\''];
  $oargs[] = $like;
  if (isset($cols['name_en'])) { $nameParts[] = 'p.name_en LIKE ? ESCAPE \'!\''; $oargs[] = $like; }
  $order = ' ORDER BY (' . implode(' OR ', $nameParts) . ') DESC, p.id DESC';
}

$st = db()->prepare("SELECT p.*, c.name_ar AS cat_name, c.name_en AS cat_name_en FROM products p JOIN categories c ON c.id=p.category_id WHERE $w" . $order . " LIMIT $per OFFSET $off");
$st->execute(array_merge($args, $oargs));
$products = $st->fetchAll();

$pageTitle = $q === '' ? L('البحث', 'Search') : L('نتائج البحث', 'Search results');
$ogTitle = $pageTitle;

$qp = [];
if ($q !== '') $qp['q'] = $q;
if ($cat) $qp['cat'] = $cat['slug'];
$qbase = 'search.php' . ($qp ? '?' . http_build_query($qp) : '');
$sep = $qp ? '&' : '?';
$searchUrl = 'search.php' . ($cat ? '?cat=' . rawurlencode($cat['slug']) : '');

require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc($pageTitle) ?></h1>

<form class="search-inline" action="search.php" method="get" role="search">
  <input type="search" name="q" value="<?= esc($q) ?>" placeholder="<?= esc(L('ابحث باسم المنتج أو بكلمة من الوصف…', 'Search by product name or a word from the description…')) ?>" aria-label="<?= esc(L('بحث', 'Search')) ?>">
  <?php if ($cat): ?><input type="hidden" name="cat" value="<?= esc($cat['slug']) ?>"><?php endif; ?>
  <button class="btn primary" type="submit"><?= esc(L('بحث', 'Search')) ?></button>
</form>

<?php if ($cat): ?>
  <p class="muted small search-scope"><?= esc(L('بتبحث جوه قسم', 'Searching inside')) ?> <b><?= esc(cname($cat)) ?></b> · <a href="<?= esc('search.php' . ($q !== '' ? '?q=' . rawurlencode($q) : '')) ?>"><?= esc(L('ابحث في كل الأقسام', 'Search all categories')) ?></a></p>
<?php endif; ?>

<?php if ($q !== '' && $total > 0): ?>
  <p class="muted small"><?= (int)$total ?> <?= esc(L('نتيجة', 'results')) ?> <?= esc(L('لكلمة', 'for')) ?> «<?= esc($q) ?>»<?php if ($pages > 1): ?> · <?= esc(L('صفحة', 'Page')) ?> <?= (int)$page ?> / <?= (int)$pages ?><?php endif; ?></p>
<?php endif; ?>

<?php if (!$products): ?>
  <div class="search-empty">
    <?php if ($q !== ''): ?>
      <b><?= esc(L('مفيش نتائج لكلمة', 'No results for')) ?> «<?= esc($q) ?>»</b>
      <p class="muted"><?= esc(L('جرّب كلمة تانية أو أقصر، أو بص على الأقسام دي:', 'Try another or shorter word, or browse these categories:')) ?></p>
    <?php else: ?>
      <b><?= esc(L('اكتب اسم المنتج أو كلمة من الوصف', 'Type a product name or a word from the description')) ?></b>
      <p class="muted"><?= esc(L('مثال: ساعة، محفظة، ذهب، طقم. أو اختار قسم:', 'For example: watch, wallet, gold, set. Or pick a category:')) ?></p>
    <?php endif; ?>
    <div class="cat-chips">
      <?php foreach (db()->query('SELECT * FROM categories WHERE is_active=1 ORDER BY sort, id')->fetchAll() as $c): ?>
        <a class="chip" href="category.php?slug=<?= esc($c['slug']) ?>"><?= esc(cname($c)) ?></a>
      <?php endforeach; ?>
    </div>
    <a class="btn" href="shop.php"><?= esc(L('كل المنتجات', 'All products')) ?></a>
  </div>
<?php else: ?>
  <div class="grid">
    <?php foreach ($products as $p): ?>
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
<nav class="pager" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:center;margin:18px 0 4px">
  <?php if ($page > 1): ?><a class="btn sm" href="<?= esc($qbase . $sep) ?>page=<?= (int)($page - 1) ?>"><?= esc(L('السابق', 'Previous')) ?></a><?php endif; ?>
  <?php
    $from = max(1, $page - 2); $to = min($pages, $page + 2);
    if ($from > 1) { echo '<a class="btn sm" href="' . esc($qbase . $sep) . 'page=1">1</a>'; if ($from > 2) echo '<span class="muted">…</span>'; }
    for ($i = $from; $i <= $to; $i++) {
      echo '<a class="btn sm' . ($i === $page ? ' primary' : '') . '" href="' . esc($qbase . $sep) . 'page=' . $i . '">' . $i . '</a>';
    }
    if ($to < $pages) { if ($to < $pages - 1) echo '<span class="muted">…</span>'; echo '<a class="btn sm" href="' . esc($qbase . $sep) . 'page=' . $pages . '">' . $pages . '</a>'; }
  ?>
  <?php if ($page < $pages): ?><a class="btn sm" href="<?= esc($qbase . $sep) ?>page=<?= (int)($page + 1) ?>"><?= esc(L('التالي', 'Next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
