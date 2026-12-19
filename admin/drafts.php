<?php
$active = 'drafts'; $title = 'مسودات المنتجات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$cat = (string)($_GET['cat'] ?? '');
$back = $cat !== '' ? '&cat=' . rawurlencode($cat) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $id = (int)($_POST['id'] ?? 0);
  $cat = (string)($_POST['cat'] ?? '');
  $back = $cat !== '' ? '&cat=' . rawurlencode($cat) : '';
  $st = db()->prepare('SELECT * FROM product_drafts WHERE id=?');
  $st->execute([$id]); $d = $st->fetch();

  if ($d && ($action === 'save' || $action === 'approve')) {
    $t = trim((string)($_POST['title'] ?? ''));
    $te = trim((string)($_POST['title_en'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $desce = trim((string)($_POST['desc_en'] ?? ''));
    $catId = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    if (mb_strlen($t) < 2) $errors[] = 'اكتب اسم المنتج.';
    if ($action === 'approve' && $price <= 0) $errors[] = 'اكتب سعر البيع قبل النشر.';
    if (!$errors) {
      if ($action === 'save') {
        db()->prepare('UPDATE product_drafts SET title=?, title_en=?, description=?, desc_en=?, category_id=? WHERE id=?')
            ->execute([$t, $te, $desc, $desce, $catId, $id]);
        header('Location: drafts.php?saved=1' . $back); exit;
      }
      $imgs = json_decode((string)$d['images'], true) ?: [];
      $moved = [];
      foreach ($imgs as $im) {
        $src = __DIR__ . '/../uploads/drafts/' . basename((string)$im);
        if (!is_file($src)) continue;
        $fn = 'dr' . bin2hex(random_bytes(8)) . '.' . strtolower(pathinfo($src, PATHINFO_EXTENSION));
        if (@rename($src, __DIR__ . '/../uploads/' . $fn)) $moved[] = $fn;
      }
      $main = $moved[0] ?? null;
      db()->prepare('INSERT INTO products (category_id,name_ar,name_en,sku,desc_ar,desc_en,price,old_price,image,is_active,is_offer,stock) VALUES (?,?,?,?,?,?,?,?,?,1,0,1)')
          ->execute([$catId, $t, ($te !== '' ? $te : null), (string)$d['code'], $desc, ($desce !== '' ? $desce : null), $price, null, $main]);
      $pid = (int)db()->lastInsertId();
      $sort = 0;
      foreach (array_slice($moved, 1) as $fn) {
        $sort++;
        db()->prepare('INSERT INTO product_images (product_id,image,sort) VALUES (?,?,?)')->execute([$pid, $fn, $sort]);
      }
      db()->prepare("UPDATE product_drafts SET status='approved', product_id=?, title=?, title_en=?, description=?, desc_en=?, category_id=? WHERE id=?")
          ->execute([$pid, $t, $te, $desc, $desce, $catId, $id]);
      header('Location: drafts.php?approved=' . $pid . $back); exit;
    }
  }

  if ($d && $action === 'reject') {
    db()->prepare("UPDATE product_drafts SET status='rejected' WHERE id=?")->execute([$id]);
    header('Location: drafts.php?rejected=1' . $back); exit;
  }

  if ($d && $action === 'delete') {
    $imgs = json_decode((string)$d['images'], true) ?: [];
    foreach ($imgs as $im) { $p = __DIR__ . '/../uploads/drafts/' . basename((string)$im); if (is_file($p)) @unlink($p); }
    db()->prepare('DELETE FROM product_drafts WHERE id=?')->execute([$id]);
    header('Location: drafts.php?deleted=1' . $back); exit;
  }
}

require __DIR__ . '/includes/header.php';
$cats = db()->query('SELECT * FROM categories ORDER BY sort, id')->fetchAll();
$sel = null;
foreach ($cats as $c) { if ($c['slug'] === $cat) $sel = $c; }
if ($cat !== '' && !$sel) $cat = '';
$counts = [];
foreach (db()->query("SELECT category_id, COUNT(*) n FROM product_drafts WHERE status='draft' GROUP BY category_id") as $r) {
  $counts[(int)$r['category_id']] = (int)$r['n'];
}
$totalPending = array_sum($counts);
if ($sel) {
  $st = db()->prepare("SELECT d.*, c.name_ar AS cat_name FROM product_drafts d LEFT JOIN categories c ON c.id=d.category_id WHERE d.status='draft' AND d.category_id=? ORDER BY d.id DESC");
  $st->execute([(int)$sel['id']]);
} else {
  $st = db()->query("SELECT d.*, c.name_ar AS cat_name FROM product_drafts d LEFT JOIN categories c ON c.id=d.category_id WHERE d.status='draft' ORDER BY d.id DESC");
}
$list = $st->fetchAll();
$allCounts = db()->query("SELECT status, COUNT(*) n FROM product_drafts GROUP BY status")->fetchAll();
$byStatus = []; foreach ($allCounts as $c) $byStatus[$c['status']] = (int)$c['n'];
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['approved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم النشر كمنتج رقم <?= (int)$_GET['approved'] ?>. <a class="ulink" href="products.php?edit=<?= (int)$_GET['approved'] ?>">افتح المنتج</a></div><?php endif; ?>
<?php if (!empty($_GET['rejected'])): ?><div class="alert" style="background:#fdf3f3;border-color:#f0c0c0">تم رفض المسودة.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#fdf3f3;border-color:#f0c0c0">تم حذف المسودة.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<div class="panel">
  <h2>مسودات من تليجرام (<?= $totalPending ?>)</h2>
  <p class="muted small">المسودات مش ظاهرة للعملاء ومش بتتحسب في المنتجات. اكتب سعر البيع واضغط نشر عشان تبقى منتج في المتجر، أو عدّل الاسم والوصف الأول.</p>
  <p class="muted small">قيد الانتظار: <?= (int)($byStatus['draft'] ?? 0) ?> · منشور: <?= (int)($byStatus['approved'] ?? 0) ?> · مرفوض: <?= (int)($byStatus['rejected'] ?? 0) ?></p>

  <div class="row-actions" style="gap:6px;flex-wrap:wrap;margin:6px 0 14px">
    <a class="btn sm<?= $cat === '' ? ' primary' : '' ?>" href="drafts.php">الكل (<?= $totalPending ?>)</a>
    <?php foreach ($cats as $c): $n = $counts[(int)$c['id']] ?? 0; ?>
      <a class="btn sm<?= $cat === $c['slug'] ? ' primary' : '' ?>" href="drafts.php?cat=<?= esc($c['slug']) ?>"><?= esc($c['name_ar']) ?> (<?= $n ?>)</a>
    <?php endforeach; ?>
  </div>

  <?php if (!$list): ?>
    <p class="muted">مفيش مسودات في القسم ده حاليًا.</p>
  <?php else: ?>
    <?php foreach ($list as $d): $imgs = json_decode((string)$d['images'], true) ?: []; ?>
      <div class="panel" style="background:#faf8f4">
        <div style="display:flex;gap:14px;flex-wrap:wrap">
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php foreach ($imgs as $im): ?>
              <img src="../uploads/drafts/<?= esc(basename((string)$im)) ?>" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:10px">
            <?php endforeach; ?>
          </div>
          <div style="flex:1;min-width:260px">
            <form method="post" class="stack">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <input type="hidden" name="cat" value="<?= esc($cat) ?>">
              <label>اسم المنتج<input name="title" value="<?= esc($d['title']) ?>" required></label>
              <label>اسم المنتج بالإنجليزي<input name="title_en" dir="ltr" value="<?= esc((string)($d['title_en'] ?? '')) ?>"></label>
              <label>الوصف<textarea name="description" rows="4"><?= esc((string)$d['description']) ?></textarea></label>
              <label>الوصف بالإنجليزي<textarea name="desc_en" rows="4" dir="ltr"><?= esc((string)($d['desc_en'] ?? '')) ?></textarea></label>
              <div class="form-grid">
                <label>القسم (التغيير بيتحفظ لوحده)
                  <select name="category_id" onchange="this.form.querySelector('button[value=save]').click()">
                    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$d['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= esc($c['name_ar']) ?></option><?php endforeach; ?>
                  </select>
                </label>
                <label>سعر البيع (ج.م) — مطلوب للنشر<input type="number" step="0.01" min="1" name="price" value="">
                  <?php if (!empty($d['price_note'])): ?><span class="muted small" style="color:#b45309;font-weight:700">⚠ <?= esc($d['price_note']) ?></span><?php endif; ?>
                </label>
              </div>
              <p class="muted small" style="margin:0">
                <?php if (!empty($d['note'])): ?><span class="badge" style="background:#fef3c7;color:#92400e"><?= esc($d['note']) ?></span> · <?php endif; ?>
                كود المنتج: <b dir="ltr"><?= $d['code'] !== null && $d['code'] !== '' ? esc($d['code']) : 'مش مذكور' ?></b>
                · سعر المصدر: <b><?= $d['source_price'] !== null && $d['source_price'] !== '' ? esc($d['source_price']) : 'مش مذكور' ?></b>
                · المصدر: <a class="ulink" href="<?= esc((string)$d['source_url']) ?>" target="_blank" rel="noopener"><?= esc($d['source']) ?></a>
                · <?= esc((string)$d['created_at']) ?>
              </p>
              <div class="row-actions">
                <button class="btn primary" name="action" value="approve">نشر كمنتج</button>
                <button class="btn" name="action" value="save">حفظ التعديل</button>
                <button class="btn sm" name="action" value="reject" formnovalidate>رفض</button>
                <button class="btn sm danger" name="action" value="delete" formnovalidate onclick="return confirm('متأكد من حذف المسودة؟')">حذف</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
