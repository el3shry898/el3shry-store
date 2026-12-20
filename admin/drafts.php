<?php
$active = 'drafts'; $title = 'مسودات المنتجات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$cat = (string)($_GET['cat'] ?? '');
$st = (string)($_GET['st'] ?? 'draft');
if (!in_array($st, ['draft', 'approved', 'rejected'], true)) $st = 'draft';
$back = '&st=' . rawurlencode($st) . ($cat !== '' ? '&cat=' . rawurlencode($cat) : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $id = (int)($_POST['id'] ?? 0);
  $cat = (string)($_POST['cat'] ?? '');
  $st = (string)($_POST['st'] ?? 'draft');
  if (!in_array($st, ['draft', 'approved', 'rejected'], true)) $st = 'draft';
  $back = '&st=' . rawurlencode($st) . ($cat !== '' ? '&cat=' . rawurlencode($cat) : '');
  $ds = db()->prepare('SELECT * FROM product_drafts WHERE id=?');
  $ds->execute([$id]); $d = $ds->fetch();

  if ($d && ($action === 'save' || $action === 'approve')) {
    $t = trim((string)($_POST['title'] ?? ''));
    $te = trim((string)($_POST['title_en'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $desce = trim((string)($_POST['desc_en'] ?? ''));
    $catId = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $srcRaw = trim((string)($_POST['source_price'] ?? ''));
    $srcPrice = $srcRaw !== '' ? (float)$srcRaw : null;
    if (mb_strlen($t) < 2) $errors[] = 'اكتب اسم المنتج.';
    if ($action === 'approve' && $price <= 0) $errors[] = 'اكتب سعر البيع قبل النشر.';
    if (!$errors) {
      if ($action === 'save') {
        db()->prepare('UPDATE product_drafts SET title=?, title_en=?, description=?, desc_en=?, category_id=?, source_price=? WHERE id=?')
            ->execute([$t, $te, $desc, $desce, $catId, $srcPrice, $id]);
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
      db()->prepare("UPDATE product_drafts SET status='approved', product_id=?, title=?, title_en=?, description=?, desc_en=?, category_id=?, source_price=? WHERE id=?")
          ->execute([$pid, $t, $te, $desc, $desce, $catId, $srcPrice, $id]);
      header('Location: drafts.php?approved=' . $pid . $back); exit;
    }
  }

  if ($d && $action === 'srcprice') {
    $srcRaw = trim((string)($_POST['source_price'] ?? ''));
    db()->prepare('UPDATE product_drafts SET source_price=? WHERE id=?')
        ->execute([$srcRaw !== '' ? (float)$srcRaw : null, $id]);
    header('Location: drafts.php?saved=1' . $back); exit;
  }

  if ($d && $action === 'reject') {
    db()->prepare("UPDATE product_drafts SET status='rejected' WHERE id=?")->execute([$id]);
    header('Location: drafts.php?rejected=1' . $back); exit;
  }

  if ($d && in_array($action, ['img_main', 'img_up', 'img_down'], true)) {
    $imgs = json_decode((string)$d['images'], true) ?: [];
    $i = (int)($_POST['idx'] ?? -1);
    if (isset($imgs[$i])) {
      if ($action === 'img_main') { $x = $imgs[$i]; array_splice($imgs, $i, 1); array_unshift($imgs, $x); }
      elseif ($action === 'img_up' && $i > 0) { $t = $imgs[$i - 1]; $imgs[$i - 1] = $imgs[$i]; $imgs[$i] = $t; }
      elseif ($action === 'img_down' && $i < count($imgs) - 1) { $t = $imgs[$i + 1]; $imgs[$i + 1] = $imgs[$i]; $imgs[$i] = $t; }
      db()->prepare('UPDATE product_drafts SET images=? WHERE id=?')->execute([json_encode(array_values($imgs), JSON_UNESCAPED_UNICODE), $id]);
    }
    header('Location: drafts.php?saved=1' . $back); exit;
  }

  if ($d && $action === 'restore') {
    db()->prepare("UPDATE product_drafts SET status='draft' WHERE id=?")->execute([$id]);
    header('Location: drafts.php?restored=1' . $back); exit;
  }

  if ($d && $action === 'delete') {
    $imgs = json_decode((string)$d['images'], true) ?: [];
    foreach ($imgs as $im) { $p = __DIR__ . '/../uploads/drafts/' . basename((string)$im); if (is_file($p)) @unlink($p); }
    db()->prepare('DELETE FROM product_drafts WHERE id=?')->execute([$id]);
    header('Location: drafts.php?deleted=1' . $back); exit;
  }

  if (($action === 'delall_preview' || $action === 'delall_do') && $st !== 'draft') {
    // الحذف بالجملة متاح في تاب "قيد الانتظار" بس
    header('Location: drafts.php?st=' . rawurlencode($st) . ($cat !== '' ? '&cat=' . rawurlencode($cat) : '')); exit;
  }
  if ($action === 'delall_preview' || $action === 'delall_do') {
    $selId = 0;
    if ($cat !== '') {
      $cs = db()->prepare('SELECT id FROM categories WHERE slug=?'); $cs->execute([$cat]); $cr = $cs->fetch();
      if ($cr) { $selId = (int)$cr['id']; } else { $cat = ''; }
    }
    $q = 'SELECT id FROM product_drafts WHERE status=?'; $qa = [$st];
    if ($selId) { $q .= ' AND category_id=?'; $qa[] = $selId; }
    $sq = db()->prepare($q); $sq->execute($qa);
    $ids = array_map('intval', array_column($sq->fetchAll(), 'id'));
    if ($action === 'delall_preview') {
      header('Location: drafts.php?delpreview=' . count($ids) . $back); exit;
    }
    if ($ids) {
      $in = implode(',', $ids);
      $rows = db()->query("SELECT images FROM product_drafts WHERE id IN ($in)")->fetchAll();
      foreach ($rows as $r) {
        $imgs = json_decode((string)$r['images'], true) ?: [];
        foreach ($imgs as $im) { $pth = __DIR__ . '/../uploads/drafts/' . basename((string)$im); if (is_file($pth)) @unlink($pth); }
      }
      db()->prepare("DELETE FROM product_drafts WHERE id IN ($in)")->execute();
    }
    header('Location: drafts.php?delall=' . count($ids) . $back); exit;
  }
}

require __DIR__ . '/includes/header.php';
$cats = db()->query('SELECT * FROM categories ORDER BY sort, id')->fetchAll();
$sel = null;
foreach ($cats as $c) { if ($c['slug'] === $cat) $sel = $c; }
if ($cat !== '' && !$sel) $cat = '';
$counts = [];
$cs = db()->prepare('SELECT category_id, COUNT(*) n FROM product_drafts WHERE status=? GROUP BY category_id');
$cs->execute([$st]);
foreach ($cs->fetchAll() as $r) { $counts[(int)$r['category_id']] = (int)$r['n']; }
$totalInView = array_sum($counts);
$sql = 'SELECT d.*, c.name_ar AS cat_name, p.image AS p_image, p.name_ar AS p_name, p.is_active AS p_active, p.price AS p_price FROM product_drafts d LEFT JOIN categories c ON c.id=d.category_id LEFT JOIN products p ON p.id=d.product_id WHERE d.status=?';
$args = [$st];
if ($sel) { $sql .= ' AND d.category_id=?'; $args[] = (int)$sel['id']; }
$sql .= ' ORDER BY d.id DESC';
$qs = db()->prepare($sql); $qs->execute($args);
$list = $qs->fetchAll();

// مطابقة كل مسودة مع منتج منشور فعلاً بنفس الكود (أو نفس الاسم لو الكود فاضي)
$dupOf = [];
foreach ($list as $d) {
  $dc = trim((string)($d['code'] ?? ''));
  $pid = 0;
  if ($dc !== '') {
    $dq = db()->prepare('SELECT id FROM products WHERE TRIM(sku)=? ORDER BY id DESC LIMIT 1'); $dq->execute([$dc]); $pr = $dq->fetch();
    if ($pr) $pid = (int)$pr['id'];
  }
  if (!$pid) {
    $dn = trim((string)($d['title'] ?? ''));
    if ($dn !== '') {
      $dq = db()->prepare('SELECT id FROM products WHERE TRIM(name_ar)=? ORDER BY id DESC LIMIT 1'); $dq->execute([$dn]); $pr = $dq->fetch();
      if ($pr) $pid = (int)$pr['id'];
    }
  }
  if ($pid && $pid !== (int)($d['product_id'] ?? 0)) $dupOf[(int)$d['id']] = $pid;
}
$allCounts = db()->query("SELECT status, COUNT(*) n FROM product_drafts GROUP BY status")->fetchAll();
$byStatus = []; foreach ($allCounts as $c) $byStatus[$c['status']] = (int)$c['n'];
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['approved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم النشر كمنتج رقم <?= (int)$_GET['approved'] ?>. <a class="ulink" href="products.php?edit=<?= (int)$_GET['approved'] ?>">افتح المنتج</a></div><?php endif; ?>
<?php if (!empty($_GET['rejected'])): ?><div class="alert" style="background:#fdf3f3;border-color:#f0c0c0">تم رفض المسودة.</div><?php endif; ?>
<?php if (!empty($_GET['restored'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">رجعت المسودة لقيد الانتظار.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#fdf3f3;border-color:#f0c0c0">تم حذف المسودة.</div><?php endif; ?>
<?php if (isset($_GET['delall'])): ?><div class="alert" style="background:#fdf3f3;border-color:#f0c0c0">تم حذف <?= (int)$_GET['delall'] ?> مسودة من التاب ده. المنتجات المنشورة زي ما هي.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<?php
$stLabel = ['draft' => 'قيد الانتظار', 'approved' => 'تم النشر', 'rejected' => 'مرفوض'];
$stLink = function (string $k) use ($st, $cat) {
  $q = [];
  if ($k !== 'draft') $q[] = 'st=' . rawurlencode($k);
  if ($cat !== '') $q[] = 'cat=' . rawurlencode($cat);
  return 'drafts.php' . ($q ? '?' . implode('&', $q) : '');
};
?>
<div class="panel">
  <h2>مسودات من تليجرام (<?= (int)($byStatus['draft'] ?? 0) ?> قيد الانتظار · <?= (int)($byStatus['approved'] ?? 0) ?> تم النشر)</h2>
  <p class="muted small">المسودات مش ظاهرة للعملاء ومش بتتحسب في المنتجات. اكتب سعر البيع واضغط نشر عشان تبقى منتج في المتجر، أو عدّل الاسم والوصف الأول. اللي اتنشر بيفضل هنا بسجل مصدره والمنتج اللي بقى.</p>

  <div class="row-actions" style="gap:6px;flex-wrap:wrap;margin:6px 0 8px">
    <?php foreach ($stLabel as $k => $lbl): ?>
      <a class="btn sm<?= $st === $k ? ' primary' : '' ?>" href="<?= esc($stLink($k)) ?>"><?= esc($lbl) ?> (<?= (int)($byStatus[$k] ?? 0) ?>)</a>
    <?php endforeach; ?>
  </div>

  <div class="row-actions" style="gap:6px;flex-wrap:wrap;margin:0 0 14px">
    <a class="btn sm<?= $cat === '' ? ' primary' : '' ?>" href="drafts.php<?= $st !== 'draft' ? '?st=' . esc($st) : '' ?>">الكل (<?= $totalInView ?>)</a>
    <?php foreach ($cats as $c): $n = $counts[(int)$c['id']] ?? 0; ?>
      <a class="btn sm<?= $cat === $c['slug'] ? ' primary' : '' ?>" href="drafts.php?<?= $st !== 'draft' ? 'st=' . esc($st) . '&' : '' ?>cat=<?= esc($c['slug']) ?>"><?= esc($c['name_ar']) ?> (<?= $n ?>)</a>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($dupOf)): ?>
  <div class="alert" style="background:#fff7e6;border-color:#f0d9a0;color:#7a5b00">
    <b><?= count($dupOf) ?></b> مسودة في القائمة دي عليها علامة «تم النشر مسبقاً» — المنتج بتاعها موجود في المتجر بالفعل.
  </div>
  <?php endif; ?>

  <?php if ($st === 'draft'): ?>
  <?php if (isset($_GET['delpreview'])): $dn = (int)$_GET['delpreview']; ?>
    <div class="panel" style="background:#fdf3f3;border-color:#f0c0c0">
      <h3 style="margin:0 0 6px">تأكيد حذف <?= $dn ?> مسودة</h3>
      <p class="muted small" style="margin:0 0 8px">
        هتمسح <?= $dn ?> مسودة من تاب «<?= esc($stLabel[$st]) ?>»<?= $sel ? ' في قسم «' . esc(cname($sel)) . '»' : ' في كل الأقسام' ?>.
        المنتجات المنشورة مش هتتأثر — بيتحذف سجل المسودة بس.
      </p>
      <div class="row-actions">
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="action" value="delall_do">
          <input type="hidden" name="st" value="<?= esc($st) ?>">
          <input type="hidden" name="cat" value="<?= esc($cat) ?>">
          <button class="btn danger">أيوه، احذف <?= $dn ?></button>
        </form>
        <a class="btn" href="drafts.php<?= $back !== '' ? '?' . esc(ltrim($back, '&')) : '' ?>">إلغاء</a>
      </div>
    </div>
  <?php endif; ?>

  <div class="row-actions" style="margin:0 0 14px">
    <form method="post" style="margin:0">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="delall_preview">
      <input type="hidden" name="st" value="<?= esc($st) ?>">
      <input type="hidden" name="cat" value="<?= esc($cat) ?>">
      <button class="btn sm danger" <?= $list ? '' : 'disabled' ?>>حذف الكل في التاب ده (<?= count($list) ?>)</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if (!$list): ?>
    <p class="muted">مفيش مسودات <?= esc($stLabel[$st]) ?> في القسم ده حاليًا.</p>
  <?php else: ?>
    <?php foreach ($list as $d): $imgs = json_decode((string)$d['images'], true) ?: []; $isPub = $d['status'] === 'approved'; $dupPid = $dupOf[(int)$d['id']] ?? 0; ?>
      <div class="panel" style="background:<?= $isPub ? '#f3f8f4' : ($dupPid ? '#fdf6e9' : '#faf8f4') ?>">
        <?php if ($dupPid): ?>
          <div class="alert" style="background:#fff7e6;border-color:#f0d9a0;color:#7a5b00;margin:0 0 10px">
            <span class="badge" style="background:#7a5b00;color:#fff;font-weight:700">تم النشر مسبقاً</span>
            <b style="margin-inline-start:6px">المنتج ده موجود في المتجر بالفعل.</b>
            <a class="ulink" href="products.php?edit=<?= $dupPid ?>">افتح المنتج رقم <?= $dupPid ?> في الأدمن</a> ·
            <a class="ulink" href="../product.php?id=<?= $dupPid ?>" target="_blank" rel="noopener">شوفه في المتجر</a>
            <span class="muted small" style="display:block;margin-top:4px">ده مجرد تنبيه — المسودة بتتضاف عادي، ومفيش حاجة بتتحذف أو بتتشال من المتجر.</span>
          </div>
        <?php endif; ?>
        <div style="display:flex;gap:14px;flex-wrap:wrap">
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php if ($isPub): ?>
              <?php if (!empty($d['p_image'])): ?>
                <img src="../uploads/<?= esc(basename((string)$d['p_image'])) ?>" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:10px">
              <?php endif; ?>
            <?php else: ?>
              <div style="display:flex;gap:10px;flex-wrap:wrap;max-width:100%">
                <?php foreach ($imgs as $i => $im): ?>
                  <div style="width:96px">
                    <a href="draft-photo.php?id=<?= (int)$d['id'] ?>&i=<?= (int)$i ?>" target="_blank" rel="noopener">
                      <img src="draft-photo.php?id=<?= (int)$d['id'] ?>&i=<?= (int)$i ?>" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:10px;<?= $i === 0 ? 'outline:3px solid #16a34a;outline-offset:1px' : '' ?>">
                    </a>
                    <?php if ($i === 0): ?><div style="font-size:11px;font-weight:700;color:#1b5e20;margin-top:2px">الرئيسية</div><?php endif; ?>
                    <div style="display:flex;gap:2px;margin-top:3px">
                      <?php foreach ([['img_main', '★', 'خليها الرئيسية'], ['img_up', '↑', 'قدّمها'], ['img_down', '↓', 'أخّرها']] as $b): ?>
                        <form method="post" style="margin:0">
                          <input type="hidden" name="csrf" value="<?= csrf() ?>">
                          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                          <input type="hidden" name="cat" value="<?= esc($cat) ?>">
                          <input type="hidden" name="st" value="<?= esc($st) ?>">
                          <input type="hidden" name="idx" value="<?= (int)$i ?>">
                          <button class="btn sm" style="padding:2px 7px;font-size:12px" name="action" value="<?= $b[0] ?>" title="<?= $b[2] ?>" aria-label="<?= $b[2] ?>"><?= $b[1] ?></button>
                        </form>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <p class="muted small" style="margin:6px 0 0"><?= count($imgs) ?> صورة · الصورة الأولى هي الرئيسية اللي هتظهر للمنتج</p>
            <?php endif; ?>
          </div>
          <div style="flex:1;min-width:260px">
            <?php if ($isPub): ?>
              <h3 style="margin:0 0 4px"><?= esc($d['title']) ?> <span class="badge" style="background:#e8f5e9;color:#1b5e20">تم النشر</span></h3>
              <?php if (!empty($d['note'])): ?><span class="badge" style="background:#fef3c7;color:#92400e"><?= esc($d['note']) ?></span><?php endif; ?>
              <p class="small" style="margin:6px 0 4px">
                <b>سعر البيع: <?= isset($d['p_price']) && $d['p_price'] !== null ? esc(number_format((float)$d['p_price'], 2)) . ' ج.م' : 'مش متسجل' ?></b>
                · سعر المصدر: <b><?= $d['source_price'] !== null && $d['source_price'] !== '' ? esc($d['source_price']) : 'مش مذكور' ?></b>
                <?php if (isset($d['p_price']) && $d['p_price'] !== null && $d['source_price'] !== null && $d['source_price'] !== ''): $__d = (float)$d['p_price'] - (float)$d['source_price']; ?>
                  <span class="muted">(فرق <?= $__d >= 0 ? '+' : '' ?><?= esc(number_format($__d, 2)) ?> ج.م)</span>
                <?php endif; ?>
              </p>
              <form method="post" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;margin:6px 0">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <input type="hidden" name="action" value="srcprice">
                <input type="hidden" name="cat" value="<?= esc($cat) ?>">
                <input type="hidden" name="st" value="<?= esc($st) ?>">
                <label class="muted small" style="margin:0">سعر المصدر (ج.م)<input type="number" step="0.01" min="0" name="source_price" value="<?= esc((string)($d['source_price'] ?? '')) ?>" style="width:120px"></label>
                <button class="btn sm">حفظ سعر المصدر</button>
              </form>
              <p class="muted small" style="margin:0 0 4px">
                كود المنتج: <b dir="ltr"><?= $d['code'] !== null && $d['code'] !== '' ? esc($d['code']) : 'مش مذكور' ?></b>
                · المصدر: <a class="ulink" href="<?= esc((string)$d['source_url']) ?>" target="_blank" rel="noopener"><?= esc($d['source']) ?></a>
                · <?= esc((string)$d['created_at']) ?>
              </p>
              <p class="small" style="margin:0">
                <?php if (!empty($d['product_id']) && !empty($d['p_name'])): ?>
                  المنتج اللي بقى: <a class="ulink" href="../product.php?id=<?= (int)$d['product_id'] ?>" target="_blank" rel="noopener"><?= esc((string)$d['p_name']) ?></a>
                  · <a class="ulink" href="products.php?edit=<?= (int)$d['product_id'] ?>">تعديل المنتج</a>
                  <?php if (isset($d['p_active']) && !(int)$d['p_active']): ?> · <span class="muted">مخفي من المتجر</span><?php endif; ?>
                <?php elseif (!empty($d['product_id'])): ?>
                  <span class="muted">المنتج اللي كانت بقت عليه (رقم <?= (int)$d['product_id'] ?>) مش موجود في المتجر دلوقتي.</span>
                <?php else: ?>
                  <span class="muted">مفيش منتج مربوط بالمسودة دي.</span>
                <?php endif; ?>
              </p>
            <?php else: ?>
            <form method="post" class="stack">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <input type="hidden" name="cat" value="<?= esc($cat) ?>">
              <input type="hidden" name="st" value="<?= esc($st) ?>">
              <label>اسم المنتج<?php if ($dupPid): ?> <span class="badge" style="background:#fff7e6;color:#7a5b00;border:1px solid #f0d9a0">تم النشر مسبقاً</span><?php endif; ?><input name="title" value="<?= esc($d['title']) ?>" required></label>
              <label>اسم المنتج بالإنجليزي<input name="title_en" dir="ltr" value="<?= esc((string)($d['title_en'] ?? '')) ?>"></label>
              <label>الوصف<textarea name="description" rows="4"><?= esc((string)$d['description']) ?></textarea></label>
              <label>الوصف بالإنجليزي<textarea name="desc_en" rows="4" dir="ltr"><?= esc((string)($d['desc_en'] ?? '')) ?></textarea></label>
              <div class="form-grid">
                <label>القسم (التغيير بيتحفظ لوحده)
                  <select name="category_id" onchange="this.form.querySelector('button[value=save]').click()">
                    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$d['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= esc($c['name_ar']) ?></option><?php endforeach; ?>
                  </select>
                </label>
                <label>سعر المصدر (ج.م) — سعر القطعة من المصدر<input type="number" step="0.01" min="0" name="source_price" value="<?= esc((string)($d['source_price'] ?? '')) ?>"></label>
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
                <?php if ($d['status'] === 'rejected'): ?>
                  <button class="btn sm" name="action" value="restore" formnovalidate>رجّع للانتظار</button>
                <?php else: ?>
                  <button class="btn sm" name="action" value="reject" formnovalidate>رفض</button>
                <?php endif; ?>
                <button class="btn sm danger" name="action" value="delete" formnovalidate onclick="return confirm('متأكد من حذف المسودة؟')">حذف</button>
              </div>
            </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
